<script setup lang="ts">
import { Loader2 } from '@lucide/vue'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Switch } from '@/components/ui/switch'
import { Textarea } from '@/components/ui/textarea'
import type { Seance, TypeSeance } from '~/types'

/** Création ou modification d'une séance : type, titre, date, horaires, lieu, règle de paiement. */
const props = defineProps<{ seance?: Seance | null }>()
const ouvert = defineModel<boolean>('open', { default: false })
const emit = defineEmits<{ enregistre: [seance: Seance] }>()

/* Types proposés à la création ; un ancien séminaire garde son type à la modification */
const TYPES_PROPOSES: [TypeSeance, string][] = [['etat_avancement', "État d'avancement"], ['presentation_projet', 'Présentation de projet de thèse (candidats)'], ['soutenance', 'Soutenance de thèse'], ['autre', 'Autres']]
const ANCIENS_TYPES: [TypeSeance, string][] = [['seminaire', 'Séminaire doctoral']]
const TYPES = computed(() => [...TYPES_PROPOSES, ...ANCIENS_TYPES.filter(([v]) => v === props.seance?.type)])

const api = useApi()
const { anneeCourante } = useReferentiels()
const vide = () => ({ type: 'etat_avancement' as TypeSeance, titre: '', description: '', lieu: '', date: '', heure_debut: '08:00', duree_passage: 30, duree_questions: '' as number | '', pause: 0, suit_seance_id: null as number | null, ecart_suite: 10, annee_universitaire_id: anneeCourante.value?.id ?? null as number | null, exige_paiement_solde: true })
const formulaire = reactive(vide())
const erreurs = ref<Record<string, string>>({})
const conflits = ref<string[]>([])
const envoi = ref(false)

watch(ouvert, (estOuvert) => {
  if (!estOuvert) return
  const s = props.seance
  Object.assign(formulaire, s
    ? { type: s.type, titre: s.titre, description: s.description ?? '', lieu: s.lieu ?? '', date: s.date, heure_debut: s.heure_debut, duree_passage: s.duree_passage, duree_questions: s.duree_questions ?? '', pause: s.pause, suit_seance_id: s.suit_seance_id, ecart_suite: s.ecart_suite, annee_universitaire_id: s.annee_universitaire_id, exige_paiement_solde: s.exige_paiement_solde }
    : vide())
  erreurs.value = {}
  conflits.value = []
}, { immediate: true })

/* Enchaînement : les autres séances du même jour, pour commencer à la fin de l'une d'elles */
interface SeanceDuJour { id: number, titre: string, lieu: string | null, heure_debut: string, heure_fin: string, suivie_par: number | null }
const memeJour = ref<SeanceDuJour[]>([])
const enchainee = computed({
  get: () => formulaire.suit_seance_id !== null,
  set: (oui: boolean) => { formulaire.suit_seance_id = oui ? (proposables.value.at(-1)?.id ?? null) : null },
})
const proposables = computed(() => memeJour.value.filter(s => s.suivie_par === null || s.suivie_par === props.seance?.id))
const precedente = computed(() => memeJour.value.find(s => s.id === formulaire.suit_seance_id) ?? null)
const ajouter = (heure: string, minutes: number) => {
  const [h, m] = heure.split(':').map(Number)
  const total = h! * 60 + m! + minutes
  return `${String(Math.floor(total / 60) % 24).padStart(2, '0')}:${String(total % 60).padStart(2, '0')}`
}
const debutCalcule = computed(() => precedente.value ? ajouter(precedente.value.heure_fin, Number(formulaire.ecart_suite) || 0) : null)
/* Fin des passages si on les remet bout à bout avec l'écart saisi (séance existante) */
const nombrePassages = computed(() => props.seance?.passages?.length ?? props.seance?.passages_count ?? 0)
const finMinutes = computed(() => {
  if (!nombrePassages.value || !formulaire.heure_debut || !formulaire.duree_passage) return null
  const [h, m] = formulaire.heure_debut.split(':').map(Number)
  return h! * 60 + m! + nombrePassages.value * Number(formulaire.duree_passage) + (nombrePassages.value - 1) * (Number(formulaire.pause) || 0)
})
const finLendemain = computed(() => finMinutes.value !== null && finMinutes.value > 24 * 60)
const finPrevue = computed(() => finMinutes.value === null || finLendemain.value || !formulaire.pause ? null : ajouter('00:00', finMinutes.value))
watch(debutCalcule, (heure) => { if (heure) formulaire.heure_debut = heure })
watch([ouvert, () => formulaire.date], async ([estOuvert, date]) => {
  if (!estOuvert || !date) {
    memeJour.value = []
    return
  }
  try {
    memeJour.value = (await api<{ data: SeanceDuJour[] }>('/api/seances/meme-jour', { query: { date, sauf: props.seance?.id } })).data
  }
  catch {
    memeJour.value = []
  }
  if (formulaire.suit_seance_id !== null && !memeJour.value.some(s => s.id === formulaire.suit_seance_id)) formulaire.suit_seance_id = null
}, { immediate: true })

/* Titre proposé d'après le type, tant qu'il n'a pas été écrit à la main */
watch(() => formulaire.type, (type, avant) => {
  const libelle = (t?: TypeSeance) => t === 'autre' ? '' : ([...TYPES_PROPOSES, ...ANCIENS_TYPES].find(([v]) => v === t)?.[1] ?? '').replace(' (candidats)', '')
  if (!formulaire.titre || formulaire.titre === libelle(avant)) formulaire.titre = libelle(type)
  /* Une soutenance dure trois heures par défaut, sans règle de paiement */
  if (!props.seance && type === 'soutenance' && formulaire.duree_passage === 30) Object.assign(formulaire, { duree_passage: 180, exige_paiement_solde: false })
  if (!props.seance && avant === 'soutenance' && formulaire.duree_passage === 180) formulaire.duree_passage = 30
}, { immediate: true })

async function enregistrer() {
  envoi.value = true
  erreurs.value = {}
  conflits.value = []
  try {
    const corps = { ...formulaire, exige_paiement_solde: formulaire.type === 'presentation_projet' ? false : formulaire.exige_paiement_solde }
    const reponse = await (props.seance
      ? api<{ data: Seance }>(`/api/seances/${props.seance.id}`, { method: 'PUT', body: corps })
      : api<{ data: Seance }>('/api/seances', { method: 'POST', body: corps }))
    toast.success(props.seance ? 'Séance modifiée.' : 'Séance créée. Ajoutez maintenant les doctorants.')
    ouvert.value = false
    emit('enregistre', reponse.data)
  }
  catch (e) {
    erreurs.value = erreursDeValidation(e)
    conflits.value = ((e as { data?: { conflits?: string[] } }).data?.conflits) ?? []
    if (!Object.keys(erreurs.value).length) toast.error(messageErreur(e))
  }
  finally {
    envoi.value = false
  }
}
</script>

<template>
  <Dialog v-model:open="ouvert">
    <DialogContent class="max-h-[90dvh] overflow-y-auto sm:max-w-2xl">
      <DialogHeader>
        <DialogTitle>{{ seance ? 'Modifier la séance' : 'Nouvelle séance' }}</DialogTitle>
        <DialogDescription>État d'avancement, présentation de projet de thèse... Les passages se placent ensuite à la suite, à partir de l'heure de début.</DialogDescription>
      </DialogHeader>
      <form id="form-seance" class="grid gap-4 sm:grid-cols-2" novalidate @submit.prevent="enregistrer">
        <p v-if="seance?.convocations_envoyees_le" class="rounded-md bg-sun-50 px-4 py-3 text-sm text-sun-700 sm:col-span-2">
          Les convocations sont déjà parties. Si vous changez la date, l'heure ou le lieu, renvoyez-les ensuite depuis la fiche de la séance.
        </p>
        <ChampFormulaire libelle="Type" pour="seance-type" :erreur="erreurs.type" requis>
          <Select v-model="formulaire.type">
            <SelectTrigger id="seance-type" class="w-full"><SelectValue /></SelectTrigger>
            <SelectContent><SelectItem v-for="[valeur, libelle] in TYPES" :key="valeur" :value="valeur">{{ libelle }}</SelectItem></SelectContent>
          </Select>
        </ChampFormulaire>
        <ChampFormulaire libelle="Lieu" pour="seance-lieu" :erreur="erreurs.lieu">
          <Input id="seance-lieu" v-model="formulaire.lieu" placeholder="Amphithéâtre, salle, en ligne..." />
        </ChampFormulaire>
        <ChampFormulaire libelle="Titre" pour="seance-titre" :erreur="erreurs.titre" requis class="sm:col-span-2">
          <Input id="seance-titre" v-model="formulaire.titre" maxlength="190" />
        </ChampFormulaire>
        <ChampFormulaire libelle="Date" pour="seance-date" :erreur="erreurs.date" requis>
          <Input id="seance-date" v-model="formulaire.date" type="date" />
        </ChampFormulaire>
        <ChampFormulaire libelle="Heure de début" pour="seance-heure" :erreur="erreurs.heure_debut" requis :aide="precedente ? 'Calculée : elle suit la séance choisie ci-dessous.' : undefined">
          <Input id="seance-heure" v-model="formulaire.heure_debut" type="time" :disabled="precedente !== null" />
        </ChampFormulaire>
        <div v-if="proposables.length || formulaire.suit_seance_id" class="grid gap-3 rounded-md border p-4 sm:col-span-2">
          <div class="flex items-start justify-between gap-4">
            <div>
              <Label for="seance-enchainee">Commence après une autre séance du même jour</Label>
              <p class="mt-1 text-xs text-slate-400">Son heure de début suit la fin de l'autre séance : si l'autre finit plus tôt ou plus tard, celle-ci se décale toute seule.</p>
            </div>
            <Switch id="seance-enchainee" v-model="enchainee" />
          </div>
          <div v-if="enchainee" class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_11rem]">
            <ChampFormulaire libelle="Après la séance" pour="seance-precedente" :erreur="erreurs.suit_seance_id">
              <Select :model-value="formulaire.suit_seance_id === null ? undefined : String(formulaire.suit_seance_id)" @update:model-value="v => formulaire.suit_seance_id = v ? Number(v) : null">
                <SelectTrigger id="seance-precedente" class="w-full min-w-0 [&>span]:truncate"><SelectValue placeholder="Choisir" /></SelectTrigger>
                <SelectContent>
                  <SelectItem v-for="s in proposables" :key="s.id" :value="String(s.id)">{{ s.titre }} ({{ s.heure_debut }} à {{ s.heure_fin }})</SelectItem>
                </SelectContent>
              </Select>
            </ChampFormulaire>
            <ChampFormulaire libelle="Écart (minutes)" pour="seance-ecart" :erreur="erreurs.ecart_suite">
              <Input id="seance-ecart" v-model.number="formulaire.ecart_suite" type="number" min="0" max="240" />
            </ChampFormulaire>
            <p v-if="precedente" class="text-sm text-brand-800 sm:col-span-2">« {{ precedente.titre }} » finit à {{ precedente.heure_fin }} : cette séance commence à <strong>{{ debutCalcule }}</strong>.</p>
          </div>
        </div>
        <ChampFormulaire libelle="Durée d'un passage (minutes)" pour="seance-duree" :erreur="erreurs.duree_passage" requis aide="Présentation et questions comprises.">
          <Input id="seance-duree" v-model.number="formulaire.duree_passage" type="number" min="5" max="480" />
        </ChampFormulaire>
        <ChampFormulaire libelle="Dont questions et réponses (minutes)" pour="seance-questions" :erreur="erreurs.duree_questions" :aide="formulaire.duree_questions && formulaire.duree_questions < formulaire.duree_passage ? `Soit ${formulaire.duree_passage - formulaire.duree_questions} min de présentation, puis ${formulaire.duree_questions} min de questions.` : 'Facultatif, imprimé sur le programme.'">
          <Input id="seance-questions" v-model.number="formulaire.duree_questions" type="number" min="1" :max="formulaire.duree_passage - 1" />
        </ChampFormulaire>
        <ChampFormulaire libelle="Écart entre deux passages (minutes)" pour="seance-pause" :erreur="erreurs.pause" :aide="finPrevue ? `Ajouté après chaque passage : avec ${nombrePassages} passages, la séance finirait à ${finPrevue}.` : (finLendemain ? 'Ajouté après chaque passage.' : 'Ajouté après chaque passage, souvent 0.')">
          <Input id="seance-pause" v-model.number="formulaire.pause" type="number" min="0" max="120" />
        </ChampFormulaire>
        <p class="text-xs text-slate-500 sm:col-span-2 sm:-mt-2">Pour un déjeuner ou une pause café, laissez cet écart petit et utilisez « Ajouter une pause » sur la page de la séance : une seule pause, à l'heure choisie.</p>
        <p v-if="finLendemain" class="rounded-md bg-red-50 px-4 py-3 text-sm text-destructive sm:col-span-2">Les passages finiraient après minuit : réduisez l'écart entre deux passages.</p>
        <p v-if="formulaire.type === 'presentation_projet'" class="rounded-md bg-sun-50 px-4 py-3 text-sm text-sun-700 sm:col-span-2">
          Séance de sélection : les candidats présentent leur projet de thèse ; le jury décide admis, ajourné ou non admis. Les admis sont ensuite inscrits en D1. Un doctorant déjà inscrit peut aussi y présenter son avancement, en cas spécial.
        </p>
        <p v-if="formulaire.type === 'soutenance'" class="rounded-md bg-brand-50 px-4 py-3 text-sm text-brand-800 sm:col-span-2">
          Seuls les doctorants qui ont déposé leur livre final (après la commission de lecture) peuvent être programmés. Jury : président, rapporteurs, examinateurs et directeur de thèse. Annoncez ensuite la soutenance à tous les doctorants.
        </p>
        <div v-if="formulaire.type !== 'presentation_projet'" class="flex items-start justify-between gap-4 rounded-md border p-4 sm:col-span-2">
          <div>
            <Label for="seance-paiement">Réservé aux doctorants à jour de paiement</Label>
            <p class="mt-1 text-xs text-slate-400">Un doctorant qui n'a pas réglé la totalité de ses frais ne peut pas être programmé.</p>
          </div>
          <Switch id="seance-paiement" v-model="formulaire.exige_paiement_solde" />
        </div>
        <ChampFormulaire libelle="Description" pour="seance-description" :erreur="erreurs.description" aide="Consignes, thème, déroulement. Facultatif." class="sm:col-span-2">
          <Textarea id="seance-description" v-model="formulaire.description" rows="3" class="resize-y" />
        </ChampFormulaire>
        <ul v-if="conflits.length" class="grid gap-1 rounded-md border border-red-200 bg-red-50 p-3 text-sm text-destructive sm:col-span-2">
          <li v-for="conflit in conflits" :key="conflit">{{ conflit }}</li>
        </ul>
      </form>
      <DialogFooter>
        <Button variant="outline" @click="ouvert = false">Annuler</Button>
        <Button type="submit" form="form-seance" :disabled="envoi"><Loader2 v-if="envoi" class="animate-spin" /> Enregistrer</Button>
      </DialogFooter>
    </DialogContent>
  </Dialog>
</template>
