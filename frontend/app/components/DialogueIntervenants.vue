<script setup lang="ts">
import { ArrowLeft, CalendarX2, Loader2, Search, UserCheck, UserPlus } from '@lucide/vue'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import type { PassageSeance, RoleIntervenant, Seance } from '~/types'

/**
 * Affecte des modérateurs ou des membres du jury aux passages choisis.
 * Une personne déjà prise sur l'un de ces créneaux (ici ou dans une autre séance) ne peut pas être cochée.
 * Une personne absente de la liste se saisit librement (grade, nom, e-mail, équipe) : l'API l'ajoute
 * aux membres de l'équipe d'accueil choisie, ou reprend la personne qui a déjà cette adresse.
 * Pour une soutenance, la fenêtre reste ouverte : on compose tout le jury, le rôle suivant se propose seul.
 */
interface Personne { id: number, nom_avec_titre: string, fonction_libelle: string, equipe: string | null, email: string | null, deja_affecte: number, occupations: string[] }

const props = defineProps<{ seance: Seance, passages: PassageSeance[] }>()
const ouvert = defineModel<boolean>('open', { default: false })
const emit = defineEmits<{ affecte: [seance: Seance], perime: [] }>()

const api = useApi()
const { equipes } = useReferentiels()
const role = ref<RoleIntervenant>('moderateur')
const equipe = ref('toutes')
const recherche = ref('')
const personnes = ref<Personne[]>([])
const selection = ref<number[]>([])
const chargement = ref(false)
const envoi = ref(false)
const conflits = ref<string[]>([])
/* Jury déjà choisi, quand un seul passage est concerné */
const jury = computed(() => props.seance.est_soutenance && props.passages.length === 1
  ? props.seance.passages?.find(p => p.id === props.passages[0]!.id)?.intervenants ?? []
  : [])
const roleActuel = (id: number) => jury.value.find(i => i.id === id)?.role_libelle
const ROLES_A_POURVOIR: RoleIntervenant[] = ['president', 'rapporteur_interne', 'rapporteur_externe', 'examinateur', 'directeur']
const prochainRole = () => (props.seance.est_soutenance ? ROLES_A_POURVOIR.find(r => !jury.value.some(i => i.role === r)) ?? 'examinateur' : undefined) ?? props.seance.roles[0]?.valeur ?? 'moderateur'
const GRADES: [string, string][] = [
  ['Pr', 'Pr (Professeur)'],
  ['Professeur Titulaire', 'Professeur Titulaire'],
  ['Dr', 'Dr (Docteur)'],
  ['Maître de conférences', 'Maître de conférences'],
  ['M.', 'M.'],
  ['Mme', 'Mme'],
]
const saisieLibre = ref(false)
const nouveau = reactive({ titre: '', nom: '', email: '', equipe_accueil_id: '' })
const erreurs = ref<Record<string, string>>({})

async function charger() {
  if (!props.passages.length) return
  chargement.value = true
  try {
    const query = new URLSearchParams()
    props.passages.forEach(p => query.append('passages[]', String(p.id)))
    if (equipe.value !== 'toutes') query.append('equipe', equipe.value)
    personnes.value = (await api<{ data: Personne[] }>(`/api/seances/${props.seance.id}/disponibilites?${query.toString()}`)).data
  }
  catch (e) {
    toast.error(messageErreur(e))
  }
  finally {
    chargement.value = false
  }
}
watch(equipe, charger)
watch(ouvert, (estOuvert) => {
  if (!estOuvert) return
  selection.value = []
  conflits.value = []
  erreurs.value = {}
  role.value = prochainRole()
  saisieLibre.value = false
  /* Par défaut : l'équipe des doctorants choisis, s'ils sont tous de la même */
  const sigles = [...new Set(props.passages.map(p => p.doctorant.equipe))]
  const meme = sigles.length === 1 ? equipes.value.find(e => e.sigle === sigles[0]) : null
  equipe.value = meme ? String(meme.id) : 'toutes'
  Object.assign(nouveau, { titre: '', nom: '', email: '', equipe_accueil_id: meme ? String(meme.id) : 'aucune' })
  charger()
}, { immediate: true })

const visibles = computed(() => {
  const terme = recherche.value.trim().toLowerCase()
  return terme ? personnes.value.filter(p => p.nom_avec_titre.toLowerCase().includes(terme)) : personnes.value
})
const basculer = (id: number, coche: boolean | 'indeterminate') => { selection.value = coche === true ? [...selection.value, id] : selection.value.filter(s => s !== id) }
function ouvrirSaisieLibre() {
  saisieLibre.value = true
  erreurs.value = {}
  if (!nouveau.nom && recherche.value.trim()) nouveau.nom = recherche.value.trim()
  if (nouveau.equipe_accueil_id === 'aucune' && equipe.value !== 'toutes') nouveau.equipe_accueil_id = equipe.value
}
const peutAffecter = computed(() => saisieLibre.value || selection.value.length > 0)
const nombre = computed(() => selection.value.length + (saisieLibre.value ? 1 : 0))
const libelleAffectation = computed(() => {
  if (role.value === 'jury') return 'au jury'
  if (role.value === 'moderateur') return `comme modérateur${nombre.value > 1 ? 's' : ''}`
  return `comme ${(props.seance.roles.find(r => r.valeur === role.value)?.libelle ?? '').toLowerCase()}`
})
const creneaux = computed(() => props.passages.map(p => `${p.heure_debut}-${p.heure_fin}`).join(', '))

async function affecter() {
  envoi.value = true
  conflits.value = []
  erreurs.value = {}
  try {
    const reponse = await api<{ data: Seance, message: string }>(`/api/seances/${props.seance.id}/intervenants`, {
      method: 'POST',
      body: {
        passages: props.passages.map(p => p.id),
        membres: selection.value,
        role: role.value,
        ...(saisieLibre.value ? { nouveau: { ...nouveau, equipe_accueil_id: nouveau.equipe_accueil_id === 'aucune' ? null : Number(nouveau.equipe_accueil_id) } } : {}),
      },
    })
    toast.success(reponse.message)
    emit('affecte', reponse.data)
    if (!props.seance.est_soutenance) {
      ouvert.value = false
      return
    }
    selection.value = []
    saisieLibre.value = false
    recherche.value = ''
    Object.assign(nouveau, { titre: '', nom: '', email: '' })
    await nextTick()
    role.value = prochainRole()
    await charger()
  }
  catch (e) {
    /* Passage retiré entre-temps (autre onglet, autre personne) : on recharge la séance au lieu d'insister */
    if (Object.keys(erreursDeValidation(e)).some(champ => champ.startsWith('passages'))) {
      toast.error(messageErreur(e))
      ouvert.value = false
      emit('perime')
      return
    }
    conflits.value = (e as { data?: { conflits?: string[] } }).data?.conflits ?? []
    erreurs.value = Object.fromEntries(Object.entries(erreursDeValidation(e)).filter(([champ]) => champ.startsWith('nouveau.')).map(([champ, message]) => [champ.slice(8), message]))
    if (!conflits.value.length && !Object.keys(erreurs.value).length) toast.error(messageErreur(e))
    await charger()
  }
  finally {
    envoi.value = false
  }
}
</script>

<template>
  <Dialog v-model:open="ouvert">
    <DialogContent class="flex max-h-[90dvh] flex-col sm:max-w-2xl">
      <DialogHeader>
        <DialogTitle>{{ seance.est_soutenance ? 'Jury de soutenance' : 'Modérateurs et jury' }}</DialogTitle>
        <DialogDescription>
          {{ passages.length === 1 ? `Passage de ${passages[0]!.doctorant.nom_complet}` : `${passages.length} passages` }}, {{ creneaux }}.
        </DialogDescription>
      </DialogHeader>

      <div class="grid gap-2 rounded-md bg-gray-100 p-1" :class="seance.roles.length > 2 ? 'grid-cols-2 sm:grid-cols-4' : 'grid-cols-2'" role="radiogroup" aria-label="Rôle">
        <button
          v-for="{ valeur, libelle } in seance.roles"
          :key="valeur"
          type="button"
          role="radio"
          :aria-checked="role === valeur"
          class="rounded px-3 py-2 text-sm font-semibold transition-colors"
          :class="role === valeur ? 'bg-white text-brand-700 shadow-sm' : 'text-slate-500 hover:text-slate-700'"
          @click="role = valeur"
        >
          {{ libelle }}
        </button>
      </div>

      <ul v-if="jury.length" class="flex flex-wrap gap-1.5" aria-label="Jury déjà choisi">
        <li v-for="i in jury" :key="i.id" class="rounded bg-brand-50 px-2 py-0.5 text-xs text-brand-900"><span class="font-semibold">{{ i.role_libelle }} :</span> {{ i.nom_avec_titre }}</li>
      </ul>

      <div v-if="!saisieLibre" class="grid grid-cols-[minmax(0,1fr)_10rem] gap-2">
        <div class="relative">
          <Search class="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" />
          <Input v-model="recherche" type="search" placeholder="Nom" class="pl-9" aria-label="Rechercher une personne" />
        </div>
        <Select v-model="equipe">
          <SelectTrigger class="w-full" aria-label="Équipe"><SelectValue /></SelectTrigger>
          <SelectContent>
            <SelectItem value="toutes">Toutes les EAD</SelectItem>
            <SelectItem v-for="e in equipes" :key="e.id" :value="String(e.id)">{{ e.sigle }}</SelectItem>
          </SelectContent>
        </Select>
      </div>

      <ul v-if="conflits.length" class="grid gap-1 rounded-md border border-red-200 bg-red-50 p-3 text-sm text-destructive">
        <li v-for="conflit in conflits" :key="conflit">{{ conflit }}</li>
      </ul>

      <form v-if="saisieLibre" id="form-saisie-libre" class="grid gap-4 rounded-md border p-4" novalidate @submit.prevent="affecter">
        <div class="flex items-center justify-between gap-2">
          <p class="text-sm font-semibold text-slate-700">Saisie libre</p>
          <button type="button" class="inline-flex items-center gap-1 whitespace-nowrap text-sm font-medium text-brand-700 hover:underline" @click="saisieLibre = false">
            <ArrowLeft class="size-4" /> Revenir à la liste
          </button>
        </div>
        <div class="grid gap-4 sm:grid-cols-[11rem_minmax(0,1fr)]">
          <ChampFormulaire libelle="Grade" pour="libre-titre" :erreur="erreurs.titre" requis>
            <Select v-model="nouveau.titre">
              <SelectTrigger id="libre-titre" class="w-full"><SelectValue placeholder="Choisir" /></SelectTrigger>
              <SelectContent>
                <SelectItem v-for="[valeur, libelle] in GRADES" :key="valeur" :value="valeur">{{ libelle }}</SelectItem>
              </SelectContent>
            </Select>
          </ChampFormulaire>
          <ChampFormulaire libelle="Nom complet" pour="libre-nom" :erreur="erreurs.nom" requis>
            <Input id="libre-nom" v-model="nouveau.nom" placeholder="RAKOTO Jean" maxlength="255" autocomplete="off" />
          </ChampFormulaire>
        </div>
        <div class="grid gap-4 sm:grid-cols-[minmax(0,1fr)_11rem]">
          <ChampFormulaire libelle="E-mail" pour="libre-email" :erreur="erreurs.email" requis>
            <Input id="libre-email" v-model="nouveau.email" type="email" placeholder="jean.rakoto@exemple.mg" maxlength="190" autocomplete="off" />
          </ChampFormulaire>
          <ChampFormulaire libelle="Équipe d'accueil" pour="libre-equipe" :erreur="erreurs.equipe_accueil_id">
            <Select v-model="nouveau.equipe_accueil_id">
              <SelectTrigger id="libre-equipe" class="w-full"><SelectValue /></SelectTrigger>
              <SelectContent>
                <SelectItem value="aucune">Aucune (extérieur)</SelectItem>
                <SelectItem v-for="e in equipes" :key="e.id" :value="String(e.id)">{{ e.sigle }}</SelectItem>
              </SelectContent>
            </Select>
          </ChampFormulaire>
        </div>
        <p class="text-xs text-slate-500">
          Elle sera ajoutée aux <NuxtLink to="/membres-equipe" class="font-medium text-brand-700 hover:underline">membres d'équipe</NuxtLink> pour être réutilisée. Si l'adresse e-mail est déjà connue, la personne existante est reprise.
          <template v-if="selection.length"> Les {{ selection.length }} personne(s) cochée(s) dans la liste seront aussi affectées.</template>
        </p>
      </form>

      <div v-else class="min-h-0 flex-1 overflow-y-auto rounded-md border">
        <p v-if="chargement && !personnes.length" class="flex items-center justify-center gap-2 px-3 py-6 text-sm text-slate-400"><Loader2 class="size-4 animate-spin" /> Disponibilités...</p>
        <ul v-else class="divide-y">
          <li v-for="p in visibles" :key="p.id" class="flex items-start gap-3 px-3 py-2.5" :class="p.occupations.length ? 'bg-gray-50/60' : ''">
            <Checkbox v-if="!p.occupations.length" :model-value="selection.includes(p.id)" :aria-label="`Choisir ${p.nom_avec_titre}`" class="mt-0.5" @update:model-value="v => basculer(p.id, v)" />
            <CalendarX2 v-else class="mt-0.5 size-4 flex-none text-destructive" aria-hidden="true" />
            <div class="min-w-0 flex-1">
              <p class="text-sm font-semibold" :class="p.occupations.length ? 'text-slate-400' : 'text-slate-700'">
                {{ p.nom_avec_titre }}
                <span class="ms-1 text-xs font-normal text-slate-400">{{ [p.fonction_libelle, p.equipe].filter(Boolean).join(', ') }}</span>
              </p>
              <p v-for="o in p.occupations" :key="o" class="text-xs text-destructive">Occupé : {{ o }}</p>
              <p v-if="!p.occupations.length && roleActuel(p.id)" class="text-xs text-sun-800">Déjà dans ce jury : {{ roleActuel(p.id)?.toLowerCase() }}. La cocher change son rôle.</p>
              <p v-else-if="!p.occupations.length && p.deja_affecte" class="text-xs text-leaf-600">Déjà sur {{ p.deja_affecte }} de ces passages : le rôle sera mis à jour.</p>
              <p v-if="!p.email && !p.occupations.length" class="text-xs text-sun-700">Sans e-mail : pas de convocation possible.</p>
            </div>
          </li>
          <li v-if="!visibles.length" class="px-3 py-6 text-center text-sm text-slate-400">
            Aucune personne trouvée.
          </li>
          <li>
            <button type="button" class="flex w-full items-center gap-2 px-3 py-2.5 text-sm font-medium text-brand-700 hover:bg-gray-50" @click="ouvrirSaisieLibre">
              <UserPlus class="size-4" /> Personne absente de la liste : saisie libre
            </button>
          </li>
        </ul>
      </div>

      <DialogFooter>
        <Button variant="outline" @click="ouvert = false">{{ jury.length ? 'Terminer' : 'Annuler' }}</Button>
        <Button :disabled="envoi || !peutAffecter" @click="affecter">
          <Loader2 v-if="envoi" class="animate-spin" /><UserCheck v-else />
          {{ saisieLibre ? 'Ajouter et affecter' : 'Affecter' }} {{ nombre || '' }} {{ libelleAffectation }}
        </Button>
      </DialogFooter>
    </DialogContent>
  </Dialog>
</template>
