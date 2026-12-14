<script setup lang="ts">
import { ArrowRightLeft, Contact, Crown, Download, FileDown, FileSpreadsheet, FileText, GraduationCap, Loader2, Mail, MailX, MoreHorizontal, Pencil, Phone, Plus, Search, Trash2, Upload, UserRound, UsersRound, X } from '@lucide/vue'
import { useDebounceFn } from '@vueuse/core'
import { toast } from 'vue-sonner'
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from '@/components/ui/alert-dialog'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu'
import { Input } from '@/components/ui/input'
import type { MembreEquipe, Pagine } from '~/types'

/**
 * Membres d'équipe : répertoire des responsables, encadrants, membres et personnes extérieures,
 * réutilisé pour les fiches des équipes, les modérateurs et les jurys des séances.
 */
definePageMeta({ roles: ['super_admin'] })
useHead({ title: "Membres d'équipe" })

const route = useRoute()
const router = useRouter()
const api = useApi()

/* Les filtres vivent dans l'adresse : le retour arrière et l'export gardent la liste. */
const filtres = computed(() => ({
  recherche: (route.query.recherche as string) || '',
  equipe: (route.query.equipe as string) || 'toutes',
  fonction: (route.query.fonction as string) || 'toutes',
  email: (route.query.email as string) || 'toutes',
  page: Number(route.query.page) || 1,
}))
const parametresApi = computed(() => ({
  recherche: filtres.value.recherche || undefined,
  equipe: filtres.value.equipe !== 'toutes' ? filtres.value.equipe : undefined,
  fonction: filtres.value.fonction !== 'toutes' ? filtres.value.fonction : undefined,
  email: filtres.value.email === 'sans' ? 'sans' : undefined,
}))

const { data, status, refresh } = useDonnees(
  'membres-equipe',
  () => api<Pagine<MembreEquipe> & { compteurs: CompteursMembres }>('/api/membres-equipe', { query: { ...parametresApi.value, page: filtres.value.page } }),
  { watch: [() => route.query] },
)

/* Équipes en boutons avec leur nombre (tout le répertoire, même vides) ; onglets par fonction et « Sans e-mail », comptés dans l'équipe et la recherche choisies */
interface CompteursMembres {
  total: number
  sans_equipe: number
  sans_email: number
  equipes: { id: number, sigle: string, nombre: number }[]
  onglets: Record<'tous' | 'responsable' | 'encadrant' | 'membre' | 'sans_email', number>
}
type Onglet = keyof CompteursMembres['onglets']
const ONGLETS = [
  { valeur: 'tous', libelle: 'Tout le monde', icone: UsersRound },
  { valeur: 'responsable', libelle: 'Responsables', icone: Crown },
  { valeur: 'encadrant', libelle: 'Encadrants', icone: GraduationCap },
  { valeur: 'membre', libelle: 'Membres', icone: UserRound },
  { valeur: 'sans_email', libelle: 'Sans e-mail', icone: MailX },
] as const
const onglet = computed<Onglet>({
  get: () => filtres.value.email === 'sans' ? 'sans_email' : (['responsable', 'encadrant', 'membre'].includes(filtres.value.fonction) ? filtres.value.fonction as Onglet : 'tous'),
  set: valeur => filtrer({ fonction: ['tous', 'sans_email'].includes(valeur) ? undefined : valeur, email: valeur === 'sans_email' ? 'sans' : undefined }),
})
const boutonsEquipes = computed(() => {
  const c = data.value?.compteurs
  if (!c) return []
  return [
    { valeur: 'toutes', libelle: 'Toutes les équipes', nombre: c.total },
    ...c.equipes.map(e => ({ valeur: String(e.id), libelle: e.sigle, nombre: e.nombre })),
    ...(c.sans_equipe ? [{ valeur: 'sans', libelle: 'Extérieurs', nombre: c.sans_equipe }] : []),
  ]
})
const membres = computed(() => data.value?.data ?? [])

function filtrer(valeurs: Record<string, string | number | undefined>) {
  const query: Record<string, unknown> = { ...route.query, page: undefined, ...valeurs }
  const nettoyee = Object.fromEntries(Object.entries(query).filter(([, valeur]) => ![undefined, '', 'toutes'].includes(valeur as string)))
  router.replace({ query: nettoyee as Record<string, string> })
}
const recherche = ref(filtres.value.recherche)
watch(recherche, useDebounceFn((terme: string) => filtrer({ recherche: terme.trim() || undefined }), 350))
const filtresActifs = computed(() => Object.keys(route.query).some(cle => cle !== 'page'))
const effacer = () => {
  recherche.value = ''
  router.replace({ query: {} })
}

/* Sélection : gardée d'une page à l'autre, vidée quand la recherche ou un filtre change. */
const MAX_SELECTION = 300
const selection = ref<number[]>([])

/* E-mail aux membres choisis : la page d'écriture s'ouvre, déjà adressée à eux (200 au plus) */
function ecrire(ids: number[]) {
  if (ids.length > 200) {
    toast.error('200 personnes au plus par e-mail : réduisez la sélection, ou écrivez à toute l\'équipe depuis « E-mails et SMS ».')
    return
  }
  navigateTo({ path: '/messages/ecrire', query: { membres: ids.join(',') } })
}
watch(() => JSON.stringify(parametresApi.value), () => { selection.value = [] })
const total = computed(() => data.value?.meta.total ?? 0)
const pageCochee = computed(() => membres.value.length > 0 && membres.value.every(m => selection.value.includes(m.id)))
const etatEntete = computed<boolean | 'indeterminate'>(() => pageCochee.value ? true : membres.value.some(m => selection.value.includes(m.id)) ? 'indeterminate' : false)
function basculer(ids: number[], coche: boolean | 'indeterminate') {
  const autres = selection.value.filter(id => !ids.includes(id))
  selection.value = coche === true ? [...autres, ...ids] : autres
}
const chargementTout = ref(false)
async function selectionnerTout() {
  const demande = JSON.stringify(parametresApi.value)
  chargementTout.value = true
  try {
    const ids: number[] = []
    for (let page = 1, derniere = 1; page <= derniere; page++) {
      const lot = await api<Pagine<MembreEquipe>>('/api/membres-equipe', { query: { ...parametresApi.value, par_page: 100, page } })
      ids.push(...lot.data.map(m => m.id))
      derniere = lot.meta.last_page
    }
    if (demande === JSON.stringify(parametresApi.value)) selection.value = ids
  }
  catch (e) {
    toast.error(messageErreur(e))
  }
  finally {
    chargementTout.value = false
  }
}
/* Après une action groupée : la liste peut avoir moins de pages qu'avant. */
async function apresLot() {
  selection.value = []
  await refresh()
  const derniere = data.value?.meta.last_page ?? 1
  if (filtres.value.page > derniere) router.replace({ query: { ...route.query, page: derniere > 1 ? String(derniere) : undefined } })
}

/* Changer d'équipe : les personnes cochées, ou une seule depuis sa ligne */
const changement = ref(false)
const aDeplacer = ref<MembreEquipe | null>(null)
const idsADeplacer = computed(() => aDeplacer.value ? [aDeplacer.value.id] : selection.value)
function changerEquipe(membre: MembreEquipe | null = null) {
  aDeplacer.value = membre
  changement.value = true
}

const modificationLot = ref(false)
const confirmationLot = ref(false)
const suppressionLot = ref(false)
async function supprimerLot() {
  suppressionLot.value = true
  try {
    const { message, gardes } = await api<{ message: string, gardes: string[] }>('/api/membres-equipe/supprimer-lot', { method: 'POST', body: { ids: selection.value } })
    if (gardes.length) toast.warning(message, { duration: 12000 })
    else toast.success(message)
    confirmationLot.value = false
    await apresLot()
  }
  catch (e) {
    toast.error(messageErreur(e))
    confirmationLot.value = false
  }
  finally {
    suppressionLot.value = false
  }
}

function exporter(format: 'xlsx' | 'csv', seulementSelection = false) {
  const query = new URLSearchParams()
  if (seulementSelection) selection.value.forEach(id => query.append('ids[]', String(id)))
  for (const [cle, valeur] of Object.entries(parametresApi.value)) {
    if (valeur !== undefined) query.append(cle, String(valeur))
  }
  window.location.href = `/telechargements/membres-equipe.${format}?${query.toString()}`
  toast.success('Export en cours de téléchargement.')
}

/* Ajout, modification, import */
const dialogue = ref(false)
const modifie = ref<MembreEquipe | null>(null)
const importOuvert = ref(false)
function ouvrir(membre: MembreEquipe | null = null) {
  modifie.value = membre
  dialogue.value = true
}

/* Suppression confirmée (refusée par l'API si la personne est programmée dans une séance) */
const aSupprimer = ref<MembreEquipe | null>(null)
const confirmation = ref(false)
function demanderSuppression(membre: MembreEquipe) {
  aSupprimer.value = membre
  confirmation.value = true
}
async function supprimer() {
  const cible = aSupprimer.value
  if (!cible) return
  try {
    await api(`/api/membres-equipe/${cible.id}`, { method: 'DELETE' })
    selection.value = selection.value.filter(id => id !== cible.id)
    toast.success('Membre d\'équipe supprimé.')
    await refresh()
  }
  catch (e) {
    toast.error(messageErreur(e))
  }
  finally {
    confirmation.value = false
  }
}

const description = computed(() => {
  if (!data.value) return 'Chargement de la liste...'
  return `${total.value} personne${total.value > 1 ? 's' : ''}${filtresActifs.value ? ' correspondant aux filtres' : ''}. Réutilisables comme modérateurs ou membres du jury.`
})
const ICONES_FONCTION = { responsable: Crown, encadrant: GraduationCap, membre: UserRound }
/* Colonnes quand la carte est large ; en dessous, chaque personne devient une fiche */
const COLONNES = '@4xl/liste:grid-cols-[auto_minmax(0,1.5fr)_minmax(0,0.75fr)_minmax(0,0.55fr)_minmax(0,1.3fr)_minmax(0,0.55fr)_auto]'
const passages = (n?: number) => n ? `${n} passage${n > 1 ? 's' : ''}` : ''
</script>

<template>
  <div>
    <EnTetePage icone="membres" titre="Membres d'équipe" :description="description">
      <template #actions>
        <DropdownMenu>
          <DropdownMenuTrigger as-child>
            <Button variant="outline" class="bg-white"><Download /> Exporter</Button>
          </DropdownMenuTrigger>
          <DropdownMenuContent align="end" class="w-64">
            <DropdownMenuItem @select="exporter('xlsx')"><FileSpreadsheet /> {{ filtresActifs ? `La liste filtrée (${data?.meta.total ?? 0})` : 'Toute la liste' }} en Excel</DropdownMenuItem>
            <DropdownMenuItem @select="exporter('csv')"><FileDown /> {{ filtresActifs ? 'La liste filtrée' : 'Toute la liste' }} en CSV</DropdownMenuItem>
            <DropdownMenuSeparator />
            <DropdownMenuLabel class="text-xs font-normal text-slate-400">Pour importer</DropdownMenuLabel>
            <DropdownMenuItem as-child>
              <a href="/telechargements/modele-import-membres-equipe.csv"><FileText /> Modèle de fichier à remplir</a>
            </DropdownMenuItem>
          </DropdownMenuContent>
        </DropdownMenu>
        <Button variant="outline" class="bg-white" @click="importOuvert = true"><Upload /> Importer</Button>
        <Button @click="ouvrir()"><Plus /> Ajouter</Button>
      </template>
    </EnTetePage>

    <section class="carte-app @container/liste overflow-hidden">
      <OngletsCompteurs v-model="onglet" :options="ONGLETS" :compteurs="data?.compteurs.onglets" :attention="['sans_email']" libelle="Fonction" />

      <!-- Actions sur la sélection, à la place des filtres -->
      <div v-if="selection.length" class="flex flex-wrap items-center gap-2 border-b border-gray-200 bg-brand-50/40 px-4 py-3 sm:px-5">
        <p class="me-1 w-full text-sm font-semibold text-slate-700 sm:w-auto" aria-live="polite">
          {{ selection.length }} sélectionnée{{ selection.length > 1 ? 's' : '' }}
          <button v-if="pageCochee && selection.length < total && total <= MAX_SELECTION" type="button" class="ms-2 inline-flex items-center gap-1.5 font-medium text-brand-700 underline-offset-4 hover:underline" :disabled="chargementTout" @click="selectionnerTout">
            <Loader2 v-if="chargementTout" class="size-3.5 animate-spin" /> Sélectionner les {{ total }}
          </button>
        </p>
        <Button size="sm" @click="changerEquipe()"><ArrowRightLeft /> Changer d'équipe</Button>
        <Button size="sm" variant="outline" class="bg-white" @click="modificationLot = true"><Pencil /> Modifier</Button>
        <Button size="sm" variant="outline" class="bg-white" @click="ecrire(selection)"><Mail /> Envoyer un e-mail</Button>
        <DropdownMenu>
          <DropdownMenuTrigger as-child>
            <Button size="sm" variant="outline" class="bg-white"><Download /> Exporter</Button>
          </DropdownMenuTrigger>
          <DropdownMenuContent align="start">
            <DropdownMenuItem @select="exporter('xlsx', true)"><FileSpreadsheet /> La sélection en Excel</DropdownMenuItem>
            <DropdownMenuItem @select="exporter('csv', true)"><FileDown /> La sélection en CSV</DropdownMenuItem>
          </DropdownMenuContent>
        </DropdownMenu>
        <Button size="sm" variant="outline" class="bg-white text-destructive hover:text-destructive" @click="confirmationLot = true"><Trash2 /> Supprimer</Button>
        <Button size="sm" variant="ghost" class="text-slate-500" @click="selection = []"><X /> Désélectionner</Button>
      </div>

      <!-- Recherche et équipes (un clic filtre la liste) -->
      <div v-else class="grid gap-2.5 border-b border-gray-200 px-4 py-3 sm:px-5">
        <div class="flex items-center gap-2">
          <div class="relative flex-1 sm:max-w-xs">
            <Search class="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" aria-hidden="true" />
            <Input v-model="recherche" type="search" placeholder="Nom, e-mail ou spécialité" class="pl-9" aria-label="Rechercher un membre d'équipe" />
          </div>
          <Button v-if="filtresActifs" variant="ghost" class="ms-auto text-slate-500" @click="effacer"><X /> Effacer</Button>
        </div>
        <div v-if="boutonsEquipes.length" class="flex gap-1.5 overflow-x-auto [scrollbar-width:none] @4xl/liste:flex-wrap [&::-webkit-scrollbar]:hidden" role="group" aria-label="Équipe d'accueil">
          <button
            v-for="b in boutonsEquipes"
            :key="b.valeur"
            type="button"
            class="flex flex-none items-center gap-1.5 rounded-full border py-1 pe-1.5 ps-3 text-[0.8rem] font-medium outline-none transition-colors focus-visible:ring-2 focus-visible:ring-brand-500"
            :class="filtres.equipe === b.valeur ? 'border-brand-600 bg-brand-50 text-brand-800' : 'border-gray-200 text-slate-600 hover:border-gray-300 hover:bg-gray-50'"
            :aria-pressed="filtres.equipe === b.valeur"
            @click="filtrer({ equipe: filtres.equipe === b.valeur ? undefined : b.valeur })"
          >
            {{ b.libelle }}
            <span class="min-w-5 rounded-full px-1.5 text-center text-xs tabular-nums" :class="filtres.equipe === b.valeur ? 'bg-brand-100' : b.nombre ? 'bg-gray-100 text-slate-500' : 'text-slate-400'">{{ b.nombre }}</span>
          </button>
        </div>
        <div v-else class="flex gap-1.5" aria-hidden="true">
          <div v-for="n in 6" :key="n" class="h-7 w-20 animate-pulse rounded-full bg-gray-100" />
        </div>
      </div>

      <!-- Tableau : une ligne par personne, en fiche quand la place manque -->
      <div :class="status === 'pending' && data ? 'opacity-60' : ''">
        <template v-if="membres.length">
          <div class="bandeau-app grid grid-cols-[auto_minmax(0,1fr)] items-center gap-x-3 px-4 sm:px-5 @4xl/liste:gap-x-5" :class="COLONNES">
            <Checkbox :model-value="etatEntete" aria-label="Tout sélectionner sur cette page" @update:model-value="coche => basculer(membres.map(m => m.id), coche)" />
            <span>{{ total }} personne{{ total > 1 ? 's' : '' }}</span>
            <span class="hidden @4xl/liste:block">Fonction</span>
            <span class="hidden @4xl/liste:block">Équipe</span>
            <span class="hidden @4xl/liste:block">Contact</span>
            <span class="hidden @4xl/liste:block">Séances</span>
            <span class="hidden w-8 @4xl/liste:block" />
          </div>
          <ul>
            <li
              v-for="m in membres"
              :key="m.id"
              class="grid grid-cols-[auto_minmax(0,1fr)_auto] gap-x-3 gap-y-1 border-gray-200 px-4 py-3 not-last:border-b sm:px-5 @4xl/liste:items-center @4xl/liste:gap-x-5"
              :class="[COLONNES, m.email ? '' : 'bord-gauche etat-attention', selection.includes(m.id) ? 'bg-brand-50/50' : '']"
            >
              <Checkbox class="mt-0.5 @4xl/liste:mt-0" :model-value="selection.includes(m.id)" :aria-label="`Sélectionner ${m.nom_avec_titre}`" @update:model-value="coche => basculer([m.id], coche)" />
              <div class="min-w-0">
                <button type="button" class="text-start font-semibold text-slate-800 hover:text-brand-700 hover:underline" @click="ouvrir(m)">{{ m.nom_avec_titre }}</button>
                <p v-if="m.specialite || m.etablissement" class="truncate text-xs text-slate-500" :title="[m.specialite, m.etablissement].filter(Boolean).join(', ')">{{ [m.specialite, m.etablissement].filter(Boolean).join(', ') }}</p>
              </div>
              <!-- Fiche : fonction, équipe et séances sur une ligne -->
              <p class="col-start-2 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-slate-600 @4xl/liste:hidden">
                <span class="inline-flex items-center gap-1"><component :is="ICONES_FONCTION[m.fonction]" class="size-3.5 flex-none text-slate-400" aria-hidden="true" />{{ m.fonction_libelle }}</span>
                <span v-if="m.equipe" class="rounded bg-brand-50 px-1.5 py-0.5 font-bold text-brand-800">{{ m.equipe.sigle }}</span>
                <span v-else class="text-slate-400">Extérieur</span>
                <span v-if="m.passages_count" class="text-slate-500">{{ passages(m.passages_count) }}</span>
              </p>
              <p class="hidden items-center gap-1.5 text-sm text-slate-600 @4xl/liste:flex"><component :is="ICONES_FONCTION[m.fonction]" class="size-4 flex-none text-slate-400" aria-hidden="true" />{{ m.fonction_libelle }}</p>
              <p class="hidden text-sm @4xl/liste:block">
                <span v-if="m.equipe" class="rounded bg-brand-50 px-1.5 py-0.5 text-xs font-bold text-brand-800">{{ m.equipe.sigle }}</span>
                <span v-else class="text-slate-400">Extérieur</span>
              </p>
              <div class="col-start-2 min-w-0 text-sm @4xl/liste:col-start-auto">
                <a v-if="m.email" :href="`mailto:${m.email}`" class="flex items-center gap-1.5 text-slate-600 hover:text-brand-700"><Mail class="size-3.5 flex-none text-slate-400" aria-hidden="true" /><span class="truncate">{{ m.email }}</span></a>
                <AjoutEmailMembre v-else :membre="m" @enregistre="refresh()" />
                <p v-if="m.telephone" class="flex items-center gap-1.5 text-slate-500"><Phone class="size-3.5 flex-none text-slate-400" aria-hidden="true" />{{ m.telephone }}</p>
              </div>
              <p class="hidden text-sm tabular-nums text-slate-500 @4xl/liste:block">{{ passages(m.passages_count) }}</p>
              <div class="col-start-3 row-start-1 -my-1 @4xl/liste:col-start-auto @4xl/liste:row-start-auto">
                <DropdownMenu>
                  <DropdownMenuTrigger as-child>
                    <Button variant="ghost" size="icon-sm" class="text-slate-500" :aria-label="`Actions pour ${m.nom_avec_titre}`"><MoreHorizontal /></Button>
                  </DropdownMenuTrigger>
                  <DropdownMenuContent align="end">
                    <DropdownMenuItem @select="ouvrir(m)"><Pencil /> Modifier</DropdownMenuItem>
                    <DropdownMenuItem @select="changerEquipe(m)"><ArrowRightLeft /> {{ m.equipe ? 'Changer d\'équipe' : 'Affecter à une équipe' }}</DropdownMenuItem>
                    <DropdownMenuItem v-if="m.email" @select="ecrire([m.id])"><Mail /> Envoyer un e-mail</DropdownMenuItem>
                    <DropdownMenuItem class="text-destructive" @select="demanderSuppression(m)"><Trash2 /> Supprimer</DropdownMenuItem>
                  </DropdownMenuContent>
                </DropdownMenu>
              </div>
            </li>
          </ul>
        </template>

        <EtatVide v-else-if="data && filtresActifs" :icone="Search" titre="Personne pour ces filtres" texte="Modifiez la recherche, l'équipe ou l'onglet." class="rounded-none border-none">
          <Button variant="outline" size="sm" class="mt-1" @click="effacer"><X /> Effacer les filtres</Button>
        </EtatVide>
        <EtatVide v-else-if="data" :icone="Contact" titre="Aucun membre d'équipe" texte="Ajoutez les responsables, encadrants et membres, ou importez-les depuis un fichier." class="rounded-none border-none">
          <div class="mt-1 flex flex-wrap justify-center gap-2">
            <Button size="sm" @click="ouvrir()"><Plus /> Ajouter</Button>
            <Button size="sm" variant="outline" @click="importOuvert = true"><Upload /> Importer</Button>
          </div>
        </EtatVide>
        <div v-else class="divide-y divide-gray-200" aria-busy="true">
          <div v-for="n in 6" :key="n" class="flex items-center gap-3 px-4 py-4 sm:px-5">
            <div class="size-4 animate-pulse rounded bg-gray-200" />
            <div class="grid flex-1 gap-2">
              <div class="h-4 w-64 max-w-full animate-pulse rounded bg-gray-200" />
              <div class="h-3 w-40 animate-pulse rounded bg-gray-100" />
            </div>
            <div class="hidden h-3 w-44 animate-pulse rounded bg-gray-100 sm:block" />
          </div>
        </div>
      </div>
    </section>
    <PaginationSimple v-if="data" :meta="data.meta" @page="numero => router.replace({ query: { ...route.query, page: String(numero) } })" />

    <DialogueMembreEquipe v-model:open="dialogue" :membre="modifie" @enregistre="refresh()" />
    <DialogueImportMembres v-model:open="importOuvert" @importe="refresh()" />

    <DialogueChangerEquipe v-model:open="changement" :ids="idsADeplacer" :membre="aDeplacer" @enregistre="apresLot" />
    <DialogueMembresLot v-model:open="modificationLot" :ids="selection" @enregistre="apresLot" />

    <AlertDialog v-model:open="confirmationLot">
      <AlertDialogContent>
        <AlertDialogHeader>
          <AlertDialogTitle>Supprimer {{ selection.length }} personne{{ selection.length > 1 ? 's' : '' }} ?</AlertDialogTitle>
          <AlertDialogDescription>Cette action est définitive. Les personnes programmées dans une séance ou membres d'une commission de lecture seront gardées.</AlertDialogDescription>
        </AlertDialogHeader>
        <AlertDialogFooter>
          <AlertDialogCancel>Annuler</AlertDialogCancel>
          <AlertDialogAction class="bg-destructive text-white hover:bg-destructive/90" :disabled="suppressionLot" @click.prevent="supprimerLot"><Loader2 v-if="suppressionLot" class="animate-spin" /> Supprimer</AlertDialogAction>
        </AlertDialogFooter>
      </AlertDialogContent>
    </AlertDialog>

    <AlertDialog v-model:open="confirmation">
      <AlertDialogContent>
        <AlertDialogHeader>
          <AlertDialogTitle>Supprimer ce membre d'équipe ?</AlertDialogTitle>
          <AlertDialogDescription>{{ aSupprimer?.nom_avec_titre }}. Impossible tant que la personne est programmée dans une séance.</AlertDialogDescription>
        </AlertDialogHeader>
        <AlertDialogFooter>
          <AlertDialogCancel>Annuler</AlertDialogCancel>
          <AlertDialogAction class="bg-destructive text-white hover:bg-destructive/90" @click="supprimer">Supprimer</AlertDialogAction>
        </AlertDialogFooter>
      </AlertDialogContent>
    </AlertDialog>
  </div>
</template>
