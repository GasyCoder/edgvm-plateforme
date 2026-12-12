<script setup lang="ts">
import { ArrowDown, ArrowLeft, ArrowUp, Award, Ban, CalendarClock, ChevronDown, ClipboardCheck, Clock, Contact, Download, FileText, Loader2, Mail, MapPin, Megaphone, MoreHorizontal, Pencil, Presentation, Printer, RefreshCw, Send, Trash2, UserCheck, UserPlus, Users, UsersRound, Wallet, X } from '@lucide/vue'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu'
import { AlertDialog, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from '@/components/ui/alert-dialog'
import { Input } from '@/components/ui/input'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Textarea } from '@/components/ui/textarea'
import type { IntervenantPassage, PassageSeance, RoleIntervenant, Seance } from '~/types'

/*
 * Une séance : programme des passages (créneaux), modérateurs et jury par passage (sélection multiple,
 * sans double réservation), horaires recalculables, convocations par e-mail et dans la plateforme.
 */
definePageMeta({ roles: ['super_admin', 'membre_ead', 'doctorant'] })

const route = useRoute()
const api = useApi()
const { data: seance, status, error } = useDonnees(`seance-${route.params.id}`, () => api<{ data: Seance }>(`/api/seances/${route.params.id}`).then(r => r.data))
useHead({ title: () => seance.value?.titre ?? 'Séance' })

const { estDoctorant } = useAuth()
const gerer = computed(() => !!seance.value?.peut.modifier && seance.value.statut !== 'annulee')
const passages = computed(() => seance.value?.passages ?? [])
const mettreAJour = (nouvelle: Seance) => { seance.value = nouvelle }

/* Sélection multiple des passages */
const selection = ref<number[]>([])

/* E-mail aux personnes de la séance (doctorants programmés, intervenants, ou passages cochés), déjà lié à la séance */
function ecrire(qui: 'tous' | 'doctorants' | 'intervenants', passagesChoisis: number[] = []) {
  navigateTo({ path: '/messages/ecrire', query: { seance: String(seance.value!.id), qui, ...(passagesChoisis.length ? { passages: passagesChoisis.join(',') } : {}) } })
}
watch(passages, liste => { selection.value = selection.value.filter(id => liste.some(p => p.id === id)) })
const toutCoche = computed<boolean | 'indeterminate'>(() => passages.value.length > 0 && passages.value.every(p => selection.value.includes(p.id)) ? true : selection.value.length ? 'indeterminate' : false)
const basculerTout = (coche: boolean | 'indeterminate') => { selection.value = coche === true ? passages.value.map(p => p.id) : [] }
const basculer = (id: number, coche: boolean | 'indeterminate') => { selection.value = coche === true ? [...selection.value, id] : selection.value.filter(s => s !== id) }

const dialogueSeance = ref(false)
const dialogueCandidats = ref(false)
const dialogueIntervenants = ref(false)
const passagesCibles = ref<PassageSeance[]>([])
function affecterA(liste: PassageSeance[]) {
  passagesCibles.value = liste
  dialogueIntervenants.value = true
}

const occupe = ref(false)
const { rafraichir: rafraichirEvaluations } = useEvaluations()
async function appeler(chemin: string, options: Parameters<typeof api>[1] = {}) {
  occupe.value = true
  try {
    const reponse = await api<{ data: Seance, message?: string, conflits?: string[] }>(chemin, options)
    mettreAJour(reponse.data)
    if (reponse.message) toast.success(reponse.message)
    /* Décision, admission ou information d'un candidat : la pastille « Évaluations » en tient compte */
    if (reponse.data.pour_candidats) rafraichirEvaluations()
    return reponse
  }
  catch (e) {
    const conflits = (e as { data?: { conflits?: string[] } }).data?.conflits
    toast.error(messageErreur(e), conflits?.length ? { description: conflits.slice(0, 4).join('\n') } : undefined)
    return null
  }
  finally {
    occupe.value = false
  }
}

const retirerIntervenant = (passage: PassageSeance, intervenant: IntervenantPassage) => appeler(`/api/passages/${passage.id}/intervenants/${intervenant.id}`, { method: 'DELETE' })
const retirerPassage = (passage: PassageSeance) => appeler(`/api/passages/${passage.id}`, { method: 'DELETE' })
const recalculer = (ordre?: number[]) => appeler(`/api/seances/${seance.value!.id}/replanifier`, { method: 'POST', body: { ordre } })
function deplacer(index: number, sens: -1 | 1) {
  const ids = passages.value.map(p => p.id)
  const cible = index + sens
  if (cible < 0 || cible >= ids.length) return
  ;[ids[index], ids[cible]] = [ids[cible]!, ids[index]!]
  recalculer(ids)
}

/* Modifier un passage : heure, durée, sujet */
const passageModifie = ref<PassageSeance | null>(null)
const formulairePassage = reactive({ heure_debut: '', duree: 30, sujet: '', specialite: '' })
const erreursPassage = ref<Record<string, string>>({})
function modifierPassage(passage: PassageSeance) {
  passageModifie.value = passage
  Object.assign(formulairePassage, { heure_debut: passage.heure_debut, duree: passage.duree, sujet: passage.sujet ?? '', specialite: passage.specialite ?? '' })
  erreursPassage.value = {}
}
async function enregistrerPassage() {
  if (!passageModifie.value) return
  occupe.value = true
  erreursPassage.value = {}
  try {
    const reponse = await api<{ data: Seance, message: string }>(`/api/passages/${passageModifie.value.id}`, { method: 'PUT', body: formulairePassage })
    mettreAJour(reponse.data)
    toast.success(reponse.message)
    passageModifie.value = null
  }
  catch (e) {
    erreursPassage.value = erreursDeValidation(e)
    if (!Object.keys(erreursPassage.value).length) toast.error(messageErreur(e))
  }
  finally {
    occupe.value = false
  }
}

/* Convocations */
const confirmationConvocation = ref(false)
const jamaisConvoques = computed(() => passages.value.filter(p => p.convocation === 'jamais').length)
const modifies = computed(() => passages.value.filter(p => p.convocation === 'modifiee').length)
const aEnvoyer = computed(() => jamaisConvoques.value + modifies.value)
const modeEnvoi = ref<'intelligent' | 'tous'>('intelligent')
watch(confirmationConvocation, (ouvert) => { if (ouvert) modeEnvoi.value = aEnvoyer.value ? 'intelligent' : 'tous' })
const sansModerateur = computed(() => seance.value?.est_soutenance ? 0 : passages.value.filter(p => !p.intervenants.some(i => i.role === 'moderateur')).length)
const sansPresident = computed(() => seance.value?.est_soutenance ? passages.value.filter(p => !p.intervenants.some(i => i.role === 'president')).length : 0)
/* Envoi : intelligent (jamais convoqués et modifiés), à tous, ou à certains passages (un par un, sélection) */
async function convoquer(mode: 'intelligent' | 'tous' | 'passages', ids: number[] = []) {
  confirmationConvocation.value = false
  const reponse = await appeler(`/api/seances/${seance.value!.id}/convoquer`, { method: 'POST', body: { mode, passages: ids } }) as { sans_email?: string[] } | null
  if (reponse && mode === 'passages') selection.value = []
  if (reponse?.sans_email?.length) toast.warning(`Sans e-mail, non convoqués : ${reponse.sans_email.join(', ')}.`)
}

/* Annuler ou supprimer la séance */
const confirmationFin = ref(false)
async function terminer() {
  confirmationFin.value = false
  if (seance.value!.convocations_envoyees_le) {
    await appeler(`/api/seances/${seance.value!.id}/annuler`, { method: 'POST' })
    return
  }
  try {
    await api(`/api/seances/${seance.value!.id}`, { method: 'DELETE' })
    toast.success('Séance supprimée.')
    clearNuxtData('seances')
    await navigateTo('/seances')
  }
  catch (e) {
    toast.error(messageErreur(e))
  }
}

const jour = (date: string) => new Date(`${date}T00:00:00`).toLocaleDateString('fr-FR', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })
/* Colonnes des intervenants : modération et jury, ou un seul jury de soutenance (président, rapporteurs...) */
const colonnes = computed<{ cle: string, titre: string, roles: RoleIntervenant[] }[]>(() => seance.value?.est_soutenance
  ? [{ cle: 'jury', titre: 'Jury', roles: ['president', 'rapporteur_interne', 'rapporteur_externe', 'rapporteur', 'examinateur', 'directeur', 'co_directeur', 'co_encadrant'] }]
  : [{ cle: 'moderateur', titre: 'Modération', roles: ['moderateur'] }, { cle: 'jury', titre: 'Jury', roles: ['jury'] }])
const parRoles = (passage: PassageSeance, roles: RoleIntervenant[]) => passage.intervenants.filter(i => roles.includes(i.role))
const ROLES_COURTS: Partial<Record<RoleIntervenant, string>> = { president: 'Président', rapporteur_interne: 'Rapporteur interne', rapporteur_externe: 'Rapporteur externe', rapporteur: 'Rapporteur', examinateur: 'Examinateur', directeur: 'Directeur', co_directeur: 'Co-directeur', co_encadrant: 'Co-encadrant' }

/* Avis de soutenance en PDF : toute la séance, les passages cochés ou un seul */
const dialogueAvis = ref(false)
const passagesAvis = ref<number[]>([])
function ouvrirAvis(ids: number[] = []) {
  passagesAvis.value = ids
  dialogueAvis.value = true
}

/* Soutenance : annonce à tous les doctorants, résultat du jury */
const confirmationAnnonce = ref(false)
async function annoncer() {
  confirmationAnnonce.value = false
  await appeler(`/api/seances/${seance.value!.id}/annoncer`, { method: 'POST' })
}
const MENTIONS = [['honorable', 'Honorable'], ['tres_honorable', 'Très honorable'], ['tres_honorable_felicitations', 'Très honorable avec les félicitations du jury']] as const
const passageResultat = ref<PassageSeance | null>(null)
const formulaireResultat = reactive({ mention: '', observation: '' })
const erreursResultat = ref<Record<string, string>>({})
function ouvrirResultat(passage: PassageSeance) {
  passageResultat.value = passage
  erreursResultat.value = {}
  Object.assign(formulaireResultat, { mention: passage.mention ?? '', observation: passage.decision_observation ?? '' })
}
async function enregistrerResultat(vider = false) {
  if (!passageResultat.value) return
  occupe.value = true
  erreursResultat.value = {}
  const f = formulaireResultat
  const corps = vider
    ? { mention: null, observation: null }
    : { mention: f.mention || null, observation: f.observation || null }
  try {
    const reponse = await api<{ data: Seance, message: string }>(`/api/passages/${passageResultat.value.id}/resultat`, { method: 'PUT', body: corps })
    mettreAJour(reponse.data)
    toast.success(reponse.message)
    passageResultat.value = null
  }
  catch (e) {
    erreursResultat.value = erreursDeValidation(e)
    if (!Object.keys(erreursResultat.value).length) toast.error(messageErreur(e))
  }
  finally {
    occupe.value = false
  }
}

/*
 * Séminaire, état d'avancement : fiches d'évaluation pré-remplies à imprimer, puis saisie du PV.
 * Présentation de projet : rien ici, la fiche de candidature se trouve sur la fiche du candidat.
 */
const fichesImprimables = computed(() => !!seance.value?.fiches_evaluation)
function imprimerFiches(ids: number[] = []) {
  window.open(`/telechargements/seances/${seance.value!.id}/fiches-evaluation.pdf${ids.length ? `?${ids.map(id => `passages[]=${id}`).join('&')}` : ''}`, '_blank', 'noopener')
}
/* Fiche de programme de la séance, d'après les passages placés */
const telechargerProgramme = (format: 'pdf' | 'xlsx') => window.open(`/telechargements/seances/${seance.value!.id}/programme.${format}`, '_blank', 'noopener')
const dialoguePv = ref(false)
const passagePv = ref<PassageSeance | null>(null)
function ouvrirPv(passage: PassageSeance) {
  passagePv.value = passage
  dialoguePv.value = true
}
async function rechargerSeance() {
  try {
    mettreAJour((await api<{ data: Seance }>(`/api/seances/${seance.value!.id}`)).data)
  }
  catch (e) {
    toast.error(messageErreur(e))
  }
}
const pvSaisis = computed(() => passages.value.filter(p => p.proces_verbal).length)
const th = 'border-y border-gray-300 px-2 py-2.5 text-start text-sm font-normal text-slate-400 first:ps-4 last:pe-4 sm:first:ps-5 sm:last:pe-5'
const td = 'border-b border-gray-200 px-2 py-3 align-top first:ps-4 last:pe-4 sm:first:ps-5 sm:last:pe-5'
</script>

<template>
  <div>
    <NuxtLink v-if="!estDoctorant" to="/seances" class="mb-4 inline-flex items-center gap-1.5 text-sm text-slate-500 hover:text-brand-700"><ArrowLeft class="size-4" /> Séances</NuxtLink>
    <AppRetour v-else class="mb-5 sm:mb-7" />

    <SqueletteFiche v-if="status === 'pending' && !seance" />
    <EtatVide v-else-if="error" :icone="Presentation" titre="Séance introuvable" texte="Elle a peut-être été supprimée, ou vous n'y avez pas accès." />

    <DoctorantSeance v-else-if="seance && estDoctorant" :seance="seance" />

    <div v-else-if="seance" class="grid gap-6">
      <!-- En-tête -->
      <header class="flex flex-wrap items-start justify-between gap-4">
        <div class="flex min-w-0 items-start gap-4">
          <AppIcone nom="seances" :date="seance.date" class="size-12" />
          <div class="min-w-0">
            <p class="text-xs font-semibold uppercase tracking-wider text-brand-600">{{ seance.type_libelle }}</p>
            <div class="flex items-start gap-1.5">
              <h1 class="text-2xl font-bold tracking-tight text-brand-900">{{ seance.titre }}</h1>
              <Button
                v-if="gerer"
                variant="ghost"
                size="icon-sm"
                class="mt-0.5 flex-none text-slate-400 hover:bg-brand-50 hover:text-brand-700"
                title="Modifier la séance"
                aria-label="Modifier la séance"
                @click="dialogueSeance = true"
              >
                <Pencil />
              </Button>
            </div>
            <p class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-sm text-slate-500">
              <span class="inline-flex items-center gap-1.5 first-letter:uppercase"><CalendarClock class="size-4" aria-hidden="true" />{{ jour(seance.date) }}, {{ seance.heure_debut }}{{ seance.heure_fin ? ` à ${seance.heure_fin}` : '' }}</span>
              <span v-if="seance.lieu" class="inline-flex items-center gap-1.5"><MapPin class="size-4" aria-hidden="true" />{{ seance.lieu }}</span>
              <span class="inline-flex items-center gap-1.5"><Clock class="size-4" aria-hidden="true" />{{ seance.duree_passage }} min par passage{{ seance.pause ? `, ${seance.pause} min de pause` : '' }}</span>
            </p>
            <div class="mt-2 flex flex-wrap gap-2 text-xs">
              <span class="rounded px-2 py-0.5 font-semibold" :class="{ brouillon: 'bg-gray-100 text-slate-600', publiee: 'bg-leaf-50 text-leaf-600', annulee: 'bg-red-50 text-destructive' }[seance.statut]">{{ seance.statut_libelle }}</span>
              <span v-if="seance.est_soutenance && seance.annoncee_le" class="inline-flex items-center gap-1 rounded bg-brand-50 px-2 py-0.5 font-semibold text-brand-800"><Megaphone class="size-3.5" aria-hidden="true" />Annoncée aux doctorants {{ depuis(seance.annoncee_le) }}</span>
              <span v-if="seance.exige_paiement_solde" class="inline-flex items-center gap-1 rounded bg-sun-50 px-2 py-0.5 font-semibold text-sun-700"><Wallet class="size-3.5" aria-hidden="true" />Réservé aux doctorants à jour de paiement</span>
            </div>
          </div>
        </div>
        <div v-if="gerer || seance.peut.telecharger_programme" class="flex flex-wrap gap-2">
          <DropdownMenu v-if="seance.peut.telecharger_programme">
            <DropdownMenuTrigger as-child>
              <Button variant="outline" class="bg-white" :disabled="!passages.length"><Download /> Fiche de programme <ChevronDown class="size-4 text-slate-400" /></Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="start">
              <DropdownMenuItem @select="telechargerProgramme('pdf')"><AppFichier nom="programme.pdf" class="!h-7 !w-6" /> PDF, à imprimer ou afficher</DropdownMenuItem>
              <DropdownMenuItem @select="telechargerProgramme('xlsx')"><AppFichier nom="programme.xlsx" class="!h-7 !w-6" /> Excel, modifiable</DropdownMenuItem>
            </DropdownMenuContent>
          </DropdownMenu>
          <template v-if="gerer">
            <Button variant="outline" class="bg-white" @click="dialogueCandidats = true"><UserPlus /> {{ seance.pour_candidats ? 'Programmer des candidats' : 'Programmer des doctorants' }}</Button>
            <Button v-if="fichesImprimables" variant="outline" class="bg-white" :disabled="!passages.length" @click="imprimerFiches()"><Printer /> Fiches d'évaluation</Button>
            <Button v-if="seance.est_soutenance" variant="outline" class="bg-white" :disabled="!passages.length" @click="ouvrirAvis()"><FileText /> Avis de soutenance</Button>
            <Button v-if="seance.est_soutenance" variant="outline" class="bg-white" :disabled="!passages.length || occupe" @click="confirmationAnnonce = true">
              <Megaphone /> {{ seance.annoncee_le ? 'Annoncer de nouveau' : 'Annoncer aux doctorants' }}
            </Button>
            <DropdownMenu>
              <DropdownMenuTrigger as-child>
                <Button variant="outline" class="bg-white" :disabled="!passages.length"><Mail /> E-mail <ChevronDown class="size-4 text-slate-400" /></Button>
              </DropdownMenuTrigger>
              <DropdownMenuContent align="start">
                <DropdownMenuItem @select="ecrire('tous')"><UsersRound /> À tous les participants</DropdownMenuItem>
                <DropdownMenuItem @select="ecrire('doctorants')"><Users /> {{ seance.pour_candidats ? 'Aux candidats programmés' : 'Aux doctorants programmés' }}</DropdownMenuItem>
                <DropdownMenuItem @select="ecrire('intervenants')"><Contact /> {{ seance.est_soutenance ? 'Au jury' : 'Aux modérateurs et au jury' }}</DropdownMenuItem>
              </DropdownMenuContent>
            </DropdownMenu>
            <Button :disabled="!passages.length || occupe" @click="confirmationConvocation = true">
              <Send /> Envoyer les convocations
              <span v-if="aEnvoyer" class="rounded-full bg-white/20 px-1.5 text-xs font-bold tabular-nums">{{ aEnvoyer }}</span>
            </Button>
            <DropdownMenu>
              <DropdownMenuTrigger as-child><Button variant="outline" size="icon" class="bg-white" aria-label="Plus d'actions"><MoreHorizontal /></Button></DropdownMenuTrigger>
              <DropdownMenuContent align="end">
                <DropdownMenuItem :disabled="!passages.length" @select="recalculer()"><RefreshCw /> Recalculer les horaires</DropdownMenuItem>
                <DropdownMenuSeparator />
                <DropdownMenuItem class="text-destructive" @select="confirmationFin = true">
                  <template v-if="seance.convocations_envoyees_le"><Ban /> Annuler la séance</template>
                  <template v-else><Trash2 /> Supprimer la séance</template>
                </DropdownMenuItem>
              </DropdownMenuContent>
            </DropdownMenu>
          </template>
        </div>
      </header>

      <p v-if="seance.description" class="max-w-4xl whitespace-pre-line rounded-md border border-gray-300 bg-white p-4 text-sm leading-relaxed text-slate-600">{{ seance.description }}</p>

      <!-- Programme -->
      <section class="-mx-3 border-y border-gray-300 bg-white sm:mx-0 sm:rounded-md sm:border-x" aria-labelledby="titre-programme">
        <div class="flex flex-wrap items-center gap-3 px-4 py-4 sm:px-5">
          <template v-if="selection.length && gerer">
            <span class="text-sm font-semibold text-slate-700">{{ selection.length }} passage{{ selection.length > 1 ? 's' : '' }} sélectionné{{ selection.length > 1 ? 's' : '' }}</span>
            <Button size="sm" @click="affecterA(passages.filter(p => selection.includes(p.id)))"><UserCheck /> {{ seance.est_soutenance ? 'Jury' : 'Modérateurs et jury' }}</Button>
            <Button size="sm" variant="outline" :disabled="occupe" @click="convoquer('passages', selection)"><Send /> Convoquer la sélection</Button>
            <Button v-if="fichesImprimables" size="sm" variant="outline" @click="imprimerFiches(selection)"><Printer /> Fiches d'évaluation</Button>
            <Button v-if="seance.est_soutenance" size="sm" variant="outline" @click="ouvrirAvis(selection)"><FileText /> Avis de soutenance</Button>
            <Button size="sm" variant="outline" @click="ecrire('tous', selection)"><Mail /> E-mail à la sélection</Button>
            <Button size="sm" variant="ghost" @click="selection = []"><X /> Désélectionner</Button>
          </template>
          <template v-else>
            <h2 id="titre-programme" class="font-bold text-slate-700">Programme <span class="font-normal text-slate-400">({{ passages.length }} passage{{ passages.length > 1 ? 's' : '' }})</span></h2>
            <p v-if="gerer && passages.length && !seance.est_soutenance" class="text-sm text-slate-400">Cochez plusieurs passages pour leur donner les mêmes modérateurs ou le même jury.</p>
            <p v-if="gerer && sansModerateur" class="ms-auto text-sm text-sun-700">{{ sansModerateur }} sans modérateur</p>
            <p v-if="gerer && sansPresident" class="ms-auto text-sm text-sun-700">{{ sansPresident }} sans président du jury</p>
            <p v-if="gerer && seance.saisie_pv_ouverte && passages.length" class="text-sm" :class="[pvSaisis < passages.length ? 'text-sun-700' : 'text-leaf-600', sansModerateur ? '' : 'ms-auto']">PV saisis : {{ pvSaisis }} sur {{ passages.length }}</p>
          </template>
        </div>

        <EtatVide v-if="!passages.length" :icone="UserPlus" titre="Aucun passage" :texte="gerer ? 'Programmez des doctorants : ils se placent à la suite, à partir de l\'heure de début.' : undefined" class="border-none" />

        <div v-else class="relative overflow-x-auto">
          <table class="w-full border-collapse" :class="occupe ? 'opacity-60' : ''">
            <thead>
              <tr>
                <th v-if="gerer" :class="th" class="w-10"><Checkbox :model-value="toutCoche" aria-label="Tout sélectionner" @update:model-value="basculerTout" /></th>
                <th :class="th" class="w-28">Horaire</th>
                <th :class="th">{{ seance.pour_candidats ? 'Candidat' : 'Doctorant' }}</th>
                <th :class="th" class="hidden lg:table-cell">Sujet</th>
                <th v-for="colonne in colonnes" :key="colonne.cle" :class="th">{{ colonne.titre }}</th>
                <th v-if="seance.est_soutenance" :class="th">Résultat</th>
                <th v-if="seance.fiches_evaluation" :class="th">PV</th>
                <th v-if="gerer" :class="th" class="w-24"><span class="sr-only">Actions</span></th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(passage, index) in passages" :key="passage.id" class="group transition-colors hover:bg-gray-50" :class="selection.includes(passage.id) ? 'bg-brand-50/50' : ''">
                <td v-if="gerer" :class="td"><Checkbox :model-value="selection.includes(passage.id)" :aria-label="`Sélectionner ${passage.doctorant.nom_complet}`" @update:model-value="v => basculer(passage.id, v)" /></td>
                <td :class="td" class="whitespace-nowrap">
                  <span class="block text-sm font-bold tabular-nums text-slate-700">{{ passage.heure_debut }}</span>
                  <span class="block text-xs tabular-nums text-slate-400">à {{ passage.heure_fin }}</span>
                  <span v-if="passage.convocation === 'a_jour'" class="mt-1 inline-block rounded bg-leaf-50 px-1.5 text-[11px] font-medium text-leaf-600" :title="passage.convoque_le ? `Envoyée ${depuis(passage.convoque_le)}` : undefined">Convoqué</span>
                  <span v-else-if="passage.convocation === 'modifiee'" class="mt-1 inline-block rounded bg-sun-100 px-1.5 text-[11px] font-medium text-sun-700" title="Horaire, sujet, lieu, modérateurs ou jury changés depuis l'envoi">À reconvoquer</span>
                  <span v-else-if="gerer && seance.convocations_envoyees_le" class="mt-1 inline-block rounded bg-gray-100 px-1.5 text-[11px] font-medium text-slate-500">Non convoqué</span>
                </td>
                <td :class="td">
                  <div class="flex items-start gap-3">
                    <img v-if="passage.doctorant.photo_url" :src="passage.doctorant.photo_url" alt="" class="size-9 flex-none rounded-full object-cover object-top">
                    <span v-else class="flex size-9 flex-none items-center justify-center rounded-full text-xs font-semibold text-white" :class="couleurAvatar(passage.doctorant.nom_complet)">{{ initiales(passage.doctorant.nom_complet) }}</span>
                    <div class="min-w-0">
                      <NuxtLink v-if="gerer" :to="cheminDossier({ id: passage.doctorant.id, est_candidat: passage.doctorant.statut === 'candidat' })" class="block text-sm font-semibold text-slate-700 hover:text-brand-700">{{ passage.doctorant.nom_complet }}</NuxtLink>
                      <span v-else class="block text-sm font-semibold text-slate-700">{{ passage.doctorant.nom_complet }}</span>
                      <span class="text-xs text-slate-400">{{ [passage.doctorant.niveau, passage.doctorant.equipe].filter(Boolean).join(', ') }}</span>
                      <p v-if="passage.sujet" class="line-clamp-2 max-w-xs text-xs text-slate-500 lg:hidden">{{ passage.sujet }}</p>
                    </div>
                  </div>
                </td>
                <td :class="td" class="hidden lg:table-cell"><p class="line-clamp-2 max-w-sm text-sm text-slate-500">{{ passage.sujet }}</p></td>
                <td v-for="colonne in colonnes" :key="colonne.cle" :class="td">
                  <ul class="grid gap-1">
                    <li v-for="intervenant in parRoles(passage, colonne.roles)" :key="intervenant.id" class="inline-flex max-w-[16rem] items-center gap-1 rounded bg-gray-100 py-0.5 pe-1 ps-2 text-xs text-slate-600">
                      <span class="truncate"><span v-if="ROLES_COURTS[intervenant.role]" class="font-semibold text-slate-500">{{ ROLES_COURTS[intervenant.role] }} : </span>{{ intervenant.nom_avec_titre }}</span>
                      <button v-if="gerer" type="button" class="rounded p-0.5 text-slate-400 hover:bg-white hover:text-destructive" :aria-label="`Retirer ${intervenant.nom_avec_titre}`" @click="retirerIntervenant(passage, intervenant)"><X class="size-3" /></button>
                    </li>
                    <li v-if="!parRoles(passage, colonne.roles).length" class="text-xs" :class="colonne.cle === 'moderateur' && gerer ? 'text-sun-700' : 'text-slate-300'">Aucun</li>
                  </ul>
                  <button v-if="gerer && colonne === colonnes[0]" type="button" class="mt-1 text-xs font-medium text-brand-700 hover:underline" @click="affecterA([passage])">+ Ajouter</button>
                </td>
                <td v-if="seance.est_soutenance" :class="td">
                  <button v-if="gerer" type="button" class="rounded px-2 py-0.5 text-start text-xs font-semibold hover:ring-1 hover:ring-brand-300" :class="passage.mention ? 'bg-leaf-50 text-leaf-600' : 'bg-gray-100 text-slate-500'" @click="ouvrirResultat(passage)">{{ passage.mention_libelle ?? 'Saisir le résultat' }}</button>
                  <span v-else class="inline-block rounded px-2 py-0.5 text-xs font-semibold" :class="passage.mention ? 'bg-leaf-50 text-leaf-600' : 'bg-gray-100 text-slate-500'">{{ passage.mention_libelle ?? 'À venir' }}</span>
                </td>
                <td v-if="seance.fiches_evaluation" :class="td">
                  <button v-if="gerer && seance.saisie_pv_ouverte" type="button" class="inline-flex items-center gap-1 rounded px-2 py-0.5 text-start text-xs font-semibold hover:ring-1 hover:ring-brand-300" :class="classeAvis(passage.proces_verbal?.avis_comite)" @click="ouvrirPv(passage)">
                    {{ passage.proces_verbal?.avis_comite_libelle ?? 'Saisir le PV' }}
                    <ClipboardCheck v-if="passage.proces_verbal?.a_fiche_signee" class="size-3.5" aria-label="Fiche signée jointe" />
                  </button>
                  <span v-else-if="passage.proces_verbal" class="inline-block rounded px-2 py-0.5 text-xs font-semibold" :class="classeAvis(passage.proces_verbal.avis_comite)">{{ passage.proces_verbal.avis_comite_libelle }}</span>
                  <span v-else-if="gerer" class="inline-block rounded bg-gray-100 px-2 py-0.5 text-xs text-slate-500" :title="`La saisie du PV s'ouvre le jour de la séance`">Saisie dès le {{ formaterDate(seance.date) }}</span>
                  <span v-else class="inline-block rounded bg-gray-100 px-2 py-0.5 text-xs font-semibold text-slate-500">À venir</span>
                </td>
                <td v-if="gerer" :class="td" class="text-end">
                  <div class="flex justify-end">
                    <Button variant="ghost" size="icon-sm" class="text-slate-400" :disabled="index === 0 || occupe" :aria-label="`Avancer ${passage.doctorant.nom_complet}`" @click="deplacer(index, -1)"><ArrowUp /></Button>
                    <Button variant="ghost" size="icon-sm" class="text-slate-400" :disabled="index === passages.length - 1 || occupe" :aria-label="`Reculer ${passage.doctorant.nom_complet}`" @click="deplacer(index, 1)"><ArrowDown /></Button>
                    <DropdownMenu>
                      <DropdownMenuTrigger as-child><Button variant="ghost" size="icon-sm" class="text-slate-400" :aria-label="`Actions pour ${passage.doctorant.nom_complet}`"><MoreHorizontal /></Button></DropdownMenuTrigger>
                      <DropdownMenuContent align="end">
                        <DropdownMenuItem @select="modifierPassage(passage)"><Clock /> Modifier l'horaire ou le sujet</DropdownMenuItem>
                        <DropdownMenuItem v-if="seance.est_soutenance" @select="ouvrirAvis([passage.id])"><FileText /> Avis de soutenance</DropdownMenuItem>
                        <DropdownMenuItem v-if="seance.est_soutenance" @select="ouvrirResultat(passage)"><Award /> Résultat de la soutenance</DropdownMenuItem>
                        <DropdownMenuItem v-if="fichesImprimables" @select="imprimerFiches([passage.id])"><Printer /> Fiche d'évaluation</DropdownMenuItem>
                        <DropdownMenuItem v-if="seance.fiches_evaluation" :disabled="!seance.saisie_pv_ouverte" @select="ouvrirPv(passage)"><ClipboardCheck /> {{ passage.proces_verbal ? 'Modifier le PV' : seance.saisie_pv_ouverte ? 'Saisir le PV' : `Saisir le PV (dès le ${formaterDate(seance.date)})` }}</DropdownMenuItem>
                        <DropdownMenuItem @select="affecterA([passage])"><UserCheck /> {{ seance.est_soutenance ? 'Jury' : 'Modérateurs et jury' }}</DropdownMenuItem>
                        <DropdownMenuItem @select="ecrire('tous', [passage.id])"><Mail /> Envoyer un e-mail</DropdownMenuItem>
                        <DropdownMenuItem @select="convoquer('passages', [passage.id])"><Send /> {{ passage.convocation === 'jamais' ? 'Envoyer la convocation' : 'Renvoyer la convocation' }}</DropdownMenuItem>
                        <DropdownMenuSeparator />
                        <DropdownMenuItem class="text-destructive" @select="retirerPassage(passage)"><Trash2 /> Retirer de la séance</DropdownMenuItem>
                      </DropdownMenuContent>
                    </DropdownMenu>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>

      <template v-if="gerer">
        <DialogueSeance v-model:open="dialogueSeance" :seance="seance" @enregistre="mettreAJour" />
        <DialogueCandidatsSeance v-model:open="dialogueCandidats" :seance="seance" @ajoute="mettreAJour" />
        <DialogueIntervenants v-model:open="dialogueIntervenants" :seance="seance" :passages="passagesCibles" @affecte="s => { mettreAJour(s); selection = [] }" @perime="selection = []; refreshNuxtData(`seance-${route.params.id}`)" />
        <DialogueProcesVerbal v-model:open="dialoguePv" :passage="passagePv" @enregistre="rechargerSeance" />
      </template>

      <DialogueAvisSoutenance v-if="gerer && seance.est_soutenance" v-model:open="dialogueAvis" :seance="seance.id" :passages="passagesAvis" />

      <!-- Modifier un passage -->
      <Dialog :open="passageModifie !== null" @update:open="o => { if (!o) passageModifie = null }">
        <DialogContent class="sm:max-w-md">
          <DialogHeader>
            <DialogTitle>Passage de {{ passageModifie?.doctorant.nom_complet }}</DialogTitle>
            <DialogDescription>Refusé si le doctorant, un modérateur ou un membre du jury est déjà pris à cette heure.</DialogDescription>
          </DialogHeader>
          <form id="form-passage" class="grid gap-4 sm:grid-cols-2" novalidate @submit.prevent="enregistrerPassage">
            <ChampFormulaire libelle="Début" pour="passage-heure" :erreur="erreursPassage.heure_debut" requis>
              <Input id="passage-heure" v-model="formulairePassage.heure_debut" type="time" />
            </ChampFormulaire>
            <ChampFormulaire libelle="Durée (minutes)" pour="passage-duree" :erreur="erreursPassage.duree" requis>
              <Input id="passage-duree" v-model.number="formulairePassage.duree" type="number" min="5" max="480" />
            </ChampFormulaire>
            <ChampFormulaire libelle="Sujet présenté" pour="passage-sujet" :erreur="erreursPassage.sujet" aide="Par défaut, le sujet de thèse." class="sm:col-span-2">
              <Textarea id="passage-sujet" v-model="formulairePassage.sujet" rows="3" class="resize-y" />
            </ChampFormulaire>
            <ChampFormulaire v-if="seance.est_soutenance" libelle="Spécialité" pour="passage-specialite" :erreur="erreursPassage.specialite" aide="Imprimée sur l'avis de soutenance." class="sm:col-span-2">
              <Input id="passage-specialite" v-model="formulairePassage.specialite" maxlength="190" placeholder="Ex. : Biologie et gestion de ressources marines" />
            </ChampFormulaire>
          </form>
          <DialogFooter>
            <Button variant="outline" @click="passageModifie = null">Annuler</Button>
            <Button type="submit" form="form-passage" :disabled="occupe"><Loader2 v-if="occupe" class="animate-spin" /> Enregistrer</Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      <!-- Résultat d'une soutenance -->
      <Dialog :open="passageResultat !== null" @update:open="o => { if (!o) passageResultat = null }">
        <DialogContent class="sm:max-w-md">
          <DialogHeader>
            <DialogTitle>Résultat de la soutenance</DialogTitle>
            <DialogDescription>{{ passageResultat?.doctorant.nom_complet }}. Sert à délivrer l'attestation de soutenance.</DialogDescription>
          </DialogHeader>
          <form id="form-resultat" class="grid gap-4" novalidate @submit.prevent="enregistrerResultat()">
            <ChampFormulaire libelle="Mention" pour="resultat-mention" :erreur="erreursResultat.mention">
              <Select v-model="formulaireResultat.mention">
                <SelectTrigger id="resultat-mention" class="w-full"><SelectValue placeholder="Choisir" /></SelectTrigger>
                <SelectContent>
                  <SelectItem v-for="[valeur, libelle] in MENTIONS" :key="valeur" :value="valeur">{{ libelle }}</SelectItem>
                </SelectContent>
              </Select>
            </ChampFormulaire>
            <ChampFormulaire libelle="Observation" pour="resultat-observation" :erreur="erreursResultat.observation">
              <Textarea id="resultat-observation" v-model="formulaireResultat.observation" rows="2" class="resize-y" />
            </ChampFormulaire>
          </form>
          <DialogFooter class="gap-2">
            <Button v-if="passageResultat?.mention" variant="ghost" class="text-slate-500 sm:me-auto" :disabled="occupe" @click="enregistrerResultat(true)">Retirer le résultat</Button>
            <Button variant="outline" @click="passageResultat = null">Annuler</Button>
            <Button type="submit" form="form-resultat" :disabled="occupe"><Loader2 v-if="occupe" class="animate-spin" /> Enregistrer</Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      <!-- Annonce d'une soutenance -->
      <AlertDialog v-model:open="confirmationAnnonce">
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>{{ seance.annoncee_le ? 'Annoncer de nouveau la soutenance ?' : 'Annoncer la soutenance ?' }}</AlertDialogTitle>
            <AlertDialogDescription>
              Tous les doctorants inscrits reçoivent l'annonce (date, heure, lieu, titre de la thèse, jury), dans la plateforme et par e-mail. La séance devient visible par eux.
            </AlertDialogDescription>
          </AlertDialogHeader>
          <p v-if="sansPresident" class="text-sm text-sun-700">Attention : {{ sansPresident }} passage(s) sans président du jury.</p>
          <AlertDialogFooter>
            <AlertDialogCancel>Annuler</AlertDialogCancel>
            <Button :disabled="occupe" @click="annoncer"><Megaphone /> Annoncer</Button>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>

      <!-- Convocations -->
      <AlertDialog v-model:open="confirmationConvocation">
        <AlertDialogContent class="sm:max-w-lg">
          <AlertDialogHeader>
            <AlertDialogTitle>Envoyer les convocations</AlertDialogTitle>
            <AlertDialogDescription>
              Chaque doctorant reçoit son horaire ; chaque {{ seance.est_soutenance ? 'membre du jury' : 'modérateur et membre du jury' }}, la liste complète de ses passages. Par e-mail, et dans la plateforme s'il y a un compte.
            </AlertDialogDescription>
          </AlertDialogHeader>
          <fieldset class="grid gap-2">
            <legend class="sr-only">À qui envoyer</legend>
            <label class="flex cursor-pointer gap-3 rounded-md border p-3 text-sm has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-brand-500" :class="[modeEnvoi === 'intelligent' ? 'border-brand-500 bg-brand-50' : 'border-gray-300', !aEnvoyer ? 'cursor-not-allowed opacity-60' : '']">
              <input v-model="modeEnvoi" type="radio" value="intelligent" class="mt-1 accent-brand-700" :disabled="!aEnvoyer">
              <span>
                <span class="block font-semibold text-slate-700">Seulement ce qui reste à envoyer <span class="font-normal text-slate-400">(conseillé)</span></span>
                <span class="text-slate-500">
                  <template v-if="aEnvoyer">{{ [jamaisConvoques ? `${jamaisConvoques} jamais convoqué(s)` : '', modifies ? `${modifies} modifié(s) depuis l'envoi` : ''].filter(Boolean).join(', ') }}. Les autres ne reçoivent rien en double.</template>
                  <template v-else>Tout le monde a déjà une convocation à jour.</template>
                </span>
              </span>
            </label>
            <label class="flex cursor-pointer gap-3 rounded-md border p-3 text-sm has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-brand-500" :class="modeEnvoi === 'tous' ? 'border-brand-500 bg-brand-50' : 'border-gray-300'">
              <input v-model="modeEnvoi" type="radio" value="tous" class="mt-1 accent-brand-700">
              <span>
                <span class="block font-semibold text-slate-700">Tout le monde ({{ passages.length }} passage{{ passages.length > 1 ? 's' : '' }})</span>
                <span class="text-slate-500">Pour un rappel la veille, par exemple.</span>
              </span>
            </label>
          </fieldset>
          <p v-if="sansModerateur" class="text-sm text-sun-700">Attention : {{ sansModerateur }} passage(s) sans modérateur.</p>
          <p class="text-xs text-slate-400">Pour un seul doctorant ou une sélection : utilisez le menu du passage ou cochez les passages.</p>
          <AlertDialogFooter>
            <AlertDialogCancel>Annuler</AlertDialogCancel>
            <Button :disabled="occupe || (modeEnvoi === 'intelligent' && !aEnvoyer)" @click="convoquer(modeEnvoi)">
              <Loader2 v-if="occupe" class="animate-spin" /><Send v-else />
              Envoyer {{ modeEnvoi === 'intelligent' ? `(${aEnvoyer})` : `à tous (${passages.length})` }}
            </Button>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>

      <!-- Annuler ou supprimer -->
      <AlertDialog v-model:open="confirmationFin">
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>{{ seance.convocations_envoyees_le ? 'Annuler la séance ?' : 'Supprimer la séance ?' }}</AlertDialogTitle>
            <AlertDialogDescription>
              {{ seance.convocations_envoyees_le
                ? 'Les convocations sont déjà parties : la séance reste visible comme annulée, et les modérateurs et le jury redeviennent disponibles sur ces créneaux. Prévenez les personnes concernées.'
                : 'La séance et son programme seront supprimés.' }}
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel>Retour</AlertDialogCancel>
            <Button variant="destructive" @click="terminer">{{ seance.convocations_envoyees_le ? 'Annuler la séance' : 'Supprimer' }}</Button>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </div>
  </div>
</template>
