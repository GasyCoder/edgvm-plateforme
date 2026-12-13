<script setup lang="ts">
import { ArrowRightLeft, CalendarDays, Contact, Crown, Download, FileDown, FileSpreadsheet, FileText, GraduationCap, Loader2, Mail, MoreHorizontal, Network, Pencil, Phone, Plus, Search, Trash2, Upload, UserRound, UsersRound, X } from '@lucide/vue'
import { useDebounceFn } from '@vueuse/core'
import { toast } from 'vue-sonner'
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from '@/components/ui/alert-dialog'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu'
import { Input } from '@/components/ui/input'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Skeleton } from '@/components/ui/skeleton'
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
const { equipes } = useReferentiels()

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

/* Compteurs de tout le répertoire (total, chaque équipe, extérieurs, sans e-mail) : un clic filtre la liste */
interface CompteursMembres { total: number, sans_equipe: number, sans_email: number, equipes: { id: number, sigle: string, nombre: number }[] }
const compteurs = computed(() => {
  const c = data.value?.compteurs
  if (!c) return []
  const sansFiltre = filtres.value.equipe === 'toutes' && filtres.value.email !== 'sans'
  return [
    { cle: 'total', libelle: 'Total', nombre: c.total, actif: sansFiltre, attention: false, action: () => filtrer({ equipe: undefined, email: undefined }) },
    ...c.equipes.map(e => ({ cle: `e${e.id}`, libelle: e.sigle, nombre: e.nombre, actif: filtres.value.equipe === String(e.id), attention: false, action: () => filtrer({ equipe: filtres.value.equipe === String(e.id) ? undefined : String(e.id), email: undefined }) })),
    ...(c.sans_equipe ? [{ cle: 'sans', libelle: 'Extérieurs', nombre: c.sans_equipe, actif: filtres.value.equipe === 'sans', attention: false, action: () => filtrer({ equipe: filtres.value.equipe === 'sans' ? undefined : 'sans', email: undefined }) }] : []),
    ...(c.sans_email ? [{ cle: 'email', libelle: 'Sans e-mail', nombre: c.sans_email, actif: filtres.value.email === 'sans', attention: true, action: () => filtrer({ email: filtres.value.email === 'sans' ? undefined : 'sans', equipe: undefined }) }] : []),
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
const COLONNES = [
  { libelle: 'Nom', icone: UsersRound, classe: '' },
  { libelle: 'Fonction', icone: GraduationCap, classe: '' },
  { libelle: 'Équipe', icone: Network, classe: '' },
  { libelle: 'Contact', icone: Mail, classe: 'hidden lg:table-cell' },
  { libelle: 'Séances', icone: CalendarDays, classe: 'hidden xl:table-cell' },
]
const th = 'border-y border-gray-300 px-2 py-2.5 text-start text-sm font-normal text-slate-400 first:ps-6 last:pe-6'
const td = 'border-b border-gray-200 px-2 py-3.5 align-top first:ps-6 last:pe-6'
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

    <!-- Compteurs : total, chaque équipe, extérieurs, sans e-mail ; un clic filtre la liste -->
    <div class="mb-5 grid grid-cols-3 gap-2 sm:grid-cols-4 md:grid-cols-6 xl:grid-cols-8 2xl:grid-cols-10" aria-label="Nombre de personnes par équipe">
      <template v-if="compteurs.length">
        <button
          v-for="c in compteurs"
          :key="c.cle"
          type="button"
          class="min-w-0 rounded-md border px-3 py-2 text-start transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
          :class="c.actif ? 'border-brand-600 bg-brand-50' : c.attention ? 'border-sun-300 bg-sun-50 hover:border-sun-400' : 'border-gray-300 bg-white hover:border-brand-400'"
          :aria-pressed="c.actif"
          :title="c.cle === 'total' ? 'Toutes les personnes' : c.attention ? 'Personnes sans adresse e-mail : elles ne reçoivent ni convocation ni e-mail' : `Afficher ${c.libelle}`"
          @click="c.action()"
        >
          <span class="block truncate text-xs font-medium" :class="c.actif ? 'text-brand-800' : c.attention ? 'text-sun-800' : 'text-slate-500'">{{ c.libelle }}</span>
          <span class="block text-xl font-bold tabular-nums" :class="c.actif ? 'text-brand-900' : 'text-slate-800'">{{ c.nombre }}</span>
        </button>
      </template>
      <template v-else>
        <Skeleton v-for="n in 6" :key="n" class="h-[3.75rem] rounded-md" />
      </template>
    </div>

    <div class="-mx-3 border-y border-gray-300 bg-white sm:mx-0 sm:rounded-md sm:border-x">
      <!-- Actions sur la sélection, à la place des filtres -->
      <div v-if="selection.length" class="flex min-h-[4.25rem] flex-wrap items-center gap-2 p-4 sm:min-h-[4.75rem] sm:gap-3 sm:p-5">
        <p class="w-full text-sm font-semibold text-slate-700 sm:w-auto" aria-live="polite">
          {{ selection.length }} sélectionnée{{ selection.length > 1 ? 's' : '' }}
          <button v-if="pageCochee && selection.length < total && total <= MAX_SELECTION" type="button" class="ms-2 inline-flex items-center gap-1.5 font-medium text-brand-700 underline-offset-4 hover:underline" :disabled="chargementTout" @click="selectionnerTout">
            <Loader2 v-if="chargementTout" class="size-3.5 animate-spin" /> Sélectionner les {{ total }}
          </button>
        </p>
        <Button size="sm" @click="changerEquipe()"><ArrowRightLeft /> Changer d'équipe</Button>
        <Button size="sm" variant="outline" @click="modificationLot = true"><Pencil /> Modifier</Button>
        <Button size="sm" variant="outline" @click="ecrire(selection)"><Mail /> Envoyer un e-mail</Button>
        <DropdownMenu>
          <DropdownMenuTrigger as-child>
            <Button size="sm" variant="outline"><Download /> Exporter</Button>
          </DropdownMenuTrigger>
          <DropdownMenuContent align="start">
            <DropdownMenuItem @select="exporter('xlsx', true)"><FileSpreadsheet /> La sélection en Excel</DropdownMenuItem>
            <DropdownMenuItem @select="exporter('csv', true)"><FileDown /> La sélection en CSV</DropdownMenuItem>
          </DropdownMenuContent>
        </DropdownMenu>
        <Button size="sm" variant="outline" class="text-destructive hover:text-destructive" @click="confirmationLot = true"><Trash2 /> Supprimer</Button>
        <Button size="sm" variant="ghost" class="text-slate-500" @click="selection = []"><X /> Désélectionner</Button>
      </div>

      <!-- Recherche et filtres -->
      <div v-else class="flex flex-col gap-3 p-4 sm:p-5 lg:flex-row lg:items-center">
        <div class="relative flex-1 lg:max-w-sm">
          <Search class="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" />
          <Input v-model="recherche" type="search" placeholder="Nom, e-mail ou spécialité" class="pl-9" aria-label="Rechercher un membre d'équipe" />
        </div>
        <div class="grid grid-cols-2 gap-2 sm:flex sm:flex-wrap lg:ms-auto">
          <Select :model-value="filtres.equipe" @update:model-value="valeur => filtrer({ equipe: String(valeur) })">
            <SelectTrigger class="w-full sm:w-56" aria-label="Équipe d'accueil"><span class="flex min-w-0 items-center gap-2"><Network class="size-4 text-slate-400 max-sm:hidden" aria-hidden="true" /><SelectValue class="truncate" /></span></SelectTrigger>
            <SelectContent>
              <SelectItem value="toutes">Toutes les équipes</SelectItem>
              <SelectItem value="sans">Personnes extérieures</SelectItem>
              <SelectItem v-for="equipe in equipes" :key="equipe.id" :value="String(equipe.id)">{{ equipe.sigle }}</SelectItem>
            </SelectContent>
          </Select>
          <Select :model-value="filtres.fonction" @update:model-value="valeur => filtrer({ fonction: String(valeur) })">
            <SelectTrigger class="w-full sm:w-48" aria-label="Fonction"><span class="flex min-w-0 items-center gap-2"><GraduationCap class="size-4 text-slate-400 max-sm:hidden" aria-hidden="true" /><SelectValue class="truncate" /></span></SelectTrigger>
            <SelectContent>
              <SelectItem value="toutes">Toutes fonctions</SelectItem>
              <SelectItem value="responsable">Responsables</SelectItem>
              <SelectItem value="encadrant">Encadrants</SelectItem>
              <SelectItem value="membre">Membres</SelectItem>
            </SelectContent>
          </Select>
          <Button v-if="filtresActifs" variant="ghost" class="text-slate-500" @click="effacer"><X /> Effacer</Button>
        </div>
      </div>

      <SqueletteListe v-if="!data && status === 'pending'" class="mx-4 mb-4 sm:mx-5" />
      <EtatVide
        v-else-if="data && !membres.length"
        :icone="Contact"
        :titre="filtresActifs ? 'Aucun membre d\'équipe trouvé' : 'Aucun membre d\'équipe'"
        :texte="filtresActifs ? 'Modifiez la recherche ou les filtres.' : 'Ajoutez les responsables, encadrants et membres, ou importez-les depuis un fichier.'"
        class="pb-8"
      />
      <template v-else-if="data">
        <!-- Cartes sur mobile -->
        <label class="flex items-center gap-3 border-t bg-gray-50 px-4 py-2.5 text-sm text-slate-500 md:hidden">
          <Checkbox :model-value="etatEntete" @update:model-value="coche => basculer(membres.map(m => m.id), coche)" /> Tout sélectionner sur cette page
        </label>
        <ul class="divide-y border-t md:hidden" :class="status === 'pending' ? 'opacity-60' : ''">
          <li v-for="m in membres" :key="m.id" class="flex items-start gap-3 px-4 py-3" :class="selection.includes(m.id) ? 'bg-brand-50/50' : ''">
            <Checkbox class="mt-1" :model-value="selection.includes(m.id)" :aria-label="`Sélectionner ${m.nom_avec_titre}`" @update:model-value="coche => basculer([m.id], coche)" />
            <div class="min-w-0 flex-1">
              <p class="font-semibold text-slate-700">{{ m.nom_avec_titre }}</p>
              <p class="flex items-center gap-1.5 text-sm text-slate-500"><component :is="ICONES_FONCTION[m.fonction]" class="size-3.5 flex-none text-slate-400" aria-hidden="true" />{{ m.fonction_libelle }}, {{ m.equipe?.sigle ?? 'extérieur' }}</p>
              <p v-if="m.email" class="flex items-center gap-1.5 text-sm text-slate-400"><Mail class="size-3.5 flex-none" aria-hidden="true" /><span class="truncate">{{ m.email }}</span></p>
              <AjoutEmailMembre v-else :membre="m" class="mt-1" @enregistre="refresh()" />
            </div>
            <DropdownMenu>
              <DropdownMenuTrigger as-child>
                <Button variant="ghost" size="icon" :aria-label="`Actions pour ${m.nom_avec_titre}`"><MoreHorizontal /></Button>
              </DropdownMenuTrigger>
              <DropdownMenuContent align="end">
                <DropdownMenuItem @select="ouvrir(m)"><Pencil /> Modifier</DropdownMenuItem>
                <DropdownMenuItem @select="changerEquipe(m)"><ArrowRightLeft /> {{ m.equipe ? 'Changer d\'équipe' : 'Affecter à une équipe' }}</DropdownMenuItem>
                <DropdownMenuItem v-if="m.email" @select="ecrire([m.id])"><Mail /> Envoyer un e-mail</DropdownMenuItem>
                <DropdownMenuItem class="text-destructive" @select="demanderSuppression(m)"><Trash2 /> Supprimer</DropdownMenuItem>
              </DropdownMenuContent>
            </DropdownMenu>
          </li>
        </ul>

        <!-- Tableau à partir de md -->
        <table class="hidden w-full border-collapse md:table" :class="status === 'pending' ? 'opacity-60' : ''">
          <thead>
            <tr>
              <th :class="th" class="w-12"><Checkbox class="align-middle" :model-value="etatEntete" aria-label="Tout sélectionner sur cette page" @update:model-value="coche => basculer(membres.map(m => m.id), coche)" /></th>
              <th v-for="c in COLONNES" :key="c.libelle" :class="[th, c.classe]">
                <span class="inline-flex items-center gap-1.5"><component :is="c.icone" class="size-4 flex-none text-brand-600" aria-hidden="true" />{{ c.libelle }}</span>
              </th>
              <th :class="th" class="text-end"><span class="sr-only">Actions</span></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="m in membres" :key="m.id" class="hover:bg-gray-50/60" :class="selection.includes(m.id) ? 'bg-brand-50/50' : ''">
              <td :class="td"><Checkbox class="mt-1" :model-value="selection.includes(m.id)" :aria-label="`Sélectionner ${m.nom_avec_titre}`" @update:model-value="coche => basculer([m.id], coche)" /></td>
              <td :class="td">
                <p class="font-semibold text-slate-700">{{ m.nom_avec_titre }}</p>
                <p class="text-sm text-slate-400">{{ [m.specialite, m.etablissement].filter(Boolean).join(', ') }}</p>
                <p v-if="m.email" class="flex items-center gap-1.5 text-sm text-slate-500 lg:hidden"><Mail class="size-3.5 flex-none text-slate-400" aria-hidden="true" /><span class="min-w-0 break-all">{{ m.email }}</span></p>
                <AjoutEmailMembre v-else :membre="m" class="mt-1 lg:hidden" @enregistre="refresh()" />
              </td>
              <td :class="td" class="text-sm text-slate-600"><span class="inline-flex items-center gap-1.5"><component :is="ICONES_FONCTION[m.fonction]" class="size-4 flex-none text-slate-400" aria-hidden="true" />{{ m.fonction_libelle }}</span></td>
              <td :class="td" class="text-sm">
                <span v-if="m.equipe" class="rounded bg-brand-50 px-1.5 py-0.5 text-xs font-bold text-brand-800">{{ m.equipe.sigle }}</span>
                <span v-else class="text-slate-400">Extérieur</span>
              </td>
              <td :class="td" class="hidden text-sm lg:table-cell">
                <p v-if="m.email" class="flex items-center gap-1.5 text-slate-600"><Mail class="size-3.5 text-slate-400" />{{ m.email }}</p>
                <p v-if="m.telephone" class="flex items-center gap-1.5 text-slate-500"><Phone class="size-3.5 text-slate-400" />{{ m.telephone }}</p>
                <AjoutEmailMembre v-if="!m.email" :membre="m" @enregistre="refresh()" />
              </td>
              <td :class="td" class="hidden text-sm tabular-nums text-slate-500 xl:table-cell">{{ m.passages_count ? `${m.passages_count} passage${m.passages_count > 1 ? 's' : ''}` : '' }}</td>
              <td :class="td" class="text-end">
                <DropdownMenu>
                  <DropdownMenuTrigger as-child>
                    <Button variant="ghost" size="icon" :aria-label="`Actions pour ${m.nom_avec_titre}`"><MoreHorizontal /></Button>
                  </DropdownMenuTrigger>
                  <DropdownMenuContent align="end">
                    <DropdownMenuItem @select="ouvrir(m)"><Pencil /> Modifier</DropdownMenuItem>
                <DropdownMenuItem @select="changerEquipe(m)"><ArrowRightLeft /> {{ m.equipe ? 'Changer d\'équipe' : 'Affecter à une équipe' }}</DropdownMenuItem>
                <DropdownMenuItem v-if="m.email" @select="ecrire([m.id])"><Mail /> Envoyer un e-mail</DropdownMenuItem>
                    <DropdownMenuItem class="text-destructive" @select="demanderSuppression(m)"><Trash2 /> Supprimer</DropdownMenuItem>
                  </DropdownMenuContent>
                </DropdownMenu>
              </td>
            </tr>
          </tbody>
        </table>
      </template>
    </div>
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
