<script setup lang="ts">
import { ArrowDown, ArrowLeft, ArrowUp, ArrowUpDown, Ban, CalendarClock, ChevronDown, ClipboardCheck, Clock, Coffee, Contact, Download, FileText, Loader2, Mail, MapPin, Link2, Megaphone, MoreHorizontal, Pencil, Plus, Presentation, Printer, RefreshCw, Repeat, Search, Send, Trash2, UserCheck, UserPlus, Users, UsersRound, Wallet, X } from '@lucide/vue'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuSub, DropdownMenuSubContent, DropdownMenuSubTrigger, DropdownMenuTrigger } from '@/components/ui/dropdown-menu'
import { AlertDialog, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from '@/components/ui/alert-dialog'
import { Input } from '@/components/ui/input'
import { Textarea } from '@/components/ui/textarea'
import type { ModeConvocation } from '@/components/DialogueConvocations.vue'
import type { IntervenantPassage, PassageSeance, RoleIntervenant, Seance } from '~/types'

/*
 * Une séance : programme des passages (créneaux), modérateurs (jury pour une soutenance) par passage (sélection multiple,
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
/* Recherche dans le programme : les passages cochés le restent d'une recherche à l'autre */
const recherche = ref('')
const enRecherche = computed(() => recherche.value.trim() !== '')
const affiches = computed(() => enRecherche.value
  ? passages.value.filter(p => contientMots([p.doctorant.nom_complet, p.doctorant.matricule, p.doctorant.niveau, p.doctorant.equipe, p.cas_special ? 'Cas spécial' : null, p.sujet, p.heure_debut, ...p.intervenants.map(i => i.nom_avec_titre)], recherche.value))
  : passages.value)
const toutCoche = computed<boolean | 'indeterminate'>(() => affiches.value.length > 0 && affiches.value.every(p => selection.value.includes(p.id)) ? true : affiches.value.some(p => selection.value.includes(p.id)) ? 'indeterminate' : false)
const basculerTout = (coche: boolean | 'indeterminate') => {
  const ids = affiches.value.map(p => p.id)
  selection.value = [...selection.value.filter(id => !ids.includes(id)), ...(coche === true ? ids : [])]
}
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
/* Pauses : ligne entre deux passages quand l'attente est plus longue que l'écart habituel, ou nommée */
const enMinutes = (heure: string) => {
  const [h, m] = heure.split(':').map(Number)
  return h! * 60 + m!
}
function pauseAvant(index: number) {
  if (enRecherche.value || index === 0 || !seance.value) return null
  const precedent = passages.value[index - 1]!
  const minutes = enMinutes(passages.value[index]!.heure_debut) - enMinutes(precedent.heure_fin)
  const nom = seance.value.pauses?.[precedent.heure_fin] ?? null
  if (minutes <= 0 || (!nom && (minutes < 10 || minutes <= seance.value.pause))) return null
  return { apres: precedent, debut: precedent.heure_fin, fin: passages.value[index]!.heure_debut, minutes, nom: nom ?? 'Pause' }
}
const nombreColonnes = computed(() => 3 + (gerer.value ? 2 : 0) + colonnes.value.length + (seance.value?.fiches_evaluation ? 1 : 0))
const dialoguePause = ref(false)
const passagePause = ref<PassageSeance | null>(null)
function ouvrirPause(passage: PassageSeance | null) {
  passagePause.value = passage
  dialoguePause.value = true
}
const retirerPause = (passage: PassageSeance) => appeler(`/api/passages/${passage.id}/pause`, { method: 'PUT', body: { duree: 0 } })

/* Remplacer un modérateur (ou un membre du jury) par une autre personne : ce passage ou tous ses passages */
const dialogueRemplacer = ref(false)
const remplacement = ref<{ passages: PassageSeance[], intervenant: IntervenantPassage } | null>(null)
function remplacerIntervenant(passage: PassageSeance | PassageSeance[], intervenant: IntervenantPassage) {
  remplacement.value = { passages: Array.isArray(passage) ? passage : [passage], intervenant }
  dialogueIntervenants.value = false
  dialogueRemplacer.value = true
}
/* Passages cochés et les modérateurs (ou le jury) qu'ils ont, avec sur combien de ces passages */
const passagesCoches = computed(() => passages.value.filter(p => selection.value.includes(p.id)))
const intervenantsCoches = computed(() => {
  const liste = new Map<number, { intervenant: IntervenantPassage, nombre: number }>()
  passagesCoches.value.forEach(p => parRoles(p, colonnes.value[0]!.roles).forEach((i) => {
    liste.set(i.id, { intervenant: i, nombre: (liste.get(i.id)?.nombre ?? 0) + 1 })
  }))
  return [...liste.values()].sort((a, b) => b.nombre - a.nombre || a.intervenant.nom_avec_titre.localeCompare(b.intervenant.nom_avec_titre))
})
/* Ordre des modérateurs (ou du jury) : fenêtre, ou glisser une pastille sur une autre ; une ligne cochée entraîne toute la sélection */
const dialogueOrdre = ref(false)
const ordrePassages = ref<PassageSeance[]>([])
function ouvrirOrdre(liste: PassageSeance[]) {
  ordrePassages.value = liste
  dialogueOrdre.value = true
}
const glisse = ref<{ passage: number, index: number } | null>(null)
const survol = ref<{ passage: number, index: number } | null>(null)
function deposerModerateur(passage: PassageSeance, index: number) {
  const depart = glisse.value
  glisse.value = null
  survol.value = null
  if (!depart || depart.passage !== passage.id || depart.index === index) return
  const ordre = [...parRoles(passage, colonnes.value[0]!.roles)]
  const [deplace] = ordre.splice(depart.index, 1)
  ordre.splice(index, 0, deplace!)
  const cibles = selection.value.includes(passage.id) && selection.value.length > 1 ? passagesCoches.value : [passage]
  /* Tout de suite à l'écran, puis la réponse du serveur fait foi */
  passage.intervenants = [...ordre, ...passage.intervenants.filter(i => !ordre.includes(i))]
  appeler(`/api/seances/${seance.value!.id}/ordre-intervenants`, { method: 'POST', body: { passages: cibles.map(p => p.id), membres: ordre.map(i => i.id) } })
}
const retirerDesCoches = (intervenant: IntervenantPassage) => appeler(`/api/seances/${seance.value!.id}/retirer-intervenant`, {
  method: 'POST',
  body: { ancien: intervenant.id, passages: passagesCoches.value.filter(p => p.intervenants.some(i => i.id === intervenant.id)).map(p => p.id) },
})
/* Retirer un passage : les suivants peuvent avancer d'une place */
const passageRetire = ref<PassageSeance | null>(null)
const combler = ref(true)
const dernierPassage = computed(() => passageRetire.value?.id === passages.value.at(-1)?.id)
function demanderRetrait(passage: PassageSeance) {
  combler.value = true
  passageRetire.value = passage
}
async function retirerPassage() {
  const passage = passageRetire.value
  if (!passage) return
  const avancer = combler.value && !dernierPassage.value
  passageRetire.value = null
  await appeler(`/api/passages/${passage.id}`, { method: 'DELETE', query: avancer ? { combler: 1 } : undefined })
}

/* Déplacer un ou plusieurs passages : autre heure ou autre séance */
const dialogueDeplacer = ref(false)
const passagesDeplaces = ref<PassageSeance[]>([])
function ouvrirDeplacer(liste: PassageSeance[]) {
  passagesDeplaces.value = liste
  dialogueDeplacer.value = true
}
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

/* Convocations : toute la séance, les passages cochés ou un seul ; tout passe par la même fenêtre */
const dialogueConvocations = ref(false)
const passagesConvoques = ref<number[]>([])
function ouvrirConvocations(ids: number[] = []) {
  passagesConvoques.value = ids
  dialogueConvocations.value = true
}
const aEnvoyer = computed(() => passages.value.filter(p => p.convocation !== 'a_jour').length)
const sansModerateur = computed(() => seance.value?.est_soutenance ? 0 : passages.value.filter(p => !p.intervenants.some(i => i.role === 'moderateur')).length)
const sansPresident = computed(() => seance.value?.est_soutenance ? passages.value.filter(p => !p.intervenants.some(i => i.role === 'president')).length : 0)
async function convoquer(mode: ModeConvocation, ids: number[], intervenants: boolean) {
  const reponse = await appeler(`/api/seances/${seance.value!.id}/convoquer`, { method: 'POST', body: { mode, passages: ids, intervenants } }) as { sans_email?: string[] } | null
  if (reponse && mode === 'passages') selection.value = []
  if (reponse?.sans_email?.length) toast.warning(`Sans e-mail, non prévenus : ${reponse.sans_email.join(', ')}.`)
}

/* Programme envoyé à une adresse saisie, ou à un doctorant depuis son passage */
const dialogueProgramme = ref(false)
const passageProgramme = ref<PassageSeance | null>(null)
function envoyerProgramme(passage: PassageSeance | null = null) {
  passageProgramme.value = passage
  dialogueProgramme.value = true
}

/* Annuler ou supprimer la séance */
const confirmationFin = ref(false)
async function quitterSupprimee() {
  clearNuxtData('seances')
  await navigateTo('/seances')
}

const jour = (date: string) => new Date(`${date}T00:00:00`).toLocaleDateString('fr-FR', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })
/* Colonne des intervenants : les modérateurs (avec le jury des anciennes séances), ou le jury de soutenance (président, rapporteurs...) */
const colonnes = computed<{ cle: string, titre: string, roles: RoleIntervenant[] }[]>(() => seance.value?.est_soutenance
  ? [{ cle: 'jury', titre: 'Jury', roles: ['president', 'rapporteur_interne', 'rapporteur_externe', 'rapporteur', 'examinateur', 'directeur', 'co_directeur', 'co_encadrant'] }]
  : [{ cle: 'moderateur', titre: 'Modérateurs', roles: ['moderateur', 'jury'] }])
const parRoles = (passage: PassageSeance, roles: RoleIntervenant[]) => passage.intervenants.filter(i => roles.includes(i.role))
const ordonnable = (passage: PassageSeance, colonne: { roles: RoleIntervenant[] }) => gerer.value && colonne === colonnes.value[0] && parRoles(passage, colonne.roles).length > 1
const ROLES_COURTS: Partial<Record<RoleIntervenant, string>> = { jury: 'Jury', president: 'Président', rapporteur_interne: 'Rapporteur interne', rapporteur_externe: 'Rapporteur externe', rapporteur: 'Rapporteur', examinateur: 'Examinateur', directeur: 'Directeur', co_directeur: 'Co-directeur', co_encadrant: 'Co-encadrant' }

/* Avis de soutenance en PDF : toute la séance, les passages cochés ou un seul */
const dialogueAvis = ref(false)
const passagesAvis = ref<number[]>([])
function ouvrirAvis(ids: number[] = []) {
  passagesAvis.value = ids
  dialogueAvis.value = true
}
/* Ce qui manque à l'avis se complète sans quitter la page */
function completerAvis(id: number, quoi: 'jury' | 'lieu' | 'titre') {
  const passage = passages.value.find(p => p.id === id)
  if (quoi === 'lieu') dialogueSeance.value = true
  else if (passage && quoi === 'titre') modifierPassage(passage)
  else if (passage) affecterA([passage])
}
const premierSansAvis = computed(() => {
  if (!seance.value?.est_soutenance) return null
  for (const p of passages.value) {
    if (!p.sujet?.trim()) return { id: p.id, quoi: 'titre' as const, manque: 'le titre de la thèse' }
    if (!seance.value.lieu) return { id: p.id, quoi: 'lieu' as const, manque: 'le lieu' }
    if (!p.intervenants.some(i => i.role === 'president')) return { id: p.id, quoi: 'jury' as const, manque: 'le président du jury' }
  }
  return null
})
function completerAvantAnnonce() {
  confirmationAnnonce.value = false
  if (premierSansAvis.value) completerAvis(premierSansAvis.value.id, premierSansAvis.value.quoi)
}

/* Soutenance : annonce à tous les doctorants, avec l'avis joint s'il est complet. Le résultat se saisit dans « Évaluations ». */
const confirmationAnnonce = ref(false)
async function annoncer() {
  confirmationAnnonce.value = false
  await appeler(`/api/seances/${seance.value!.id}/annoncer`, { method: 'POST' })
}
/*
 * Fiches d'évaluation pré-remplies à imprimer, dans l'ordre du programme : doctorants, et candidats d'une présentation de projet.
 * Le PV se saisit ensuite ici pour un doctorant ; l'évaluation d'un candidat, sur sa fiche ou dans Évaluations.
 */
const fichesImprimables = computed(() => passages.value.some(p => p.fiche_imprimable))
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
const aEvaluer = computed(() => passages.value.filter(p => p.fiche_evaluation))
const pvSaisis = computed(() => aEvaluer.value.filter(p => p.proces_verbal).length)
/* Liste des personnes programmées, avec thème et encadrants */
const listeOuverte = ref(false)
const casSpeciaux = computed(() => passages.value.filter(p => p.cas_special).length)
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
              <NuxtLink v-if="seance.precedente" :to="`/seances/${seance.precedente.id}`" class="inline-flex items-center gap-1.5 text-brand-700 hover:underline"><Link2 class="size-4" aria-hidden="true" />{{ seance.ecart_suite }} min après « {{ seance.precedente.titre }} » (fin à {{ seance.precedente.heure_fin }})</NuxtLink>
              <NuxtLink v-if="seance.suivante" :to="`/seances/${seance.suivante.id}`" class="inline-flex items-center gap-1.5 text-brand-700 hover:underline"><Link2 class="size-4" aria-hidden="true" />Puis « {{ seance.suivante.titre }} » à {{ seance.suivante.heure_debut }}</NuxtLink>
              <span class="inline-flex items-center gap-1.5"><Clock class="size-4" aria-hidden="true" />{{ seance.duree_passage }} min par passage{{ seance.duree_questions ? `, dont ${seance.duree_questions} min de questions` : '' }}{{ seance.pause ? `, ${seance.pause} min de pause` : '' }}</span>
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
              <template v-if="gerer">
                <DropdownMenuSeparator />
                <DropdownMenuItem @select="envoyerProgramme()"><Mail /> Envoyer par e-mail</DropdownMenuItem>
                <DropdownMenuSeparator />
                <DropdownMenuItem @select="listeOuverte = true"><Printer /> Liste avec thèmes et directeurs</DropdownMenuItem>
              </template>
            </DropdownMenuContent>
          </DropdownMenu>
          <template v-if="gerer">
            <Button variant="outline" class="bg-white" @click="dialogueCandidats = true"><UserPlus /> {{ seance.pour_candidats ? 'Programmer candidats ou doctorants' : 'Programmer des doctorants' }}</Button>
            <Button variant="outline" class="bg-white" :disabled="passages.length < 2 || occupe" @click="ouvrirPause(null)"><Coffee /> Ajouter une pause</Button>
            <Button v-if="fichesImprimables" variant="outline" class="bg-white" @click="imprimerFiches()"><Printer /> Fiches d'évaluation</Button>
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
                <DropdownMenuItem @select="ecrire('doctorants')"><Users /> {{ seance.pour_candidats ? (casSpeciaux ? 'Aux candidats et doctorants programmés' : 'Aux candidats programmés') : 'Aux doctorants programmés' }}</DropdownMenuItem>
                <DropdownMenuItem @select="ecrire('intervenants')"><Contact /> {{ seance.est_soutenance ? 'Au jury' : 'Aux modérateurs' }}</DropdownMenuItem>
              </DropdownMenuContent>
            </DropdownMenu>
            <Button :disabled="!passages.length || occupe" @click="ouvrirConvocations()">
              <Send /> Envoyer les convocations
              <span v-if="aEnvoyer" class="rounded-full bg-white/20 px-1.5 text-xs font-bold tabular-nums">{{ aEnvoyer }}</span>
            </Button>
            <DropdownMenu>
              <DropdownMenuTrigger as-child><Button variant="outline" size="icon" class="bg-white" aria-label="Plus d'actions"><MoreHorizontal /></Button></DropdownMenuTrigger>
              <DropdownMenuContent align="end">
                <DropdownMenuItem :disabled="!passages.length" @select="recalculer()"><RefreshCw /> Remettre les horaires bout à bout</DropdownMenuItem>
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
            <Button size="sm" @click="affecterA(passagesCoches)"><UserCheck /> {{ seance.est_soutenance ? 'Ajouter au jury' : 'Ajouter des modérateurs' }}</Button>
            <DropdownMenu v-if="intervenantsCoches.length">
              <DropdownMenuTrigger as-child><Button size="sm" variant="outline" :disabled="occupe"><Repeat /> {{ seance.est_soutenance ? 'Modifier le jury' : 'Modifier les modérateurs' }} <ChevronDown /></Button></DropdownMenuTrigger>
              <DropdownMenuContent align="start" class="w-[min(26rem,calc(100vw-2rem))]">
                <DropdownMenuItem v-if="intervenantsCoches.length > 1" @select="ouvrirOrdre(passagesCoches)"><ArrowUpDown /> Changer l'ordre sur ces passages</DropdownMenuItem>
                <template v-for="({ intervenant, nombre }, rang) in intervenantsCoches" :key="intervenant.id">
                  <DropdownMenuSeparator v-if="rang || intervenantsCoches.length > 1" />
                  <p class="truncate px-2 pt-1.5 text-xs font-semibold text-slate-700" :title="intervenant.nom_avec_titre">{{ intervenant.nom_avec_titre }} <span class="font-normal text-slate-400">({{ nombre }} sur {{ selection.length }})</span></p>
                  <DropdownMenuItem @select="remplacerIntervenant(passagesCoches, intervenant)"><Repeat /> Remplacer sur ces passages</DropdownMenuItem>
                  <DropdownMenuItem class="text-destructive" @select="retirerDesCoches(intervenant)"><X /> Retirer de ces passages</DropdownMenuItem>
                </template>
              </DropdownMenuContent>
            </DropdownMenu>
            <Button size="sm" variant="outline" :disabled="occupe" @click="ouvrirDeplacer(passages.filter(p => selection.includes(p.id)))"><CalendarClock /> Déplacer</Button>
            <Button size="sm" variant="outline" :disabled="occupe" @click="ouvrirConvocations([...selection])"><Send /> Convoquer la sélection</Button>
            <Button v-if="passages.some(p => p.fiche_imprimable && selection.includes(p.id))" size="sm" variant="outline" @click="imprimerFiches(selection)"><Printer /> Fiches d'évaluation</Button>
            <Button v-if="seance.est_soutenance" size="sm" variant="outline" @click="ouvrirAvis(selection)"><FileText /> Avis de soutenance</Button>
            <Button size="sm" variant="outline" @click="ecrire('tous', selection)"><Mail /> E-mail à la sélection</Button>
            <Button size="sm" variant="ghost" @click="selection = []"><X /> Désélectionner</Button>
          </template>
          <template v-else>
            <h2 id="titre-programme" class="font-bold text-slate-700">Programme <span class="font-normal text-slate-400">({{ passages.length }} passage{{ passages.length > 1 ? 's' : '' }}{{ casSpeciaux ? `, dont ${casSpeciaux} cas spécia${casSpeciaux > 1 ? 'ux' : 'l'}` : '' }})</span></h2>
            <p v-if="gerer && passages.length && !seance.est_soutenance" class="text-sm text-slate-400">Cochez plusieurs passages pour leur donner ou modifier les mêmes modérateurs ; glissez un nom pour changer l'ordre.</p>
            <p v-if="gerer && sansModerateur" class="ms-auto text-sm text-sun-700">{{ sansModerateur }} sans modérateur</p>
            <p v-if="gerer && sansPresident" class="ms-auto text-sm text-sun-700">{{ sansPresident }} sans président du jury</p>
            <p v-if="gerer && seance.saisie_pv_ouverte && aEvaluer.length" class="text-sm" :class="[pvSaisis < aEvaluer.length ? 'text-sun-700' : 'text-leaf-600', sansModerateur ? '' : 'ms-auto']">PV saisis : {{ pvSaisis }} sur {{ aEvaluer.length }}</p>
          </template>
        </div>

        <EtatVide v-if="!passages.length" :icone="UserPlus" titre="Aucun passage" :texte="gerer ? 'Programmez des doctorants : ils se placent à la suite, à partir de l\'heure de début.' : undefined" class="border-none" />

        <div v-if="passages.length > 5 || enRecherche" class="flex flex-wrap items-center gap-x-4 gap-y-2 px-4 pb-4 sm:px-5">
          <div class="relative w-full sm:max-w-md">
            <Search class="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" aria-hidden="true" />
            <Input v-model="recherche" type="search" placeholder="Nom, sujet, équipe ou modérateur" class="pl-9" aria-label="Rechercher dans le programme" @keydown.esc="recherche = ''" />
          </div>
          <p v-if="enRecherche" class="text-sm text-slate-500" role="status">{{ affiches.length }} passage{{ affiches.length > 1 ? 's' : '' }} sur {{ passages.length }}</p>
        </div>

        <p v-if="passages.length && !affiches.length" class="border-t border-gray-300 px-4 py-10 text-center text-sm text-slate-500">
          Aucun passage ne correspond à « {{ recherche.trim() }} ».
          <button type="button" class="font-medium text-brand-700 hover:underline" @click="recherche = ''">Effacer la recherche</button>
        </p>

        <div v-else-if="passages.length" class="relative overflow-x-auto">
          <table class="w-full border-collapse" :class="occupe ? 'opacity-60' : ''">
            <thead>
              <tr>
                <th v-if="gerer" :class="th" class="w-10"><Checkbox :model-value="toutCoche" aria-label="Tout sélectionner" @update:model-value="basculerTout" /></th>
                <th :class="th" class="w-28">Horaire</th>
                <th :class="th">{{ casSpeciaux ? 'Nom' : seance.pour_candidats ? 'Candidat' : 'Doctorant' }}</th>
                <th :class="th" class="hidden lg:table-cell">Sujet</th>
                <th v-for="colonne in colonnes" :key="colonne.cle" :class="th" class="hidden md:table-cell">{{ colonne.titre }}</th>
                <th v-if="seance.fiches_evaluation" :class="th">PV</th>
                <th v-if="gerer" :class="th" class="w-24"><span class="sr-only">Actions</span></th>
              </tr>
            </thead>
            <tbody>
              <template v-for="(passage, index) in affiches" :key="passage.id">
              <tr v-if="pauseAvant(index)" class="bg-gray-50">
                <td :colspan="nombreColonnes" class="border-b border-gray-100 px-3 py-2">
                  <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm">
                    <Coffee class="size-4 flex-none text-slate-400" aria-hidden="true" />
                    <span class="font-semibold text-slate-700">{{ pauseAvant(index)!.nom }}</span>
                    <span class="tabular-nums text-slate-500">{{ pauseAvant(index)!.debut }} à {{ pauseAvant(index)!.fin }}, {{ pauseAvant(index)!.minutes }} min</span>
                    <span v-if="gerer" class="ms-auto flex gap-1">
                      <Button variant="ghost" size="sm" class="h-7 text-brand-700" :disabled="occupe" @click="ouvrirPause(pauseAvant(index)!.apres)"><Pencil /> Modifier</Button>
                      <Button variant="ghost" size="sm" class="h-7 text-slate-500 hover:text-destructive" :disabled="occupe" @click="retirerPause(pauseAvant(index)!.apres)"><X /> Retirer</Button>
                    </span>
                  </div>
                </td>
              </tr>
              <tr class="group transition-colors hover:bg-gray-50" :class="selection.includes(passage.id) ? 'bg-brand-50/50' : ''">
                <td v-if="gerer" :class="td"><Checkbox :model-value="selection.includes(passage.id)" :aria-label="`Sélectionner ${passage.doctorant.nom_complet}`" @update:model-value="v => basculer(passage.id, v)" /></td>
                <td :class="td" class="whitespace-nowrap">
                  <span class="block text-sm font-bold tabular-nums text-slate-700">{{ passage.heure_debut }}</span>
                  <span class="block text-xs tabular-nums text-slate-400">à {{ passage.heure_fin }}</span>
                  <span v-if="passage.convocation === 'a_jour'" class="mt-1 inline-block rounded bg-leaf-50 px-1.5 text-[11px] font-medium text-leaf-600" :title="passage.convoque_le ? `Envoyée ${depuis(passage.convoque_le)}` : undefined">Convoqué</span>
                  <span v-else-if="passage.convocation === 'modifiee'" class="mt-1 inline-block rounded bg-sun-100 px-1.5 text-[11px] font-medium text-sun-700" title="Horaire, sujet, lieu ou intervenants changés depuis l'envoi">À reconvoquer</span>
                  <span v-else-if="gerer && seance.convocations_envoyees_le" class="mt-1 inline-block rounded bg-gray-100 px-1.5 text-[11px] font-medium text-slate-500">Non convoqué</span>
                </td>
                <td :class="td">
                  <div class="flex items-start gap-3">
                    <img v-if="passage.doctorant.photo_url" :src="passage.doctorant.photo_url" alt="" class="size-9 flex-none rounded-full object-cover object-top">
                    <span v-else class="flex size-9 flex-none items-center justify-center rounded-full text-xs font-semibold text-white" :class="couleurAvatar(passage.doctorant.nom_complet)">{{ initiales(passage.doctorant.nom_complet) }}</span>
                    <div class="min-w-0">
                      <NuxtLink v-if="gerer" :to="cheminDossier({ id: passage.doctorant.id, est_candidat: passage.doctorant.statut === 'candidat' })" class="block text-sm font-semibold text-slate-700 hover:text-brand-700">{{ passage.doctorant.nom_complet }}</NuxtLink>
                      <span v-else class="block text-sm font-semibold text-slate-700">{{ passage.doctorant.nom_complet }}</span>
                      <span v-if="passage.cas_special" class="me-1.5 inline-block rounded bg-sun-100 px-1.5 text-[0.7rem] font-semibold text-sun-700" title="Doctorant déjà inscrit, il présente son avancement">{{ ['Cas spécial', passage.doctorant.niveau].filter(Boolean).join(', ') }}</span>
                      <span class="text-xs text-slate-400">{{ [passage.cas_special ? null : passage.doctorant.niveau, passage.doctorant.equipe].filter(Boolean).join(', ') }}</span>
                      <p v-if="passage.sujet" class="line-clamp-2 max-w-xs text-xs text-slate-500 lg:hidden">{{ passage.sujet }}</p>
                      <p class="mt-1 text-xs md:hidden">
                        <template v-if="parRoles(passage, colonnes[0]!.roles).length"><span class="text-slate-400">{{ colonnes[0]!.titre }} : </span><template v-for="(intervenant, rang) in parRoles(passage, colonnes[0]!.roles)" :key="intervenant.id"><button v-if="gerer" type="button" class="text-slate-600 underline decoration-gray-300 underline-offset-2" :aria-label="`Remplacer ${intervenant.nom_avec_titre}`" @click="remplacerIntervenant(passage, intervenant)">{{ intervenant.nom_avec_titre }}</button><span v-else class="text-slate-600">{{ intervenant.nom_avec_titre }}</span><span v-if="rang < parRoles(passage, colonnes[0]!.roles).length - 1" class="text-slate-600">, </span></template></template>
                        <span v-else :class="gerer ? 'text-sun-700' : 'text-slate-400'">{{ seance.est_soutenance ? 'Jury à désigner' : 'Modérateur à désigner' }}</span>
                        <button v-if="gerer" type="button" class="ms-1.5 font-medium text-brand-700 hover:underline" @click="affecterA([passage])">{{ parRoles(passage, colonnes[0]!.roles).length ? 'Ajouter' : 'Choisir' }}</button>
                      </p>
                    </div>
                  </div>
                </td>
                <td :class="td" class="hidden lg:table-cell"><p class="line-clamp-2 max-w-sm text-sm text-slate-500">{{ passage.sujet }}</p></td>
                <td v-for="colonne in colonnes" :key="colonne.cle" :class="td" class="hidden md:table-cell">
                  <ul v-if="parRoles(passage, colonne.roles).length" class="flex flex-wrap gap-1.5">
                    <li
                      v-for="(intervenant, rangPastille) in parRoles(passage, colonne.roles)"
                      :key="intervenant.id"
                      class="inline-flex max-w-[14rem] items-center gap-1 rounded-full min-[1500px]:max-w-[19rem] border bg-white py-0.5 pe-1 ps-0.5 text-xs text-slate-600 transition-colors"
                      :class="[
                        survol?.passage === passage.id && survol.index === rangPastille && glisse?.index !== rangPastille ? 'border-brand-600 bg-brand-50' : 'border-gray-200',
                        glisse?.passage === passage.id && glisse.index === rangPastille ? 'opacity-50' : '',
                        ordonnable(passage, colonne) ? 'cursor-grab' : '',
                      ]"
                      :draggable="ordonnable(passage, colonne)"
                      :title="ordonnable(passage, colonne) ? 'Glisser pour changer l\'ordre' : undefined"
                      @dragstart="glisse = { passage: passage.id, index: rangPastille }"
                      @dragover="glisse?.passage === passage.id && ($event.preventDefault(), survol = { passage: passage.id, index: rangPastille })"
                      @drop.prevent="deposerModerateur(passage, rangPastille)"
                      @dragend="glisse = null; survol = null"
                    >
                      <span class="flex size-5 flex-none items-center justify-center rounded-full text-[9px] font-semibold text-white" :class="couleurAvatar(intervenant.nom_avec_titre)" aria-hidden="true">{{ initiales(intervenant.nom_avec_titre) }}</span>
                      <button v-if="gerer" type="button" class="truncate text-start hover:text-brand-700 hover:underline" :title="`Remplacer ${intervenant.nom_avec_titre} par une autre personne`" @click="remplacerIntervenant(passage, intervenant)"><span v-if="ROLES_COURTS[intervenant.role]" class="font-semibold text-slate-500">{{ ROLES_COURTS[intervenant.role] }} : </span>{{ abregerGrade(intervenant.nom_avec_titre) }}</button>
                      <span v-else class="truncate" :title="intervenant.nom_avec_titre"><span v-if="ROLES_COURTS[intervenant.role]" class="font-semibold text-slate-500">{{ ROLES_COURTS[intervenant.role] }} : </span>{{ abregerGrade(intervenant.nom_avec_titre) }}</span>
                      <button v-if="gerer" type="button" class="rounded-full p-0.5 text-slate-400 hover:bg-brand-50 hover:text-brand-700" :aria-label="`Remplacer ${intervenant.nom_avec_titre}`" title="Remplacer par une autre personne" @click="remplacerIntervenant(passage, intervenant)"><Repeat class="size-3" /></button>
                      <button v-if="gerer" type="button" class="rounded-full p-0.5 text-slate-400 hover:bg-red-50 hover:text-destructive" :aria-label="`Retirer ${intervenant.nom_avec_titre}`" title="Retirer de ce passage" @click="retirerIntervenant(passage, intervenant)"><X class="size-3" /></button>
                    </li>
                    <li v-if="gerer && colonne === colonnes[0]">
                      <button type="button" class="inline-flex size-6 items-center justify-center rounded-full border border-dashed border-gray-300 text-slate-400 hover:border-brand-400 hover:text-brand-700" :aria-label="seance.est_soutenance ? 'Compléter le jury' : 'Ajouter un modérateur'" :title="seance.est_soutenance ? 'Compléter le jury' : 'Ajouter un modérateur'" @click="affecterA([passage])"><Plus class="size-3.5" /></button>
                    </li>
                  </ul>
                  <button v-else-if="gerer && colonne === colonnes[0]" type="button" class="inline-flex items-center gap-1.5 rounded-md border border-dashed border-sun-400 px-2 py-1 text-xs font-medium text-sun-800 hover:bg-sun-50" @click="affecterA([passage])">
                    <UserPlus class="size-3.5" /> {{ seance.est_soutenance ? 'Choisir le jury' : 'Choisir un modérateur' }}
                  </button>
                  <span v-else class="text-xs text-slate-300">À désigner</span>
                  <a v-if="!gerer && passage.avis_url" :href="passage.avis_url" target="_blank" rel="noopener" class="mt-1.5 inline-flex items-center gap-1 text-xs font-medium text-brand-700 hover:underline"><FileText class="size-3.5" aria-hidden="true" /> Avis de soutenance</a>
                </td>
                <td v-if="seance.fiches_evaluation" :class="td">
                  <span v-if="!passage.fiche_evaluation" class="text-xs text-slate-400">Candidat</span>
                  <button v-else-if="gerer && seance.saisie_pv_ouverte" type="button" class="inline-flex items-center gap-1 rounded px-2 py-0.5 text-start text-xs font-semibold hover:ring-1 hover:ring-brand-300" :class="classeAvis(passage.proces_verbal?.avis_comite)" @click="ouvrirPv(passage)">
                    {{ passage.proces_verbal?.avis_comite_libelle ?? 'Saisir le PV' }}
                    <ClipboardCheck v-if="passage.proces_verbal?.a_fiche_signee" class="size-3.5" aria-label="Fiche signée jointe" />
                  </button>
                  <span v-else-if="passage.proces_verbal" class="inline-block rounded px-2 py-0.5 text-xs font-semibold" :class="classeAvis(passage.proces_verbal.avis_comite)">{{ passage.proces_verbal.avis_comite_libelle }}</span>
                  <span v-else-if="gerer" class="inline-block whitespace-nowrap rounded bg-gray-100 px-2 py-0.5 text-xs text-slate-500" :title="`La saisie du PV s'ouvre le jour de la séance, le ${formaterDate(seance.date)}`">Dès le {{ new Date(`${seance.date}T00:00:00`).toLocaleDateString('fr-FR', { day: 'numeric', month: 'short' }) }}</span>
                  <span v-else class="inline-block rounded bg-gray-100 px-2 py-0.5 text-xs font-semibold text-slate-500">À venir</span>
                </td>
                <td v-if="gerer" :class="td" class="text-end">
                  <div class="flex justify-end">
                    <Button variant="ghost" size="icon-sm" class="text-slate-400" :disabled="enRecherche || index === 0 || occupe" :aria-label="`Avancer ${passage.doctorant.nom_complet}`" @click="deplacer(index, -1)"><ArrowUp /></Button>
                    <Button variant="ghost" size="icon-sm" class="text-slate-400" :disabled="enRecherche || index === passages.length - 1 || occupe" :aria-label="`Reculer ${passage.doctorant.nom_complet}`" @click="deplacer(index, 1)"><ArrowDown /></Button>
                    <DropdownMenu>
                      <DropdownMenuTrigger as-child><Button variant="ghost" size="icon-sm" class="text-slate-400" :aria-label="`Actions pour ${passage.doctorant.nom_complet}`"><MoreHorizontal /></Button></DropdownMenuTrigger>
                      <DropdownMenuContent align="end">
                        <DropdownMenuItem @select="ouvrirDeplacer([passage])"><CalendarClock /> Déplacer (autre jour ou heure)</DropdownMenuItem>
                        <DropdownMenuItem @select="modifierPassage(passage)"><Clock /> Modifier l'horaire ou le sujet</DropdownMenuItem>
                        <DropdownMenuItem v-if="passage.id !== passages.at(-1)?.id" @select="ouvrirPause(passage)"><Coffee /> Ajouter une pause après</DropdownMenuItem>
                        <DropdownMenuItem v-if="seance.est_soutenance" @select="ouvrirAvis([passage.id])"><FileText /> Avis de soutenance</DropdownMenuItem>
                        <DropdownMenuItem v-if="passage.fiche_imprimable" @select="imprimerFiches([passage.id])"><Printer /> Fiche d'évaluation</DropdownMenuItem>
                        <DropdownMenuItem v-if="passage.fiche_evaluation" :disabled="!seance.saisie_pv_ouverte" @select="ouvrirPv(passage)"><ClipboardCheck /> {{ passage.proces_verbal ? 'Modifier le PV' : seance.saisie_pv_ouverte ? 'Saisir le PV' : `Saisir le PV (dès le ${formaterDate(seance.date)})` }}</DropdownMenuItem>
                        <DropdownMenuItem @select="affecterA([passage])"><UserCheck /> {{ seance.est_soutenance ? 'Jury' : 'Modérateurs' }}</DropdownMenuItem>
                        <DropdownMenuItem v-if="parRoles(passage, colonnes[0]!.roles).length > 1" @select="ouvrirOrdre([passage])"><ArrowUpDown /> {{ seance.est_soutenance ? 'Ordre du jury' : 'Ordre des modérateurs' }}</DropdownMenuItem>
                        <DropdownMenuSub v-if="parRoles(passage, colonnes[0]!.roles).length">
                          <DropdownMenuSubTrigger><Repeat class="size-4 text-slate-500" /> {{ seance.est_soutenance ? 'Remplacer un membre du jury' : 'Remplacer un modérateur' }}</DropdownMenuSubTrigger>
                          <DropdownMenuSubContent>
                            <DropdownMenuItem v-for="intervenant in parRoles(passage, colonnes[0]!.roles)" :key="intervenant.id" @select="remplacerIntervenant(passage, intervenant)">{{ intervenant.nom_avec_titre }}</DropdownMenuItem>
                          </DropdownMenuSubContent>
                        </DropdownMenuSub>
                        <DropdownMenuItem @select="ecrire('tous', [passage.id])"><Mail /> Envoyer un e-mail</DropdownMenuItem>
                        <DropdownMenuItem @select="ouvrirConvocations([passage.id])"><Send /> {{ passage.convocation === 'jamais' ? 'Envoyer la convocation' : 'Renvoyer la convocation' }}</DropdownMenuItem>
                        <DropdownMenuItem @select="envoyerProgramme(passage)"><FileText /> Envoyer le programme</DropdownMenuItem>
                        <DropdownMenuSeparator />
                        <DropdownMenuItem class="text-destructive" @select="demanderRetrait(passage)"><Trash2 /> Retirer de la séance</DropdownMenuItem>
                      </DropdownMenuContent>
                    </DropdownMenu>
                  </div>
                </td>
              </tr>
              </template>
            </tbody>
          </table>
        </div>
      </section>

      <template v-if="gerer">
        <DialogueSeance v-model:open="dialogueSeance" :seance="seance" @enregistre="mettreAJour" />
        <DialogueCandidatsSeance v-model:open="dialogueCandidats" :seance="seance" @ajoute="mettreAJour" />
        <DialogueIntervenants v-model:open="dialogueIntervenants" :seance="seance" :passages="passagesCibles" @affecte="s => { mettreAJour(s); selection = [] }" @perime="selection = []; refreshNuxtData(`seance-${route.params.id}`)" />
        <DialogueOrdreModerateurs v-model:open="dialogueOrdre" :seance="seance" :passages="ordrePassages" :roles="colonnes[0]!.roles" @enregistre="mettreAJour" />
        <DialoguePause v-model:open="dialoguePause" :seance="seance" :passage="passagePause" @enregistre="mettreAJour" />
        <DialogueRemplacer v-model:open="dialogueRemplacer" :seance="seance" :passages="remplacement?.passages ?? []" :intervenant="remplacement?.intervenant ?? null" @remplace="mettreAJour" @perime="refreshNuxtData(`seance-${route.params.id}`)" />
        <DialogueProcesVerbal v-model:open="dialoguePv" :passage="passagePv" @enregistre="rechargerSeance" />
      </template>

      <DialogueDeplacer v-if="gerer" v-model:open="dialogueDeplacer" :seance="seance" :choisis="passagesDeplaces" @deplace="mettreAJour" />

      <AlertDialog :open="passageRetire !== null" @update:open="o => { if (!o) passageRetire = null }">
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>Retirer {{ passageRetire?.doctorant.nom_complet }} ?</AlertDialogTitle>
            <AlertDialogDescription>Son passage de {{ passageRetire?.heure_debut }} est supprimé. Pour le garder un autre jour, choisissez plutôt « Déplacer ».</AlertDialogDescription>
          </AlertDialogHeader>
          <label v-if="!dernierPassage" class="flex cursor-pointer gap-3 text-sm text-slate-700">
            <Checkbox v-model="combler" class="mt-0.5" />
            <span>Les doctorants suivants avancent d'une place <span class="block text-slate-500">Sinon, le créneau de {{ passageRetire?.heure_debut }} reste vide.</span></span>
          </label>
          <AlertDialogFooter>
            <AlertDialogCancel>Annuler</AlertDialogCancel>
            <Button variant="destructive" :disabled="occupe" @click="retirerPassage"><Trash2 /> Retirer</Button>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>

      <DialogueAvisSoutenance v-if="gerer && seance.est_soutenance" v-model:open="dialogueAvis" :seance="seance.id" :passages="passagesAvis" sur-place @completer="completerAvis" />

      <!-- Modifier un passage -->
      <Dialog :open="passageModifie !== null" @update:open="o => { if (!o) passageModifie = null }">
        <DialogContent class="sm:max-w-md">
          <DialogHeader>
            <DialogTitle>Passage de {{ passageModifie?.doctorant.nom_complet }}</DialogTitle>
            <DialogDescription>Refusé si le doctorant ou {{ seance.est_soutenance ? 'un membre du jury' : 'un modérateur' }} est déjà pris à cette heure.</DialogDescription>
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

      <AlertDialog v-model:open="confirmationAnnonce">
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>{{ seance.annoncee_le ? 'Annoncer de nouveau la soutenance ?' : 'Annoncer la soutenance ?' }}</AlertDialogTitle>
            <AlertDialogDescription>
              Tous les doctorants inscrits reçoivent l'annonce (date, heure, lieu, titre de la thèse, jury), dans la plateforme et par e-mail. La séance devient visible par eux.
            </AlertDialogDescription>
          </AlertDialogHeader>
          <p v-if="!premierSansAvis" class="flex items-center gap-2 rounded-md bg-gray-50 px-3 py-2.5 text-sm text-slate-700">
            <AppFichier nom="avis.pdf" class="h-8 w-6" /> L'avis de soutenance signé est joint à l'e-mail, en PDF.
          </p>
          <div v-else class="grid gap-2 rounded-md bg-sun-50 px-3 py-2.5 text-sm text-sun-800">
            <p>L'avis de soutenance ne sera pas joint : il manque {{ premierSansAvis.manque }}.</p>
            <div><Button size="sm" variant="outline" class="bg-white" @click="completerAvantAnnonce">Compléter d'abord</Button></div>
          </div>
          <AlertDialogFooter>
            <AlertDialogCancel>Annuler</AlertDialogCancel>
            <Button :disabled="occupe" @click="annoncer"><Megaphone /> {{ premierSansAvis ? 'Annoncer sans l\'avis' : 'Annoncer' }}</Button>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>

      <DialogueConvocations v-if="gerer" v-model:open="dialogueConvocations" :seance="seance" :choisis="passagesConvoques" :occupe="occupe" @envoyer="convoquer" />
      <DialogueListe v-if="gerer" v-model:open="listeOuverte" :qui="seance.pour_candidats && casSpeciaux < passages.length ? 'candidats' : 'doctorants'" :seance="seance.id" :total="passages.length" />
      <DialogueEnvoyerProgramme v-if="gerer" v-model:open="dialogueProgramme" :seance="seance" :passage="passageProgramme" />

      <DialogueFinSeance v-if="gerer" v-model:open="confirmationFin" :seance="seance" @annulee="mettreAJour" @supprimee="quitterSupprimee" />
    </div>
  </div>
</template>
