<script setup lang="ts">
import { CalendarPlus, ChevronLeft, ChevronRight, ClipboardCheck, ClipboardList, ClockAlert, Copy, Download, Eye, FileDown, FileSpreadsheet, FileText, Hourglass, IdCard, Landmark, ListChecks, MoreHorizontal, Pencil, Plus, Printer, ReceiptText, Search, Send, Stamp, Trash2, Upload, Users, X } from '@lucide/vue'
import { useDebounceFn } from '@vueuse/core'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu'
import { Input } from '@/components/ui/input'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import type { Doctorant, Pagine } from '~/types'

definePageMeta({ roles: ['super_admin', 'membre_ead'] })
useHead({ title: 'Doctorants' })

const route = useRoute()
const router = useRouter()
const api = useApi()
const { estSuperAdmin } = useAuth()
const { equipes, anneeCourante } = useReferentiels()

/* Les filtres vivent dans l'adresse : le retour arrière, l'export et le partage d'un lien gardent la liste. */
const filtres = computed(() => ({
  recherche: (route.query.recherche as string) || '',
  equipe: (route.query.equipe as string) || 'toutes',
  niveau: (route.query.niveau as string) || 'tous',
  parcours: (route.query.parcours as string) || 'tous',
  statut: (route.query.statut as string) || 'tous',
  sans_inscription: route.query.sans_inscription === '1',
  paiement: (route.query.paiement as string) || 'tous',
  boursier: (route.query.boursier as string) || 'tous',
  retardataire: route.query.retardataire === '1',
  origine: (route.query.origine as string) || 'toutes',
  page: Number(route.query.page) || 1,
  par_page: (route.query.par_page as string) || '20',
}))

const PARCOURS = ['nouveau', 'ancien', 'en_cours', 'non_evalue', 'a_reinscrire'] as const
type Parcours = typeof PARCOURS[number]

const parametresApi = computed(() => ({
  recherche: filtres.value.recherche || undefined,
  equipe: filtres.value.equipe !== 'toutes' ? filtres.value.equipe : undefined,
  niveau: filtres.value.niveau !== 'tous' ? filtres.value.niveau : undefined,
  parcours: filtres.value.niveau !== 'tous' && PARCOURS.includes(filtres.value.parcours as Parcours) ? filtres.value.parcours : undefined,
  statut: filtres.value.statut !== 'tous' ? filtres.value.statut : undefined,
  sans_inscription: filtres.value.sans_inscription ? 1 : undefined,
  paiement: filtres.value.paiement !== 'tous' ? filtres.value.paiement : undefined,
  boursier: filtres.value.boursier !== 'tous' ? filtres.value.boursier : undefined,
  retardataire: filtres.value.retardataire ? 1 : undefined,
  origine: filtres.value.origine !== 'toutes' ? filtres.value.origine : undefined,
}))

const { data, status, refresh } = useDonnees(
  'doctorants',
  () => api<Pagine<Doctorant>>('/api/doctorants', { query: { ...parametresApi.value, page: filtres.value.page, par_page: filtres.value.par_page } }),
  { watch: [() => route.query] },
)

/* Cartes compteurs : doctorants par niveau (le dernier connu tant que la réinscription manque), avec tous les filtres de la liste sauf le niveau. */
type NiveauCarte = 'D1' | 'D2' | 'D3' | 'derogation'
interface Compteurs { total: number, niveaux: Record<NiveauCarte, number>, parcours?: Record<NiveauCarte, { nouveaux: number, anciens: number, en_cours: number, non_evalues: number, a_reinscrire: number }>, inscrits: number, boursiers: number, retardataires?: number, origines?: { etrangers: number, inconnue: number } }
const { data: compteurs, refresh: actualiserCompteurs } = useDonnees(
  'doctorants-compteurs',
  () => api<Compteurs>('/api/doctorants/compteurs', { query: parametresApi.value }),
  { watch: [() => JSON.stringify(parametresApi.value)] },
)
const actualiser = () => Promise.all([refresh(), actualiserCompteurs()])

/* Cartes compteurs : doctorants par niveau de l'année (les nombres suivent les autres filtres) ; un clic filtre la liste, un second retire le filtre */
const CARTES = [
  { cle: 'D1', libelle: 'D1', aide: 'première année' },
  { cle: 'D2', libelle: 'D2', aide: 'deuxième année' },
  { cle: 'D3', libelle: 'D3', aide: 'troisième année' },
  { cle: 'derogation', libelle: 'Dérogation', aide: 'au-delà de la 3e année' },
] as const
const niveauActif = computed(() => ['D1', 'D2', 'D3', 'derogation'].includes(filtres.value.niveau) ? filtres.value.niveau : 'tous')
const choisirNiveau = (cle: string) => filtrer({ niveau: cle === 'tous' || niveauActif.value === cle ? undefined : cle, parcours: undefined })
/* Nouveaux : inscrits cette année ; anciens : encore au niveau de l'an dernier (pas réinscrits, ou résultat d'évaluation pas encore envoyé : ils passent au niveau supérieur dès l'envoi) */
const parcoursActif = computed(() => niveauActif.value !== 'tous' && PARCOURS.includes(filtres.value.parcours as Parcours) ? filtres.value.parcours : null)
const choisirParcours = (cle: string, parcours: Parcours) => filtrer({ niveau: cle, parcours: niveauActif.value === cle && parcoursActif.value === parcours ? undefined : parcours })
/* Détail des anciens : seulement les groupes qui ont quelqu'un */
function partiesDe(cle: NiveauCarte): { cle: Parcours, libelle: string, nombre: number, aide: string, detail?: boolean }[] {
  const n = compteurs.value?.parcours?.[cle]
  if (!n) return []
  const details = [
    { cle: 'en_cours' as const, libelle: 'Résultats en cours', nombre: n.en_cours, aide: 'Évalués, résultat pas encore envoyé', detail: true },
    { cle: 'non_evalue' as const, libelle: 'Pas encore évalués', nombre: n.non_evalues, aide: 'Aucune évaluation saisie cette année', detail: true },
    { cle: 'a_reinscrire' as const, libelle: 'À réinscrire', nombre: n.a_reinscrire, aide: 'Résultat envoyé, pas d\'inscription cette année (ajourné, non admis)', detail: true },
  ]
  return [
    { cle: 'nouveau', libelle: 'Nouveau', nombre: n.nouveaux, aide: 'Inscrits cette année à ce niveau' },
    { cle: 'ancien', libelle: 'Ancien', nombre: n.anciens, aide: 'Encore à leur niveau de l\'an dernier' },
    ...details.filter(d => d.nombre > 0),
  ]
}
const inscritsCetteAnnee = computed(() => compteurs.value?.inscrits ?? 0)

function filtrer(valeurs: Record<string, string | number | undefined>) {
  const query: Record<string, unknown> = { ...route.query, page: undefined, ...valeurs }
  const nettoyee = Object.fromEntries(Object.entries(query).filter(([, valeur]) => ![undefined, '', 'tous', 'toutes'].includes(valeur as string)))
  router.replace({ query: nettoyee as Record<string, string> })
}

const recherche = ref(filtres.value.recherche)
watch(recherche, useDebounceFn((terme: string) => filtrer({ recherche: terme.trim() || undefined }), 350))
const filtresActifs = computed(() => Object.keys(route.query).some(cle => !['page', 'par_page'].includes(cle)))
const effacer = () => {
  recherche.value = ''
  router.replace({ query: {} })
}

/* Sélection (export de la sélection) */
const selection = ref<string[]>([])
watch(() => route.query, () => { selection.value = [] })
const lignes = computed(() => data.value?.data ?? [])
const toutCoche = computed(() => lignes.value.length > 0 && lignes.value.every(d => selection.value.includes(d.id)))
const etatEntete = computed<boolean | 'indeterminate'>(() => toutCoche.value ? true : selection.value.length ? 'indeterminate' : false)
const basculerTout = (coche: boolean | 'indeterminate') => { selection.value = coche === true ? lignes.value.map(d => d.id) : [] }
/* Toute la liste filtrée (au-delà de la page affichée) : proposé quand toute la page est cochée */
const totalListe = computed(() => data.value?.meta.total ?? 0)
const toutesPages = ref(false)
const peutToutPrendre = computed(() => toutCoche.value && totalListe.value > lignes.value.length)
watch(selection, () => { if (!toutCoche.value) toutesPages.value = false })
const MAX_FICHES = 300
const lienFiches = computed(() => {
  const query = new URLSearchParams()
  if (toutesPages.value) {
    query.append('tous', '1')
    Object.entries(parametresApi.value).forEach(([cle, valeur]) => { if (valeur !== undefined) query.append(cle, String(valeur)) })
  }
  else {
    selection.value.forEach(id => query.append('ids[]', id))
  }
  return `/telechargements/fiches-evaluation.pdf?${query.toString()}`
})
function trop(evenement: Event) {
  if (toutesPages.value && totalListe.value > MAX_FICHES) {
    evenement.preventDefault()
    toast.error(`Plus de ${MAX_FICHES} doctorants : filtrez la liste (niveau, équipe, statut) avant d'imprimer.`)
  }
}
const basculer = (id: string, coche: boolean | 'indeterminate') => {
  selection.value = coche === true ? [...selection.value, id] : selection.value.filter(s => s !== id)
}

/* Export : lien direct (même domaine, la session suit), avec les filtres de la liste */
function exporter(seulementSelection = false, format: 'xlsx' | 'csv' = 'xlsx') {
  const query = new URLSearchParams()
  for (const [cle, valeur] of Object.entries(parametresApi.value)) {
    if (valeur !== undefined) query.append(cle, String(valeur))
  }
  if (seulementSelection) selection.value.forEach(id => query.append('ids[]', id))
  window.location.href = `/telechargements/doctorants.${format}?${query.toString()}`
  toast.success('Export en cours de téléchargement.')
}

/* Liste à exporter (PDF ou Excel, colonnes à cocher, en-tête et QR code) : les lignes cochées s'y ajoutent */
const listeOuverte = ref(false)
const cochees = computed(() => lignes.value.filter(d => selection.value.includes(d.id)).map(d => ({ id: d.id, nom: d.nom_complet, detail: d.equipe?.sigle })))
const importOuvert = ref(false)
const ministereOuvert = ref(false)
const delivrance = ref(false)
const fraisSelection = ref(false)
/* Ajouter une évaluation (PV) depuis la liste */
const evaluation = ref(false)
const doctorantEvalue = ref<{ id: string, nom_complet: string } | null>(null)
function evaluer(doctorant: Doctorant) {
  doctorantEvalue.value = { id: doctorant.id, nom_complet: doctorant.nom_complet }
  evaluation.value = true
}

/* Bascule en dérogation : seulement une inscription D3 de l'année en cours, pas encore en dérogation (une ligne ou la sélection) */
type PourDerogation = { id: string, nom_complet: string, inscription: NonNullable<Doctorant['inscription_courante']> }
const derogation = ref(false)
const pourDerogation = ref<PourDerogation[]>([])
const derogationIgnores = ref(0)
function peutPasserEnDerogation(doctorant: Doctorant): boolean {
  const i = doctorant.inscription_courante
  return !!i && i.niveau === 'D3' && !i.est_derogation && i.statut !== 'annulee'
}
const selectionDerogeable = computed(() => lignes.value.filter(d => selection.value.includes(d.id) && peutPasserEnDerogation(d)))
function passerEnDerogation(doctorants: Doctorant[]) {
  const retenus = doctorants.filter(peutPasserEnDerogation)
  pourDerogation.value = retenus.map(d => ({ id: d.id, nom_complet: d.nom_complet, inscription: d.inscription_courante! }))
  derogationIgnores.value = doctorants.length - retenus.length
  derogation.value = true
}

/* Retardataires : signalement de la scolarité, sur une ligne ou la sélection */
const choisis = computed(() => lignes.value.filter(d => selection.value.includes(d.id)))
const tousRetardataires = computed(() => choisis.value.length > 0 && choisis.value.every(d => d.est_retardataire))
const signalement = ref(false)
async function signalerRetardataires(doctorants: Doctorant[], retardataire: boolean) {
  signalement.value = true
  try {
    const reponse = await api<{ message: string }>('/api/doctorants/retardataires', { method: 'POST', body: { ids: doctorants.map(d => d.id), retardataire } })
    toast.success(reponse.message)
    selection.value = []
    await actualiser()
  }
  catch (e) {
    toast.error(messageErreur(e))
  }
  finally {
    signalement.value = false
  }
}

/* Suppression définitive, sur une ligne ou la sélection ; la page précédente s'affiche si celle-ci se vide */
const suppression = ref(false)
const aSupprimer = ref<{ id: string, nom_complet: string }[]>([])
function supprimer(doctorants: Doctorant[]) {
  aSupprimer.value = doctorants.map(d => ({ id: d.id, nom_complet: d.nom_complet }))
  suppression.value = true
}
async function apresSuppression(nombre: number) {
  const pageVide = nombre >= lignes.value.length && filtres.value.page > 1
  selection.value = []
  if (pageVide) filtrer({ page: filtres.value.page - 1 > 1 ? filtres.value.page - 1 : undefined })
  await actualiser()
}

async function renvoyerLien(doctorant: Doctorant) {
  if (!doctorant.compte) return
  try {
    const reponse = await api<{ message: string }>(`/api/comptes/${doctorant.compte.id}/lien-acces`, { method: 'POST' })
    toast.success(reponse.message)
  }
  catch (e) {
    toast.error(messageErreur(e))
  }
}

async function copierEmail(email?: string) {
  if (!email) return
  await navigator.clipboard.writeText(email)
  toast.success('Adresse e-mail copiée.')
}

const description = computed(() => {
  if (!data.value) return 'Chargement de la liste...'
  const total = data.value.meta.total
  const inscrits = compteurs.value ? `, ${inscritsCetteAnnee.value} inscrit${inscritsCetteAnnee.value > 1 ? 's' : ''}` : ''
  return `${total} dossier${total > 1 ? 's' : ''}${filtresActifs.value ? ' correspondant aux filtres' : ''}${anneeCourante.value ? `${inscrits} en ${anneeCourante.value.libelle}` : ''}.`
})

/* Ce qui demande l'attention de l'administration : paiement en retard (rouge), décision de dérogation à enregistrer (jaune) */
function etatLigne(d: Doctorant) {
  if (!estSuperAdmin.value) return ''
  if (d.paiement?.statut === 'en_retard') return 'bord-gauche etat-alerte'
  return d.inscription_courante?.derogation_en_attente ? 'bord-gauche etat-attention' : ''
}

/* Colonnes quand la carte est large (contact à partir de 6xl) ; en dessous, chaque doctorant devient une fiche */
const COLONNES = '@4xl/liste:grid-cols-[auto_minmax(0,1.8fr)_minmax(0,0.5fr)_minmax(0,0.75fr)_minmax(0,0.8fr)_minmax(0,0.6fr)_auto] @6xl/liste:grid-cols-[auto_minmax(0,1.5fr)_minmax(0,1.35fr)_minmax(0,0.45fr)_minmax(0,0.7fr)_minmax(0,0.75fr)_minmax(0,0.55fr)_auto]'
const PASTILLE_STATUT: Record<string, string> = { actif: 'bg-leaf-400', suspendu: 'bg-sun-500', abandon: 'bg-destructive', diplome: 'bg-brand-600' }
</script>

<template>
  <div>
    <EnTetePage icone="doctorants" titre="Doctorants" :description="description">
      <template #actions>
        <DropdownMenu>
          <DropdownMenuTrigger as-child>
            <Button variant="outline" class="bg-white"><Download /> Exporter</Button>
          </DropdownMenuTrigger>
          <DropdownMenuContent align="end" class="w-64">
            <template v-if="estSuperAdmin">
              <DropdownMenuItem @select="listeOuverte = true"><ListChecks /> Liste avec colonnes au choix (PDF, Excel)</DropdownMenuItem>
              <DropdownMenuSeparator />
            </template>
            <DropdownMenuLabel class="text-xs font-normal text-slate-400">Excel (.xlsx)</DropdownMenuLabel>
            <DropdownMenuItem @select="exporter()"><FileSpreadsheet /> {{ filtresActifs ? `La liste filtrée (${data?.meta.total ?? 0})` : 'Toute la liste' }}</DropdownMenuItem>
            <DropdownMenuItem :disabled="!selection.length" @select="exporter(true)"><FileSpreadsheet /> La sélection ({{ selection.length }})</DropdownMenuItem>
            <DropdownMenuSeparator />
            <DropdownMenuItem @select="exporter(false, 'csv')"><FileDown /> {{ filtresActifs ? 'La liste filtrée' : 'Toute la liste' }} en CSV</DropdownMenuItem>
            <template v-if="estSuperAdmin">
              <DropdownMenuSeparator />
              <DropdownMenuItem @select="ministereOuvert = true"><Landmark /> Liste du Ministère (canevas)</DropdownMenuItem>
            </template>
            <DropdownMenuSeparator />
            <DropdownMenuLabel class="text-xs font-normal text-slate-400">Pour importer</DropdownMenuLabel>
            <DropdownMenuItem as-child>
              <a href="/telechargements/modele-import-doctorants.csv"><FileText /> Modèle de fichier à remplir</a>
            </DropdownMenuItem>
          </DropdownMenuContent>
        </DropdownMenu>
        <Button v-if="estSuperAdmin" variant="outline" class="bg-white" @click="importOuvert = true"><Upload /> Importer</Button>
        <Button v-if="estSuperAdmin" as-child>
          <NuxtLink to="/doctorants/nouveau"><Plus /> Nouveau doctorant</NuxtLink>
        </Button>
      </template>
    </EnTetePage>
    <DialogueListe v-if="estSuperAdmin" v-model:open="listeOuverte" qui="doctorants" :filtres="parametresApi" :total="data?.meta.total" :filtree="filtresActifs" :cochees="toutesPages ? [] : cochees" />

    <!-- Compteurs : un clic filtre la liste, un second clic retire le filtre -->
    <div class="mb-4 grid grid-cols-4 gap-2 sm:grid-cols-5 sm:gap-3" role="group" aria-label="Niveau">
      <template v-if="compteurs">
        <button
          type="button"
          class="carte-app col-span-4 flex items-center justify-between gap-3 px-4 py-3 text-start transition-colors hover:border-brand-400 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 sm:col-span-1 sm:block sm:p-4"
          :class="niveauActif === 'tous' ? 'border-brand-600! ring-1 ring-brand-600' : ''"
          :aria-pressed="niveauActif === 'tous'"
          @click="choisirNiveau('tous')"
        >
          <span class="flex items-center gap-1.5 text-sm text-slate-500"><Users class="size-4" aria-hidden="true" /> Tous les dossiers</span>
          <span class="block text-2xl font-bold tabular-nums text-slate-800 sm:mt-1">{{ compteurs.total }}</span>
          <span class="hidden text-xs text-slate-500 sm:block">{{ inscritsCetteAnnee }} inscrit{{ inscritsCetteAnnee > 1 ? 's' : '' }} cette année</span>
        </button>
        <div
          v-for="carte in CARTES"
          :key="carte.cle"
          class="carte-app flex flex-col p-3 transition-colors hover:border-brand-400 sm:p-4"
          :class="niveauActif === carte.cle ? 'border-brand-600! ring-1 ring-brand-600' : ''"
        >
          <button
            type="button"
            class="text-start focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
            :aria-pressed="niveauActif === carte.cle && !parcoursActif"
            :title="carte.aide"
            @click="choisirNiveau(carte.cle)"
          >
            <span class="inline-block rounded px-1.5 py-0.5 text-xs font-bold" :class="carte.cle === 'derogation' ? 'bg-sun-100 text-sun-800' : 'bg-brand-50 text-brand-800'"><template v-if="carte.cle === 'derogation'"><span class="sm:hidden" aria-hidden="true">Dérog.</span><span class="max-sm:sr-only">Dérogation</span></template><template v-else>{{ carte.libelle }}</template></span>
            <span class="mt-1 block text-xl sm:text-2xl font-bold tabular-nums text-slate-800">{{ compteurs.niveaux[carte.cle] }}</span>
          </button>
          <!-- Nouveaux (inscrits cette année), anciens (encore au niveau de l'an dernier) et leur détail : un clic filtre -->
          <div v-if="compteurs.parcours" class="mt-1 hidden flex-col items-start gap-y-0.5 text-xs sm:flex">
            <button
              v-for="partie in partiesDe(carte.cle)"
              :key="partie.cle"
              type="button"
              class="rounded text-start hover:text-brand-700 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
              :class="[niveauActif === carte.cle && parcoursActif === partie.cle ? 'font-semibold text-brand-800' : 'text-slate-500', partie.detail ? 'ms-3' : '']"
              :aria-pressed="niveauActif === carte.cle && parcoursActif === partie.cle"
              :title="partie.aide"
              @click="choisirParcours(carte.cle, partie.cle)"
            >
              {{ partie.libelle }} : <span class="font-semibold tabular-nums text-slate-700">{{ partie.nombre }}</span>
            </button>
          </div>
          <span v-else class="hidden text-xs text-slate-500 sm:block">{{ carte.aide }}</span>
        </div>
      </template>
      <template v-else>
        <div v-for="n in 5" :key="n" class="carte-app h-[4.5rem] animate-pulse bg-gray-100! first:col-span-4 sm:h-[6.4rem] sm:first:col-span-1" aria-hidden="true" />
      </template>
    </div>

    <section class="carte-app @container/liste overflow-hidden">

      <!-- Actions sur la sélection, à la place des filtres -->
      <div v-if="selection.length" class="flex flex-wrap items-center gap-2 border-b border-gray-200 bg-brand-50/40 px-4 py-3 sm:px-5">
        <span class="me-1 w-full text-sm font-semibold text-slate-700 sm:w-auto" aria-live="polite">
          <template v-if="toutesPages">Les {{ totalListe }} doctorants de la liste</template>
          <template v-else>{{ selection.length }} sélectionné{{ selection.length > 1 ? 's' : '' }}</template>
        </span>
        <Button v-if="estSuperAdmin && peutToutPrendre && !toutesPages" size="sm" variant="link" class="px-0" @click="toutesPages = true">Sélectionner les {{ totalListe }} doctorants</Button>
        <template v-if="toutesPages">
          <Button v-if="estSuperAdmin" size="sm" variant="outline" class="bg-white" as-child>
            <a :href="lienFiches" target="_blank" rel="noopener" @click="trop"><ClipboardList /> Fiches d'évaluation ({{ totalListe }})</a>
          </Button>
          <Button v-if="estSuperAdmin" size="sm" variant="outline" class="bg-white" @click="listeOuverte = true"><ListChecks /> Exporter une liste</Button>
          <Button size="sm" variant="outline" class="bg-white" @click="exporter()"><FileSpreadsheet /> Exporter en Excel</Button>
        </template>
        <template v-else>
        <Button v-if="estSuperAdmin" size="sm" @click="delivrance = true"><Stamp /> Délivrer un acte</Button>
        <Button v-if="estSuperAdmin" size="sm" variant="outline" class="bg-white" @click="fraisSelection = true"><ReceiptText /> Ajouter un frais</Button>
        <Button v-if="estSuperAdmin && selectionDerogeable.length" size="sm" variant="outline" class="bg-white" @click="passerEnDerogation(lignes.filter(d => selection.includes(d.id)))"><Hourglass /> Passer en dérogation ({{ selectionDerogeable.length }})</Button>
        <Button v-if="estSuperAdmin" size="sm" variant="outline" class="bg-white" @click="listeOuverte = true"><ListChecks /> Exporter une liste</Button>
        <Button size="sm" variant="outline" class="bg-white" @click="exporter(true)"><FileSpreadsheet /> Exporter en Excel</Button>
        <Button v-if="estSuperAdmin" size="sm" variant="outline" class="bg-white" as-child>
          <a :href="`/telechargements/cartes-doctorat.pdf?${selection.map(id => `ids[]=${encodeURIComponent(id)}`).join('&')}`" target="_blank" rel="noopener"><IdCard /> Cartes de doctorat</a>
        </Button>
        <Button v-if="estSuperAdmin" size="sm" variant="outline" class="bg-white" as-child>
          <a :href="lienFiches" target="_blank" rel="noopener"><ClipboardList /> Fiches d'évaluation</a>
        </Button>
        <Button v-if="estSuperAdmin" size="sm" variant="outline" class="bg-white" :disabled="signalement" @click="signalerRetardataires(choisis, !tousRetardataires)"><ClockAlert /> {{ tousRetardataires ? 'Retirer des retardataires' : 'Marquer retardataires' }}</Button>
        <Button v-if="estSuperAdmin" size="sm" variant="outline" class="bg-white text-destructive hover:text-destructive" @click="supprimer(choisis)"><Trash2 /> Supprimer ({{ choisis.length }})</Button>
        </template>
        <Button size="sm" variant="ghost" class="text-slate-500" @click="selection = []"><X /> Désélectionner</Button>
      </div>

      <!-- Recherche et filtres -->
      <div v-else class="flex flex-col gap-2 border-b border-gray-200 px-4 py-3 sm:px-5 @7xl/liste:flex-row @7xl/liste:items-center">
        <div class="relative flex-1 @3xl/liste:max-w-md">
          <Search class="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" aria-hidden="true" />
          <Input v-model="recherche" type="search" placeholder="Nom, matricule ou e-mail" class="pl-9" aria-label="Rechercher un doctorant" />
        </div>
        <div class="grid grid-cols-2 gap-2 sm:flex sm:flex-wrap @7xl/liste:ms-auto">
          <Select :model-value="filtres.equipe" @update:model-value="valeur => filtrer({ equipe: String(valeur) })">
            <SelectTrigger class="w-full sm:w-40" aria-label="Équipe d'accueil"><SelectValue /></SelectTrigger>
            <SelectContent>
              <SelectItem value="toutes">Toutes équipes</SelectItem>
              <SelectItem v-for="equipe in equipes" :key="equipe.id" :value="String(equipe.id)">{{ equipe.sigle }}</SelectItem>
            </SelectContent>
          </Select>
          <Select :model-value="filtres.boursier" @update:model-value="valeur => filtrer({ boursier: String(valeur) })">
            <SelectTrigger class="w-full sm:w-44" aria-label="Bourse"><SelectValue /></SelectTrigger>
            <SelectContent>
              <SelectItem value="tous">Boursiers ou non</SelectItem>
              <SelectItem value="1">Boursiers{{ compteurs ? ` (${compteurs.boursiers})` : '' }}</SelectItem>
              <SelectItem value="0">Non boursiers</SelectItem>
            </SelectContent>
          </Select>
          <Select :model-value="filtres.statut" @update:model-value="valeur => filtrer({ statut: String(valeur) })">
            <SelectTrigger class="w-full sm:w-36" aria-label="Statut"><SelectValue /></SelectTrigger>
            <SelectContent>
              <SelectItem value="tous">Tous statuts</SelectItem>
              <SelectItem value="actif">Actifs</SelectItem>
              <SelectItem value="suspendu">Suspendus</SelectItem>
              <SelectItem value="abandon">Abandons</SelectItem>
              <SelectItem value="diplome">Diplômés</SelectItem>
            </SelectContent>
          </Select>
          <Select v-if="estSuperAdmin" :model-value="filtres.paiement" @update:model-value="valeur => filtrer({ paiement: String(valeur) })">
            <SelectTrigger class="w-full sm:w-40" aria-label="Paiement"><SelectValue /></SelectTrigger>
            <SelectContent>
              <SelectItem value="tous">Tous paiements</SelectItem>
              <SelectItem value="a_jour">À jour</SelectItem>
              <SelectItem value="partiel">Partiel</SelectItem>
              <SelectItem value="a_payer">À payer</SelectItem>
              <SelectItem value="en_retard">En retard</SelectItem>
              <SelectItem value="rien">Aucun frais</SelectItem>
            </SelectContent>
          </Select>
          <Select v-if="estSuperAdmin" :model-value="filtres.origine" @update:model-value="valeur => filtrer({ origine: String(valeur) })">
            <SelectTrigger class="w-full sm:w-44" aria-label="Pays"><SelectValue /></SelectTrigger>
            <SelectContent>
              <SelectItem value="toutes">Tous pays</SelectItem>
              <SelectItem value="nationaux">Malagasy</SelectItem>
              <SelectItem value="etrangers">Étrangers{{ compteurs?.origines ? ` (${compteurs.origines.etrangers})` : '' }}</SelectItem>
              <SelectItem value="inconnue">Pays à préciser{{ compteurs?.origines ? ` (${compteurs.origines.inconnue})` : '' }}</SelectItem>
            </SelectContent>
          </Select>
          <Button
            v-if="estSuperAdmin"
            variant="outline"
            class="font-normal"
            :class="filtres.retardataire ? 'border-brand-600 bg-brand-50 font-semibold text-brand-800 hover:bg-brand-50' : 'bg-white'"
            :aria-pressed="filtres.retardataire"
            @click="filtrer({ retardataire: filtres.retardataire ? undefined : 1 })"
          >
            <ClockAlert /> Retardataires{{ compteurs?.retardataires !== undefined ? ` (${compteurs.retardataires})` : '' }}
          </Button>
          <Button v-if="filtresActifs" variant="ghost" class="text-slate-500" @click="effacer"><X /> Effacer</Button>
        </div>
      </div>
      <p v-if="filtres.sans_inscription" class="bord-gauche etat-attention border-b border-gray-200 px-4 py-2 text-sm font-medium text-sun-800 sm:px-5">Actifs sans inscription cette année</p>

      <!-- Tableau : une ligne par doctorant, en fiche quand la place manque -->
      <div :class="status === 'pending' && data ? 'opacity-60' : ''">
        <template v-if="lignes.length">
          <div class="bandeau-app grid grid-cols-[auto_minmax(0,1fr)] items-center gap-x-3 px-4 sm:px-5 @4xl/liste:gap-x-4" :class="COLONNES">
            <Checkbox :model-value="etatEntete" aria-label="Tout sélectionner sur cette page" @update:model-value="basculerTout" />
            <span>Doctorant</span>
            <span class="hidden @6xl/liste:block">Contact</span>
            <span class="hidden @4xl/liste:block">Équipe</span>
            <span class="hidden @4xl/liste:block">Niveau</span>
            <span class="hidden @4xl/liste:block">Paiement</span>
            <span class="hidden @4xl/liste:block">Statut</span>
            <span class="hidden w-[4.5rem] @4xl/liste:block" />
          </div>
          <ul>
            <li
              v-for="doctorant in lignes"
              :key="doctorant.id"
              class="group grid grid-cols-[auto_minmax(0,1fr)_auto] gap-x-3 gap-y-1.5 border-gray-200 px-4 py-3 transition-colors not-last:border-b hover:bg-gray-50/70 sm:px-5 @4xl/liste:items-center @4xl/liste:gap-x-4"
              :class="[COLONNES, etatLigne(doctorant), selection.includes(doctorant.id) ? 'bg-brand-50/50' : '']"
            >
              <Checkbox class="mt-2.5 @4xl/liste:mt-0" :model-value="selection.includes(doctorant.id)" :aria-label="`Sélectionner ${doctorant.nom_complet}`" @update:model-value="coche => basculer(doctorant.id, coche)" />
              <NuxtLink :to="`/doctorants/${doctorant.id}`" class="flex min-w-0 items-center gap-3">
                <img v-if="doctorant.photo_url" :src="doctorant.photo_url" alt="" loading="lazy" class="size-9 flex-none rounded-full object-cover object-top">
                <span v-else class="flex size-9 flex-none items-center justify-center rounded-full text-xs font-semibold text-white" :class="couleurAvatar(doctorant.nom_complet)">{{ initiales(doctorant.nom_complet) }}</span>
                <span class="min-w-0">
                  <span class="block font-semibold leading-snug text-slate-800 group-hover:text-brand-700">{{ doctorant.nom_complet }}</span>
                  <span class="flex min-w-0 items-center gap-1.5 text-xs text-slate-500">
                    <span class="flex-none tabular-nums">{{ doctorant.matricule }}</span>
                    <span v-if="doctorant.est_boursier" class="flex-none rounded bg-brand-50 px-1 text-[11px] font-semibold text-brand-700">Boursier</span>
                    <span v-if="doctorant.est_etranger && doctorant.pays" class="flex-none rounded bg-gray-100 px-1 text-[11px] font-semibold text-slate-600">{{ doctorant.pays }}</span>
                    <span v-if="doctorant.est_retardataire" class="flex-none rounded bg-sun-100 px-1 text-[11px] font-semibold text-sun-800">Retardataire</span>
                    <span v-if="doctorant.email" class="truncate @6xl/liste:hidden">· {{ doctorant.email }}</span>
                  </span>
                </span>
              </NuxtLink>
              <div class="hidden min-w-0 text-sm @6xl/liste:block">
                <p v-if="doctorant.email" class="truncate text-slate-600" :title="doctorant.email">{{ doctorant.email }}</p>
                <p v-if="doctorant.telephone" class="tabular-nums text-slate-500">{{ doctorant.telephone }}</p>
              </div>
              <!-- Fiche : équipe, niveau, paiement et statut sur une ligne -->
              <p class="col-span-2 col-start-2 flex flex-wrap items-center gap-x-3 gap-y-1 ps-12 text-sm @4xl/liste:hidden">
                <span v-if="doctorant.equipe" class="font-medium text-slate-600">{{ doctorant.equipe.sigle }}</span>
                <BadgeNiveau :inscription="doctorant.inscription_courante" :derniere="doctorant.derniere_inscription" :resultat-en-cours="doctorant.resultat_en_cours" :evalue="doctorant.evalue_cette_annee" />
                <BadgePaiement :statut="doctorant.paiement?.statut" :libelle="doctorant.paiement?.statut_libelle" />
                <span v-if="doctorant.statut !== 'actif'" class="inline-flex items-center gap-1.5 text-slate-600"><span class="size-1.5 rounded-full" :class="PASTILLE_STATUT[doctorant.statut]" />{{ doctorant.statut_libelle }}</span>
              </p>
              <p class="hidden text-sm font-medium text-slate-600 @4xl/liste:block" :title="doctorant.equipe?.nom">{{ doctorant.equipe?.sigle }}</p>
              <div class="hidden @4xl/liste:block"><BadgeNiveau :inscription="doctorant.inscription_courante" :derniere="doctorant.derniere_inscription" :resultat-en-cours="doctorant.resultat_en_cours" :evalue="doctorant.evalue_cette_annee" /></div>
              <div class="hidden @4xl/liste:block"><BadgePaiement :statut="doctorant.paiement?.statut" :libelle="doctorant.paiement?.statut_libelle" /></div>
              <div class="hidden @4xl/liste:block"><StatutDoctorant :statut="doctorant.statut" :libelle="doctorant.statut_libelle" /></div>
              <div class="col-start-3 row-start-1 flex w-[4.5rem] items-start justify-end gap-0.5 @4xl/liste:col-start-auto @4xl/liste:row-start-auto @4xl/liste:items-center">
                <template v-if="estSuperAdmin && doctorant.statut !== 'candidat'">
                  <Button v-if="doctorant.dernier_pv_id" variant="ghost" size="icon-sm" class="text-slate-500 hover:text-brand-700" as-child>
                    <a :href="`/telechargements/proces-verbaux/${doctorant.dernier_pv_id}.pdf`" target="_blank" rel="noopener" :aria-label="`Imprimer le PV de ${doctorant.nom_complet}`" title="Imprimer le PV d'évaluation"><Printer /></a>
                  </Button>
                  <Button v-else variant="ghost" size="icon-sm" class="text-slate-500 hover:text-brand-700" :aria-label="`Ajouter une évaluation pour ${doctorant.nom_complet}`" title="Ajouter une évaluation" @click="evaluer(doctorant)"><ClipboardCheck /></Button>
                </template>
                <DropdownMenu>
                  <DropdownMenuTrigger as-child>
                    <Button variant="ghost" size="icon-sm" class="text-slate-500" :aria-label="`Actions pour ${doctorant.nom_complet}`"><MoreHorizontal /></Button>
                  </DropdownMenuTrigger>
                  <DropdownMenuContent align="end" class="w-56">
                    <DropdownMenuItem as-child><NuxtLink :to="`/doctorants/${doctorant.id}`"><Eye /> Voir le dossier</NuxtLink></DropdownMenuItem>
                    <template v-if="doctorant.peut.modifier">
                      <DropdownMenuItem as-child><NuxtLink :to="`/doctorants/${doctorant.id}/modifier`"><Pencil /> Modifier</NuxtLink></DropdownMenuItem>
                      <DropdownMenuItem as-child><NuxtLink :to="`/doctorants/${doctorant.id}?inscrire=1`"><CalendarPlus /> Inscrire ou réinscrire</NuxtLink></DropdownMenuItem>
                      <DropdownMenuItem v-if="estSuperAdmin && doctorant.statut !== 'candidat'" @select="evaluer(doctorant)"><ClipboardCheck /> Ajouter une évaluation</DropdownMenuItem>
                      <DropdownMenuItem v-if="estSuperAdmin && peutPasserEnDerogation(doctorant)" @select="passerEnDerogation([doctorant])"><Hourglass /> Passer en dérogation</DropdownMenuItem>
                      <DropdownMenuItem v-if="estSuperAdmin && doctorant.statut !== 'candidat'" @select="signalerRetardataires([doctorant], !doctorant.est_retardataire)"><ClockAlert /> {{ doctorant.est_retardataire ? 'Retirer des retardataires' : 'Marquer retardataire' }}</DropdownMenuItem>
                      <DropdownMenuItem v-if="estSuperAdmin && doctorant.dernier_pv_id" as-child><a :href="`/telechargements/proces-verbaux/${doctorant.dernier_pv_id}.pdf`" target="_blank" rel="noopener"><Printer /> Imprimer le dernier PV</a></DropdownMenuItem>
                      <DropdownMenuSeparator />
                      <DropdownMenuItem @select="renvoyerLien(doctorant)"><Send /> Renvoyer le lien d'accès</DropdownMenuItem>
                    </template>
                    <DropdownMenuItem v-if="doctorant.email" @select="copierEmail(doctorant.email)"><Copy /> Copier l'e-mail</DropdownMenuItem>
                    <template v-if="estSuperAdmin">
                      <DropdownMenuSeparator />
                      <DropdownMenuItem class="text-destructive" @select="supprimer([doctorant])"><Trash2 /> Supprimer le dossier</DropdownMenuItem>
                    </template>
                  </DropdownMenuContent>
                </DropdownMenu>
              </div>
            </li>
          </ul>

          <!-- Pagination -->
          <div v-if="data" class="flex flex-col gap-3 border-t border-gray-200 px-4 py-3 text-sm text-slate-500 sm:flex-row sm:items-center sm:justify-between sm:px-5">
            <div class="flex items-center gap-2">
              <span>Afficher</span>
              <Select :model-value="filtres.par_page" @update:model-value="valeur => filtrer({ par_page: valeur === '20' ? undefined : String(valeur) })">
                <SelectTrigger size="sm" class="w-20" aria-label="Lignes par page"><SelectValue /></SelectTrigger>
                <SelectContent>
                  <SelectItem v-for="nombre in ['10', '20', '50', '100']" :key="nombre" :value="nombre">{{ nombre }}</SelectItem>
                </SelectContent>
              </Select>
              <span>{{ data.meta.from }} à {{ data.meta.to }} sur {{ data.meta.total }}</span>
            </div>
            <div class="flex items-center gap-2">
              <Button variant="outline" size="sm" :disabled="data.meta.current_page <= 1" @click="filtrer({ page: data.meta.current_page - 1 > 1 ? data.meta.current_page - 1 : undefined })">
                <ChevronLeft /> Précédent
              </Button>
              <span class="tabular-nums">{{ data.meta.current_page }} / {{ data.meta.last_page }}</span>
              <Button variant="outline" size="sm" :disabled="data.meta.current_page >= data.meta.last_page" @click="filtrer({ page: data.meta.current_page + 1 })">
                Suivant <ChevronRight />
              </Button>
            </div>
          </div>
        </template>

        <EtatVide v-else-if="data && filtresActifs" :icone="Search" titre="Aucun doctorant pour ces filtres" texte="Modifiez la recherche, le niveau ou les filtres." class="rounded-none border-none">
          <Button variant="outline" size="sm" class="mt-1" @click="effacer"><X /> Effacer les filtres</Button>
        </EtatVide>
        <EtatVide v-else-if="data" :icone="Users" titre="Aucun doctorant" :texte="estSuperAdmin ? 'Créez un dossier ou importez une liste.' : 'Aucun doctorant dans vos équipes pour le moment.'" class="rounded-none border-none">
          <div v-if="estSuperAdmin" class="mt-1 flex flex-wrap justify-center gap-2">
            <Button size="sm" as-child><NuxtLink to="/doctorants/nouveau"><Plus /> Nouveau doctorant</NuxtLink></Button>
            <Button size="sm" variant="outline" @click="importOuvert = true"><Upload /> Importer</Button>
          </div>
        </EtatVide>
        <div v-else class="divide-y divide-gray-200" aria-busy="true">
          <div v-for="n in 8" :key="n" class="flex items-center gap-3 px-4 py-3.5 sm:px-5">
            <div class="size-4 animate-pulse rounded bg-gray-200" />
            <div class="size-9 animate-pulse rounded-full bg-gray-200" />
            <div class="grid flex-1 gap-2">
              <div class="h-4 w-56 max-w-full animate-pulse rounded bg-gray-200" />
              <div class="h-3 w-32 animate-pulse rounded bg-gray-100" />
            </div>
            <div class="hidden h-5 w-12 animate-pulse rounded bg-gray-100 sm:block" />
            <div class="hidden h-4 w-20 animate-pulse rounded bg-gray-100 sm:block" />
          </div>
        </div>
      </div>
    </section>

    <DialogueImport v-if="estSuperAdmin" v-model:open="importOuvert" @importe="actualiser()" />
    <DialogueSuppressionDoctorants v-if="estSuperAdmin" v-model:open="suppression" :doctorants="aSupprimer" @supprime="apresSuppression" />
    <DialogueListeMinistere v-if="estSuperAdmin" v-model:open="ministereOuvert" />
    <DialogueDerogation v-if="estSuperAdmin" v-model:open="derogation" :doctorants="pourDerogation" :ignores="derogationIgnores" @basculee="actualiser()" />
    <DialogueFrais v-if="estSuperAdmin" v-model:open="fraisSelection" :doctorants="lignes.filter(d => selection.includes(d.id)).map(d => ({ id: d.id, nom_complet: d.nom_complet }))" @ajoute="actualiser()" />
    <DialogueProcesVerbal v-if="estSuperAdmin" v-model:open="evaluation" :doctorant="doctorantEvalue" @enregistre="() => { clearNuxtData(`proces-verbaux-${doctorantEvalue?.id}`); actualiser() }" />
    <DialogueDelivrance v-if="estSuperAdmin" v-model:open="delivrance" :doctorants="lignes.filter(d => selection.includes(d.id)).map(d => ({ id: d.id, nom_complet: d.nom_complet }))" />
  </div>
</template>
