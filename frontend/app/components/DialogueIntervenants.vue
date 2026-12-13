<script setup lang="ts">
import { ArrowLeft, CalendarX2, Check, Circle, Info, Loader2, MailX, Search, UserCheck, UserPlus, X } from '@lucide/vue'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import type { PassageSeance, RoleIntervenant, Seance } from '~/types'

/**
 * Affecte des modérateurs (séance de communication) ou le jury d'une soutenance aux passages choisis.
 * Une personne déjà prise sur l'un de ces créneaux (ici ou dans une autre séance) ne peut pas être cochée.
 * Une personne absente de la liste se saisit librement (grade, nom, e-mail, équipe) : l'API l'ajoute
 * aux membres de l'équipe d'accueil choisie, ou reprend la personne qui a déjà cette adresse.
 * Pour une soutenance, la fenêtre reste ouverte : la composition du jury est à gauche (un rôle se choisit, un membre
 * se retire), la personne se choisit à droite ; le rôle suivant à pourvoir se propose seul.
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
const membresDu = (r: RoleIntervenant) => jury.value.filter(i => i.role === r)
const libelleRole = computed(() => props.seance.roles.find(r => r.valeur === role.value)?.libelle ?? '')
/* Ce que l'avis de soutenance fait de chaque rôle (AvisSoutenance) */
const AIDES: Partial<Record<RoleIntervenant, string>> = {
  president: "Exigé pour l'avis de soutenance.",
  rapporteur_externe: "Extérieur à l'université : la liste montre les personnes sans équipe.",
  directeur: "Celui du dossier figure sur l'avis même s'il n'est pas choisi ici.",
  co_directeur: "Celui du dossier figure sur l'avis même s'il n'est pas choisi ici.",
  co_encadrant: "Celui du dossier figure sur l'avis même s'il n'est pas choisi ici.",
}
/* Changer de rôle : rapporteur externe parmi les extérieurs, les autres dans toutes les équipes */
function choisirRole(r: RoleIntervenant) {
  role.value = r
  selection.value = []
  saisieLibre.value = false
  conflits.value = []
  if (!props.seance.est_soutenance) return
  const externe = r === 'rapporteur_externe'
  if (externe) equipe.value = 'exterieurs'
  else if (equipe.value === 'exterieurs') equipe.value = 'toutes'
  if (externe) nouveau.equipe_accueil_id = 'aucune'
}
/* Retirer un membre du jury sans fermer la fenêtre */
const retrait = ref<number | null>(null)
async function retirer(id: number) {
  retrait.value = id
  try {
    const reponse = await api<{ data: Seance, message: string }>(`/api/passages/${props.passages[0]!.id}/intervenants/${id}`, { method: 'DELETE' })
    toast.success(reponse.message)
    emit('affecte', reponse.data)
    await nextTick()
    await charger()
  }
  catch (e) {
    toast.error(messageErreur(e))
  }
  finally {
    retrait.value = null
  }
}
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
  saisieLibre.value = false
  /* Par défaut : l'équipe des doctorants choisis, s'ils sont tous de la même ; toutes pour un jury de soutenance */
  const sigles = [...new Set(props.passages.map(p => p.doctorant.equipe))]
  const meme = sigles.length === 1 ? equipes.value.find(e => e.sigle === sigles[0]) : null
  equipe.value = meme && !props.seance.est_soutenance ? String(meme.id) : 'toutes'
  Object.assign(nouveau, { titre: '', nom: '', email: '', equipe_accueil_id: meme ? String(meme.id) : 'aucune' })
  choisirRole(prochainRole())
  charger()
}, { immediate: true })

/* Une personne déjà modératrice de tous ces passages n'a plus rien à recevoir (le rôle unique ne change pas) */
const dejaPartout = (p: Personne) => !props.seance.est_soutenance && p.deja_affecte >= props.passages.length
/* Disponibles d'abord, puis déjà affectés, puis occupés */
const rang = (p: Personne) => p.occupations.length ? 2 : dejaPartout(p) ? 1 : 0
const visibles = computed(() => {
  const terme = recherche.value.trim().toLowerCase()
  const liste = terme ? personnes.value.filter(p => p.nom_avec_titre.toLowerCase().includes(terme)) : personnes.value
  return [...liste].sort((a, b) => rang(a) - rang(b))
})
const disponibles = computed(() => personnes.value.filter(p => rang(p) === 0).length)
const basculer = (id: number, coche: boolean | 'indeterminate') => { selection.value = coche === true ? [...selection.value, id] : selection.value.filter(s => s !== id) }
function ouvrirSaisieLibre() {
  saisieLibre.value = true
  erreurs.value = {}
  if (!nouveau.nom && recherche.value.trim()) nouveau.nom = recherche.value.trim()
  if (nouveau.equipe_accueil_id === 'aucune' && equipe.value !== 'toutes' && equipe.value !== 'exterieurs') nouveau.equipe_accueil_id = equipe.value
}
const peutAffecter = computed(() => saisieLibre.value || selection.value.length > 0)
const nombre = computed(() => selection.value.length + (saisieLibre.value ? 1 : 0))
const libelleBouton = computed(() => {
  const verbe = saisieLibre.value ? 'Ajouter et affecter' : 'Affecter'
  if (role.value === 'moderateur') return nombre.value ? `${verbe} ${nombre.value} modérateur${nombre.value > 1 ? 's' : ''}` : 'Choisissez un modérateur'
  if (role.value === 'jury') return `${verbe} au jury`
  return nombre.value ? `${verbe} comme ${libelleRole.value.toLowerCase()}` : 'Choisissez une personne'
})
const creneaux = computed(() => props.passages.map(p => `${p.heure_debut} à ${p.heure_fin}`).join(', '))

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
    choisirRole(prochainRole())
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
    <DialogContent class="flex max-h-[90dvh] flex-col" :class="seance.est_soutenance ? 'sm:max-w-4xl' : 'sm:max-w-2xl'">
      <DialogHeader>
        <DialogTitle>{{ seance.est_soutenance ? 'Jury de soutenance' : 'Modérateurs' }}</DialogTitle>
        <DialogDescription>
          {{ passages.length === 1 ? `Passage de ${passages[0]!.doctorant.nom_complet}` : `${passages.length} passages` }}, {{ creneaux }}.
          <template v-if="!seance.est_soutenance"> Ils animent le passage et remplissent la fiche d'évaluation.</template>
        </DialogDescription>
      </DialogHeader>

      <div class="grid min-h-0 flex-1 gap-4" :class="seance.est_soutenance ? 'md:grid-cols-[16rem_minmax(0,1fr)]' : ''">
      <!-- Soutenance : composition du jury, rôle par rôle -->
      <nav v-if="seance.est_soutenance" class="min-h-0 overflow-y-auto rounded-md border max-md:hidden" aria-label="Composition du jury">
        <p class="bandeau-app flex items-center justify-between">Composition du jury <span v-if="passages.length === 1" class="font-normal text-slate-500">{{ jury.length }} membre{{ jury.length > 1 ? 's' : '' }}</span></p>
        <ul class="divide-y divide-gray-100">
          <li v-for="{ valeur, libelle } in seance.roles" :key="valeur" :class="role === valeur ? 'bg-brand-50/70' : ''">
            <button type="button" class="flex w-full items-center gap-2 px-3 py-2 text-start text-sm" :class="role === valeur ? 'font-semibold text-brand-800 shadow-[inset_3px_0_0_var(--color-brand-600)]' : 'text-slate-700 hover:bg-gray-50'" :aria-pressed="role === valeur" @click="choisirRole(valeur)">
              <Check v-if="membresDu(valeur).length" class="size-4 flex-none text-leaf-600" :stroke-width="2.5" aria-hidden="true" />
              <Circle v-else class="size-4 flex-none" :class="valeur === 'president' ? 'text-sun-600' : 'text-gray-300'" aria-hidden="true" />
              <span class="min-w-0 flex-1">{{ libelle }}</span>
              <span v-if="valeur === 'president' && passages.length === 1 && !membresDu(valeur).length" class="text-[11px] font-medium text-sun-700">Requis</span>
            </button>
            <ul v-if="membresDu(valeur).length" class="grid gap-1 px-3 pb-2 ps-9">
              <li v-for="m in membresDu(valeur)" :key="m.id" class="flex items-center gap-1 text-xs text-slate-600">
                <span class="min-w-0 flex-1 truncate" :title="m.nom_avec_titre">{{ m.nom_avec_titre }}</span>
                <button type="button" class="rounded p-0.5 text-slate-400 hover:bg-red-50 hover:text-destructive disabled:opacity-50" :disabled="retrait !== null" :aria-label="`Retirer ${m.nom_avec_titre} du jury`" @click="retirer(m.id)">
                  <Loader2 v-if="retrait === m.id" class="size-3 animate-spin" /><X v-else class="size-3" />
                </button>
              </li>
            </ul>
          </li>
        </ul>
      </nav>

      <div class="flex min-h-0 flex-col gap-3">
      <template v-if="seance.est_soutenance">
        <!-- Téléphone : les rôles en une rangée qui défile -->
        <div class="-mx-1 flex gap-1.5 overflow-x-auto px-1 pb-1 md:hidden" role="radiogroup" aria-label="Rôle">
          <button
            v-for="{ valeur, libelle } in seance.roles"
            :key="valeur"
            type="button"
            role="radio"
            :aria-checked="role === valeur"
            class="inline-flex flex-none items-center gap-1 rounded-full border px-3 py-1 text-xs font-medium"
            :class="role === valeur ? 'border-brand-600 bg-brand-50 text-brand-800' : 'border-gray-200 text-slate-600'"
            @click="choisirRole(valeur)"
          >
            <Check v-if="membresDu(valeur).length" class="size-3.5 text-leaf-600" aria-hidden="true" />{{ libelle }}
          </button>
        </div>
        <div class="min-w-0">
          <p class="text-sm font-semibold text-slate-800">{{ libelleRole }}</p>
          <p v-if="AIDES[role]" class="flex items-center gap-1 text-xs text-slate-500"><Info class="size-3.5 flex-none" aria-hidden="true" />{{ AIDES[role] }}</p>
          <ul v-if="membresDu(role).length" class="mt-1.5 flex flex-wrap gap-1.5 md:hidden">
            <li v-for="m in membresDu(role)" :key="m.id" class="inline-flex max-w-full items-center gap-1 rounded-full border border-gray-200 py-0.5 pe-1 ps-2 text-xs text-slate-600">
              <span class="truncate">{{ m.nom_avec_titre }}</span>
              <button type="button" class="rounded-full p-0.5 text-slate-400 hover:text-destructive" :disabled="retrait !== null" :aria-label="`Retirer ${m.nom_avec_titre} du jury`" @click="retirer(m.id)"><X class="size-3" /></button>
            </li>
          </ul>
        </div>
      </template>
      <div v-else-if="seance.roles.length > 1" class="grid grid-cols-2 gap-2 rounded-md bg-gray-100 p-1" role="radiogroup" aria-label="Rôle">
        <button
          v-for="{ valeur, libelle } in seance.roles"
          :key="valeur"
          type="button"
          role="radio"
          :aria-checked="role === valeur"
          class="rounded px-3 py-2 text-sm font-semibold transition-colors"
          :class="role === valeur ? 'bg-white text-brand-700 shadow-sm' : 'text-slate-500 hover:text-slate-700'"
          @click="choisirRole(valeur)"
        >
          {{ libelle }}
        </button>
      </div>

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
            <SelectItem value="exterieurs">Extérieurs</SelectItem>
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
          <li v-for="p in visibles" :key="p.id">
            <label
              class="flex items-center gap-3 px-3 py-2.5"
              :class="rang(p) ? 'bg-gray-50/70' : selection.includes(p.id) ? 'cursor-pointer bg-brand-50/60' : 'cursor-pointer hover:bg-gray-50'"
            >
              <Checkbox v-if="!rang(p)" :model-value="selection.includes(p.id)" :aria-label="`Choisir ${p.nom_avec_titre}`" @update:model-value="v => basculer(p.id, v)" />
              <Check v-else-if="rang(p) === 1" class="size-4 flex-none text-leaf-600" aria-hidden="true" />
              <CalendarX2 v-else class="size-4 flex-none text-destructive" aria-hidden="true" />
              <span class="flex size-8 flex-none items-center justify-center rounded-full text-[11px] font-semibold text-white" :class="rang(p) === 2 ? 'bg-gray-300' : couleurAvatar(p.nom_avec_titre)" aria-hidden="true">{{ initiales(p.nom_avec_titre) }}</span>
              <span class="min-w-0 flex-1">
                <span class="block break-words text-sm font-semibold" :class="rang(p) === 2 ? 'text-slate-400' : 'text-slate-700'">{{ p.nom_avec_titre }}</span>
                <span class="block truncate text-xs text-slate-400">{{ [p.fonction_libelle, p.equipe ?? 'Extérieur'].join(', ') }}</span>
                <span v-for="o in p.occupations" :key="o" class="block text-xs text-destructive">Occupé : {{ o }}</span>
                <span v-if="!p.occupations.length && roleActuel(p.id)" class="block text-xs text-sun-800">Déjà dans ce jury : {{ roleActuel(p.id)?.toLowerCase() }}. La cocher change son rôle.</span>
                <span v-else-if="!p.occupations.length && seance.est_soutenance && p.deja_affecte" class="block text-xs text-leaf-600">Déjà sur {{ p.deja_affecte }} de ces passages : le rôle sera mis à jour.</span>
              </span>
              <span class="flex flex-none flex-col items-end gap-1">
                <span v-if="rang(p) === 1" class="rounded bg-leaf-50 px-1.5 py-0.5 text-[11px] font-medium text-leaf-600">Déjà modérateur</span>
                <span v-else-if="!seance.est_soutenance && p.deja_affecte && !p.occupations.length" class="rounded bg-leaf-50 px-1.5 py-0.5 text-[11px] font-medium text-leaf-600">Déjà sur {{ p.deja_affecte }} sur {{ passages.length }}</span>
                <span v-if="!p.email && rang(p) !== 2" class="inline-flex items-center gap-1 rounded bg-sun-100 px-1.5 py-0.5 text-[11px] font-medium text-sun-800" title="Pas de convocation possible sans adresse e-mail"><MailX class="size-3" aria-hidden="true" /> Sans e-mail</span>
              </span>
            </label>
          </li>
          <li v-if="!visibles.length" class="px-3 py-6 text-center text-sm text-slate-400">
            {{ recherche.trim() ? `Personne ne s'appelle « ${recherche.trim()} » ici.` : equipe === 'exterieurs' ? 'Aucune personne extérieure enregistrée : utilisez la saisie libre.' : equipe === 'toutes' ? 'Aucune personne trouvée.' : 'Personne dans cette équipe.' }}
            <button v-if="equipe !== 'toutes'" type="button" class="mt-1 block w-full font-medium text-brand-700 hover:underline" @click="equipe = 'toutes'">Chercher dans toutes les équipes</button>
          </li>
          <li>
            <button type="button" class="flex w-full items-center gap-2 px-3 py-2.5 text-start text-sm font-medium text-brand-700 hover:bg-gray-50" @click="ouvrirSaisieLibre">
              <UserPlus class="size-4" /> Personne absente de la liste : saisie libre
            </button>
          </li>
        </ul>
      </div>

      </div>
      </div>

      <DialogFooter class="items-center gap-2 sm:justify-between">
        <p v-if="!saisieLibre && !chargement" class="text-xs text-slate-400 max-sm:text-center">{{ disponibles }} disponible{{ disponibles > 1 ? 's' : '' }} sur ce{{ passages.length > 1 ? 's' : '' }} créneau{{ passages.length > 1 ? 'x' : '' }}</p>
        <span v-else />
        <div class="flex w-full flex-col-reverse gap-2 sm:w-auto sm:flex-row">
          <Button variant="outline" @click="ouvert = false">{{ jury.length ? 'Terminer' : 'Annuler' }}</Button>
          <Button :disabled="envoi || !peutAffecter" @click="affecter">
            <Loader2 v-if="envoi" class="animate-spin" /><UserCheck v-else />
            {{ libelleBouton }}
          </Button>
        </div>
      </DialogFooter>
    </DialogContent>
  </Dialog>
</template>
