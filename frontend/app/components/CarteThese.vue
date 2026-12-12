<script setup lang="ts">
import { BellRing, CircleCheck, CircleDashed, FileText, GraduationCap, Loader2, Send, TriangleAlert, Users } from '@lucide/vue'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Checkbox } from '@/components/ui/checkbox'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Textarea } from '@/components/ui/textarea'
import type { Doctorant } from '~/types'

/**
 * Parcours de la thèse, dans l'ordre : dépôt du livre à la scolarité, transmission aux membres de la commission
 * de lecture, avis de la commission (corrections), validation des corrections, dépôt du livre final, soutenance.
 * Tout est saisi par la scolarité.
 */
const props = defineProps<{ doctorant: Doctorant }>()
const emit = defineEmits<{ change: [] }>()

const api = useApi()
const these = computed(() => props.doctorant.these)
const soutenance = computed(() => these.value?.soutenance ?? null)
const enDerogation = computed(() => !!props.doctorant.inscription_courante?.est_derogation)
const gerer = computed(() => props.doctorant.peut.modifier)
const avecCorrections = (c: string | null | undefined) => c === 'mineures' || c === 'majeures'

type Etat = 'fait' | 'attente' | 'alerte'
const etapes = computed(() => {
  const t = these.value
  if (!t) return []
  const liste: Array<{ titre: string, detail: string, etat: Etat, note?: string | null, commission?: boolean }> = [
    t.livre_depose_le
      ? { titre: 'Livre déposé', detail: formaterDate(t.livre_depose_le), etat: 'fait' }
      : { titre: 'Livre de thèse', detail: enDerogation.value ? 'Non déposé (en dérogation)' : 'Non déposé', etat: enDerogation.value ? 'alerte' : 'attente' },
  ]
  if (t.commission) {
    const n = t.commission.length
    const informes = t.commission.filter(m => m.informe_le).length
    liste.push({
      titre: 'Commission de lecture',
      detail: !n ? 'Membres à choisir' : informes === n ? `${n} membre${n > 1 ? 's' : ''}, tous informés` : `${n} membre${n > 1 ? 's' : ''}, ${n - informes} à informer`,
      etat: n && informes === n ? 'fait' : t.livre_depose_le && !t.lecture_le ? 'alerte' : 'attente',
      commission: true,
    })
  }
  liste.push(t.lecture_le
    ? { titre: 'Avis de la commission', detail: `${formaterDate(t.lecture_le)}, ${t.lecture_corrections_libelle?.toLowerCase() ?? ''}`, etat: 'fait', note: t.lecture_observation }
    : { titre: 'Avis de la commission', detail: 'En attente', etat: 'attente' })
  if (avecCorrections(t.lecture_corrections)) {
    liste.push(t.corrections_validees_le
      ? { titre: 'Corrections validées', detail: formaterDate(t.corrections_validees_le), etat: 'fait' }
      : { titre: 'Corrections', detail: 'À valider', etat: 'alerte' })
  }
  liste.push(t.livre_final_depose_le
    ? { titre: 'Livre final déposé', detail: formaterDate(t.livre_final_depose_le), etat: 'fait' }
    : { titre: 'Livre final', detail: t.corrections_terminees ? 'À déposer' : 'Après les corrections', etat: 'attente' })
  return liste
})

/* Saisie du parcours */
const ouvert = ref(false)
const formulaire = reactive({ livre_depose_le: '', lecture_le: '', lecture_corrections: '', lecture_observation: '', corrections_validees_le: '', livre_final_depose_le: '' })
const erreurs = ref<Record<string, string>>({})
const envoi = ref(false)
const CORRECTIONS = [['aucune', 'Aucune correction'], ['mineures', 'Corrections mineures'], ['majeures', 'Corrections majeures']] as const

function ouvrir() {
  const t = these.value
  Object.assign(formulaire, {
    livre_depose_le: t?.livre_depose_le ?? '',
    lecture_le: t?.lecture_le ?? '',
    lecture_corrections: t?.lecture_corrections ?? '',
    lecture_observation: t?.lecture_observation ?? '',
    corrections_validees_le: t?.corrections_validees_le ?? '',
    livre_final_depose_le: t?.livre_final_depose_le ?? '',
  })
  erreurs.value = {}
  ouvert.value = true
}

/** Une étape vidée efface les suivantes : on n'envoie jamais un parcours dans le désordre. */
const corps = computed(() => {
  const f = formulaire
  const livre = f.livre_depose_le || null
  const lecture = livre && f.lecture_le ? f.lecture_le : null
  const corrections = lecture ? (f.lecture_corrections || null) : null
  const validation = avecCorrections(corrections) && f.corrections_validees_le ? f.corrections_validees_le : null
  const pretFinal = lecture && corrections && (!avecCorrections(corrections) || validation)
  return {
    livre_depose_le: livre,
    lecture_le: lecture,
    lecture_corrections: corrections,
    lecture_observation: lecture ? (f.lecture_observation || null) : null,
    corrections_validees_le: validation,
    livre_final_depose_le: pretFinal && f.livre_final_depose_le ? f.livre_final_depose_le : null,
  }
})

async function enregistrer() {
  envoi.value = true
  erreurs.value = {}
  try {
    toast.success((await api<{ message: string }>(`/api/doctorants/${props.doctorant.id}/these`, { method: 'PUT', body: corps.value })).message)
    ouvert.value = false
    emit('change')
  }
  catch (e) {
    erreurs.value = erreursDeValidation(e)
    if (!Object.keys(erreurs.value).length) toast.error(messageErreur(e))
  }
  finally {
    envoi.value = false
  }
}

const dialogueAvis = ref(false)

/* Commission de lecture : composition et transmission du livre */
const composition = ref(false)
const commission = computed(() => these.value?.commission ?? [])
const dejaInformes = computed(() => commission.value.filter(m => m.informe_le).length)
const transmission = reactive({ ouvert: false, message: '', tous: false })
const peutInformer = computed(() => !!these.value?.livre_depose_le && commission.value.length > 0)
function ouvrirTransmission() {
  Object.assign(transmission, { ouvert: true, message: '', tous: dejaInformes.value === commission.value.length })
}
async function informer() {
  envoi.value = true
  try {
    const reponse = await api<{ message: string }>(`/api/doctorants/${props.doctorant.id}/commission-lecture/informer`, { method: 'POST', body: { message: transmission.message || null, tous: transmission.tous } })
    toast.success(reponse.message)
    transmission.ouvert = false
    emit('change')
  }
  catch (e) {
    toast.error(messageErreur(e))
  }
  finally {
    envoi.value = false
  }
}
const dateCourte = (iso: string) => new Date(iso).toLocaleDateString('fr-FR')

async function rappeler() {
  envoi.value = true
  try {
    toast.success((await api<{ message: string }>(`/api/doctorants/${props.doctorant.id}/rappel-livre`, { method: 'POST' })).message)
  }
  catch (e) {
    toast.error(messageErreur(e))
  }
  finally {
    envoi.value = false
  }
}
</script>

<template>
  <Card>
    <CardHeader class="flex flex-row flex-wrap items-center gap-2">
      <CardTitle class="flex items-center gap-2 text-base"><GraduationCap class="size-4 text-brand-600" /> Parcours de la thèse</CardTitle>
      <div v-if="gerer" class="ms-auto flex flex-wrap gap-2">
        <Button v-if="enDerogation && !these?.livre_depose_le" size="sm" variant="outline" :disabled="envoi" @click="rappeler"><BellRing /> Rappeler le dépôt</Button>
        <Button size="sm" variant="outline" @click="ouvrir">Mettre à jour</Button>
      </div>
    </CardHeader>
    <CardContent class="grid gap-4 text-sm">
      <ol class="grid gap-3">
        <li v-for="etape in etapes" :key="etape.titre" class="flex gap-3">
          <CircleCheck v-if="etape.etat === 'fait'" class="mt-0.5 size-4 flex-none text-leaf-600" />
          <TriangleAlert v-else-if="etape.etat === 'alerte'" class="mt-0.5 size-4 flex-none text-sun-700" />
          <CircleDashed v-else class="mt-0.5 size-4 flex-none text-slate-300" />
          <div class="min-w-0">
            <p :class="etape.etat === 'attente' ? 'text-slate-400' : 'text-slate-700'">
              <span class="font-medium">{{ etape.titre }}</span> : <span :class="etape.etat === 'alerte' ? 'text-sun-700' : ''">{{ etape.detail }}</span>
            </p>
            <p v-if="etape.note" class="mt-0.5 text-xs text-slate-500">{{ etape.note }}</p>
            <template v-if="etape.commission">
              <ul v-if="commission.length" class="mt-1 grid gap-0.5 text-xs">
                <li v-for="m in commission" :key="m.id" class="text-slate-600">
                  {{ m.nom_avec_titre }}<span class="text-slate-400">{{ m.equipe ? `, ${m.equipe}` : '' }}</span> :
                  <span v-if="!m.email" class="text-sun-700">sans e-mail</span>
                  <span v-else-if="m.informe_le" class="text-leaf-600">informé le {{ dateCourte(m.informe_le) }}</span>
                  <span v-else class="text-slate-400">pas encore informé</span>
                </li>
              </ul>
              <div v-if="gerer" class="mt-2 flex flex-wrap gap-2">
                <Button size="sm" variant="outline" @click="composition = true"><Users /> {{ commission.length ? 'Modifier les membres' : 'Choisir les membres' }}</Button>
                <Button v-if="commission.length" size="sm" variant="outline" :disabled="!peutInformer || envoi" :title="peutInformer ? '' : 'Enregistrez d\'abord le dépôt du livre.'" @click="ouvrirTransmission"><Send /> Informer la commission</Button>
              </div>
            </template>
          </div>
        </li>
      </ol>
      <p v-if="enDerogation && !these?.livre_depose_le" class="text-xs text-slate-400">Rappel automatique par e-mail une fois par semaine tant que le livre n'est pas déposé.</p>

      <div class="border-t pt-4">
        <template v-if="soutenance">
          <p class="font-medium text-slate-700">
            {{ soutenance.mention ? 'Soutenue le' : 'Soutenance prévue le' }} {{ formaterDateHeure(soutenance.date) }}{{ soutenance.lieu ? `, ${soutenance.lieu}` : '' }}
          </p>
          <p v-if="soutenance.jury" class="mt-1 text-slate-500">Jury : {{ soutenance.jury }}</p>
          <p v-if="soutenance.mention_libelle" class="mt-2"><span class="rounded bg-leaf-50 px-2 py-0.5 text-xs font-semibold text-leaf-600">Mention {{ soutenance.mention_libelle }}</span></p>
          <div class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-2">
            <Button v-if="gerer" size="sm" variant="outline" @click="dialogueAvis = true"><FileText /> Avis de soutenance</Button>
            <NuxtLink :to="`/seances/${soutenance.seance_id}`" class="text-xs font-medium text-brand-700 hover:underline">Voir la séance</NuxtLink>
          </div>
        </template>
        <p v-else class="text-slate-400">{{ these?.livre_final_depose_le ? 'Prêt à soutenir : aucune soutenance programmée.' : 'Soutenance possible après le dépôt du livre final.' }}</p>
      </div>
    </CardContent>
  </Card>

  <Dialog v-model:open="ouvert">
    <DialogContent class="max-h-[90dvh] overflow-y-auto sm:max-w-md">
      <DialogHeader>
        <DialogTitle>Parcours de la thèse</DialogTitle>
        <DialogDescription>Les étapes s'enregistrent dans l'ordre. Vider une date efface les étapes suivantes.</DialogDescription>
      </DialogHeader>
      <form id="form-these" class="grid gap-4" novalidate @submit.prevent="enregistrer">
        <ChampFormulaire libelle="Livre déposé le" pour="these-livre" :erreur="erreurs.livre_depose_le">
          <Input id="these-livre" v-model="formulaire.livre_depose_le" type="date" />
        </ChampFormulaire>
        <template v-if="formulaire.livre_depose_le">
          <ChampFormulaire libelle="Date de la commission de lecture" pour="these-lecture" :erreur="erreurs.lecture_le" aide="À remplir quand la commission a rendu son avis.">
            <Input id="these-lecture" v-model="formulaire.lecture_le" type="date" />
          </ChampFormulaire>
          <template v-if="formulaire.lecture_le">
            <ChampFormulaire libelle="Avis de la commission" pour="these-corrections" :erreur="erreurs.lecture_corrections">
              <Select v-model="formulaire.lecture_corrections">
                <SelectTrigger id="these-corrections" class="w-full"><SelectValue placeholder="Choisir" /></SelectTrigger>
                <SelectContent>
                  <SelectItem v-for="[valeur, libelle] in CORRECTIONS" :key="valeur" :value="valeur">{{ libelle }}</SelectItem>
                </SelectContent>
              </Select>
            </ChampFormulaire>
            <ChampFormulaire libelle="Observation de la commission" pour="these-observation" :erreur="erreurs.lecture_observation">
              <Textarea id="these-observation" v-model="formulaire.lecture_observation" rows="2" class="resize-y" />
            </ChampFormulaire>
            <ChampFormulaire v-if="avecCorrections(formulaire.lecture_corrections)" libelle="Corrections validées le" pour="these-validation" :erreur="erreurs.corrections_validees_le" aide="Laisser vide tant que les corrections ne sont pas validées.">
              <Input id="these-validation" v-model="formulaire.corrections_validees_le" type="date" />
            </ChampFormulaire>
            <ChampFormulaire v-if="formulaire.lecture_corrections === 'aucune' || formulaire.corrections_validees_le" libelle="Livre final déposé le" pour="these-final" :erreur="erreurs.livre_final_depose_le" aide="Nécessaire pour programmer la soutenance.">
              <Input id="these-final" v-model="formulaire.livre_final_depose_le" type="date" />
            </ChampFormulaire>
          </template>
        </template>
      </form>
      <DialogFooter class="gap-2">
        <Button variant="outline" @click="ouvert = false">Annuler</Button>
        <Button type="submit" form="form-these" :disabled="envoi"><Loader2 v-if="envoi" class="animate-spin" /> Enregistrer</Button>
      </DialogFooter>
    </DialogContent>
  </Dialog>

  <DialogueAvisSoutenance v-if="gerer && soutenance" v-model:open="dialogueAvis" :seance="soutenance.seance_id" :passages="[soutenance.passage_id]" />

  <DialogueCommissionLecture v-if="gerer" v-model:open="composition" :doctorant="doctorant" @enregistre="emit('change')" />

  <Dialog v-model:open="transmission.ouvert">
    <DialogContent class="sm:max-w-md">
      <DialogHeader>
        <DialogTitle>Informer la commission de lecture</DialogTitle>
        <DialogDescription>Un e-mail annonce aux membres le dépôt du livre de {{ doctorant.nom_complet }} à la scolarité, avec le sujet et l'équipe d'accueil.</DialogDescription>
      </DialogHeader>
      <form id="form-transmission" class="grid gap-4" novalidate @submit.prevent="informer">
        <ChampFormulaire libelle="Message de la scolarité" pour="transmission-message" aide="Facultatif : date de la commission, délai de lecture, retrait du livre...">
          <Textarea id="transmission-message" v-model="transmission.message" rows="3" maxlength="1000" class="resize-y" />
        </ChampFormulaire>
        <label v-if="dejaInformes" class="flex items-center gap-2 text-sm text-slate-600">
          <Checkbox v-model="transmission.tous" />
          Renvoyer aussi aux {{ dejaInformes }} membre{{ dejaInformes > 1 ? 's' : '' }} déjà informé{{ dejaInformes > 1 ? 's' : '' }}
        </label>
      </form>
      <DialogFooter class="gap-2">
        <Button variant="outline" @click="transmission.ouvert = false">Annuler</Button>
        <Button type="submit" form="form-transmission" :disabled="envoi"><Loader2 v-if="envoi" class="animate-spin" /><Send v-else /> Envoyer</Button>
      </DialogFooter>
    </DialogContent>
  </Dialog>
</template>
