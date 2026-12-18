<script setup lang="ts">
import { ChevronDown, FilePlus2, FileText, Loader2, Printer, Search, Settings2, UsersRound, X } from '@lucide/vue'
import { useDebounceFn } from '@vueuse/core'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu'
import { Input } from '@/components/ui/input'
import { Skeleton } from '@/components/ui/skeleton'
import { Switch } from '@/components/ui/switch'
import { Textarea } from '@/components/ui/textarea'
import type { LigneFicheInscription, Pagine, ReglagesFicheInscription } from '~/types'

/*
 * Fiches d'inscription de l'année, remplies avec les dossiers (PDF dessiné à l'ouverture, rien n'est enregistré) : une, plusieurs,
 * ou vierges à remplir à la main. « Contenu » : pièces à fournir et droits des étrangers.
 */
definePageMeta({ roles: ['super_admin'] })
useHead({ title: "Fiches d'inscription" })

const api = useApi()
const route = useRoute()
const router = useRouter()

const ONGLETS = [
  { valeur: 'tous', libelle: 'Tous' },
  { valeur: 'D1', libelle: 'D1, nouveaux' },
  { valeur: 'D2', libelle: 'D2' },
  { valeur: 'D3', libelle: 'D3' },
  { valeur: 'derogation', libelle: 'Dérogation' },
]
const niveau = computed({ get: () => (route.query.niveau as string) || 'tous', set: v => changer({ niveau: v === 'tous' ? undefined : v }) })
const terme = computed(() => (route.query.recherche as string) || '')
const recherche = ref(terme.value)
watch(recherche, useDebounceFn((valeur: string) => changer({ recherche: valeur.trim() || undefined }), 350))
function changer(valeurs: Record<string, string | undefined>) {
  router.replace({ query: { ...route.query, page: undefined, ...valeurs } })
}
const filtres = computed(() => ({ niveau: niveau.value === 'tous' ? undefined : niveau.value, recherche: terme.value || undefined }))

type Reponse = Pagine<LigneFicheInscription> & { compteurs: Record<string, number>, lot_max: number, reglages: ReglagesFicheInscription }
const { data, status, refresh } = useDonnees('fiches-inscription', () => api<Reponse>('/api/fiches-inscription', {
  query: { ...filtres.value, page: Number(route.query.page) || 1 },
}), { watch: [() => route.query] })

/* Les personnes cochées le restent d'une page et d'une recherche à l'autre */
const cochees = ref<string[]>([])
const lignes = computed(() => data.value?.data ?? [])
const pageCochee = computed(() => lignes.value.length > 0 && lignes.value.every(l => cochees.value.includes(l.id)))
function cocher(id: string, oui: boolean | 'indeterminate') {
  cochees.value = oui === true ? [...new Set([...cochees.value, id])] : cochees.value.filter(c => c !== id)
}
function cocherPage(oui: boolean | 'indeterminate') {
  const ids = lignes.value.map(l => l.id)
  cochees.value = oui === true ? [...new Set([...cochees.value, ...ids])] : cochees.value.filter(c => !ids.includes(c))
}
const nombre = computed(() => cochees.value.length || data.value?.meta.total || 0)
/* Un PDF contient `lot_max` fiches au plus : une longue liste s'ouvre en plusieurs parties */
const parties = computed(() => {
  const taille = data.value?.lot_max ?? 80
  return Array.from({ length: Math.ceil(nombre.value / taille) }, (_, i) => {
    const q = new URLSearchParams()
    if (cochees.value.length) cochees.value.slice(i * taille, (i + 1) * taille).forEach(id => q.append('ids[]', id))
    else {
      q.set('tous', '1')
      Object.entries(filtres.value).forEach(([cle, v]) => { if (v) q.set(cle, v) })
      if (i) q.set('partie', String(i + 1))
    }
    return { libelle: `Fiches ${i * taille + 1} à ${Math.min((i + 1) * taille, nombre.value)}`, lien: `/telechargements/fiches-inscription.pdf?${q}` }
  })
})
const libelleOuvrir = computed(() => cochees.value.length
  ? (nombre.value > 1 ? `Ouvrir les ${nombre.value} cochées` : 'Ouvrir la fiche cochée')
  : nombre.value > 1 ? `Ouvrir les ${nombre.value} fiches` : 'Ouvrir la fiche')

/* Réglages */
const occupe = ref(false)
async function regler(valeurs: Partial<ReglagesFicheInscription>) {
  const reponse = await api<{ data: ReglagesFicheInscription }>('/api/fiches-inscription/reglages', { method: 'PUT', body: valeurs })
  if (data.value) data.value = { ...data.value, reglages: reponse.data }
  refresh()
}
async function proposer(visible: boolean) {
  try {
    await regler({ visible })
    toast.success(visible ? 'Chaque doctorant voit sa fiche dans son menu Documents.' : 'Les doctorants ne voient plus leur fiche.')
  }
  catch (e) {
    toast.error(messageErreur(e))
  }
}

const fenetre = ref(false)
const contenu = reactive({ pieces_premiere: '', pieces_reinscription: '', droits_etrangers: 0 as number | string })
const erreurs = ref<Record<string, string>>({})
const erreurDe = (champ: string) => Object.entries(erreurs.value).find(([cle]) => cle === champ || cle.startsWith(`${champ}.`))?.[1]
function ouvrirContenu() {
  const r = data.value?.reglages
  if (!r) return
  Object.assign(contenu, { pieces_premiere: r.pieces_premiere.join('\n'), pieces_reinscription: r.pieces_reinscription.join('\n'), droits_etrangers: r.droits_etrangers })
  erreurs.value = {}
  fenetre.value = true
}
const enLignes = (texte: string) => texte.split('\n').map(l => l.trim()).filter(Boolean)
async function enregistrer() {
  occupe.value = true
  erreurs.value = {}
  try {
    await regler({ pieces_premiere: enLignes(contenu.pieces_premiere), pieces_reinscription: enLignes(contenu.pieces_reinscription), droits_etrangers: contenu.droits_etrangers as number })
    toast.success('Contenu de la fiche enregistré.')
    fenetre.value = false
  }
  catch (e) {
    erreurs.value = erreursDeValidation(e)
    if (!Object.keys(erreurs.value).length) toast.error(messageErreur(e))
  }
  finally {
    occupe.value = false
  }
}
</script>

<template>
  <div class="@container/page">
    <EnTetePage icone="dossier" titre="Fiches d'inscription" description="Remplies avec le dossier de chaque doctorant inscrit cette année. Ce qui manque s'écrit à la main.">
      <template #actions>
        <Button variant="outline" class="bg-white" :disabled="!data" @click="ouvrirContenu"><Settings2 /> Contenu de la fiche</Button>
        <DropdownMenu>
          <DropdownMenuTrigger as-child><Button variant="outline" class="bg-white"><FilePlus2 /> Fiche vierge</Button></DropdownMenuTrigger>
          <DropdownMenuContent align="end" class="w-56">
            <DropdownMenuItem v-for="[n, libelle] in [['D1', 'Première année (D1)'], ['D2', 'Deuxième année (D2)'], ['D3', 'Troisième année (D3)']]" :key="n" as-child>
              <a :href="`/telechargements/fiche-inscription-vierge/${n}.pdf`" target="_blank" rel="noopener"><FileText /> {{ libelle }}</a>
            </DropdownMenuItem>
          </DropdownMenuContent>
        </DropdownMenu>
      </template>
    </EnTetePage>

    <section class="carte-app overflow-hidden" aria-label="Fiches d'inscription">
      <OngletsCompteurs v-model="niveau" :options="ONGLETS" :compteurs="data?.compteurs" libelle="Niveau" />

      <div class="flex flex-col gap-3 border-b border-gray-200 p-4 @3xl/page:flex-row @3xl/page:items-center">
        <div class="relative flex-1 @3xl/page:max-w-sm">
          <Search class="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" aria-hidden="true" />
          <Input v-model="recherche" type="search" placeholder="Nom ou matricule" class="pl-9" aria-label="Rechercher un doctorant" />
        </div>
        <label class="flex items-center gap-2.5 text-sm text-slate-700 @3xl/page:ms-auto">
          <Switch :model-value="data?.reglages.visible ?? false" :disabled="!data" @update:model-value="proposer" /> Proposée aux doctorants
        </label>
        <div class="flex gap-2">
          <Button v-if="parties.length === 1" class="@max-3xl/page:flex-1" as-child>
            <a :href="parties[0]!.lien" target="_blank" rel="noopener"><Printer /> {{ libelleOuvrir }}</a>
          </Button>
          <DropdownMenu v-else-if="parties.length">
            <DropdownMenuTrigger as-child><Button class="@max-3xl/page:flex-1"><Printer /> {{ libelleOuvrir }} <ChevronDown /></Button></DropdownMenuTrigger>
            <DropdownMenuContent align="end" class="w-56">
              <DropdownMenuItem v-for="p in parties" :key="p.lien" as-child>
                <a :href="p.lien" target="_blank" rel="noopener"><FileText /> {{ p.libelle }}</a>
              </DropdownMenuItem>
            </DropdownMenuContent>
          </DropdownMenu>
          <Button v-if="cochees.length" variant="ghost" size="icon" aria-label="Tout décocher" title="Tout décocher" @click="cochees = []"><X /></Button>
        </div>
      </div>

      <template v-if="lignes.length">
        <div class="fiche-colonnes bandeau-app items-center">
          <Checkbox :model-value="pageCochee" aria-label="Cocher toute la page" @update:model-value="cocherPage" />
          <span>Doctorant</span><span class="@max-4xl/page:hidden">Niveau</span><span class="@max-4xl/page:hidden">Équipe</span><span class="@max-4xl/page:hidden">À écrire à la main</span><span />
        </div>
        <ul class="divide-y divide-gray-200" :class="status === 'pending' ? 'opacity-60' : ''">
          <li v-for="l in lignes" :key="l.id" class="fiche-colonnes py-3" :class="cochees.includes(l.id) ? 'bg-brand-50/50' : ''">
            <Checkbox :model-value="cochees.includes(l.id)" :aria-label="`Cocher ${l.nom_complet}`" @update:model-value="v => cocher(l.id, v)" />
            <div class="min-w-0">
              <NuxtLink :to="`/doctorants/${l.id}`" class="text-[0.95rem] font-medium leading-snug text-slate-800 hover:text-brand-700 hover:underline">{{ l.nom_complet }}</NuxtLink>
              <p class="text-[0.8rem] text-slate-500">{{ l.matricule }}<span class="@4xl/page:hidden">, {{ [l.niveau, l.equipe].filter(Boolean).join(', ') }}</span></p>
              <p v-if="l.manques.length" class="mt-0.5 text-[0.8rem] leading-snug text-slate-600 @4xl/page:hidden">À écrire : {{ l.manques.join(', ') }}</p>
            </div>
            <span class="@max-4xl/page:hidden"><span class="rounded-md px-2 py-0.5 text-xs font-semibold" :class="l.niveau?.startsWith('D') && l.niveau.length === 2 ? 'bg-brand-50 text-brand-800' : 'bg-sun-100 text-sun-700'">{{ l.niveau }}</span></span>
            <span class="text-sm text-slate-600 @max-4xl/page:hidden">{{ l.equipe }}</span>
            <span class="text-[0.85rem] leading-snug text-slate-600 @max-4xl/page:hidden">{{ l.manques.length ? l.manques.join(', ') : 'Dossier complet' }}</span>
            <Button variant="outline" size="sm" class="justify-self-end bg-white" as-child><a :href="l.url" target="_blank" rel="noopener" :aria-label="`Ouvrir la fiche de ${l.nom_complet}`"><FileText /> Ouvrir</a></Button>
          </li>
        </ul>
      </template>
      <div v-else-if="data" class="p-6">
        <EtatVide :icone="UsersRound" :titre="terme ? 'Aucun doctorant trouvé' : 'Aucun inscrit à ce niveau'" :texte="terme ? 'Essayez un autre nom, ou regardez dans les autres onglets.' : 'Une fiche existe dès que l\'inscription de l\'année est annoncée au doctorant.'" class="border-none" />
      </div>
      <div v-else aria-busy="true" class="divide-y divide-gray-200">
        <div v-for="n in 6" :key="n" class="flex items-center gap-4 px-4 py-4"><Skeleton class="size-4" /><div class="grid flex-1 gap-2"><Skeleton class="h-4 w-52 max-w-full" /><Skeleton class="h-3 w-28" /></div><Skeleton class="h-8 w-20" /></div>
      </div>
    </section>

    <PaginationSimple v-if="data" :meta="data.meta" @page="p => router.replace({ query: { ...route.query, page: p > 1 ? String(p) : undefined } })" />

    <Dialog v-model:open="fenetre">
      <DialogContent class="max-h-[92dvh] gap-4 overflow-y-auto sm:max-w-3xl">
        <DialogHeader>
          <DialogTitle>Contenu de la fiche</DialogTitle>
          <DialogDescription>Pièces à fournir, une par ligne. Une liste vidée reprend celle du modèle de l'École.</DialogDescription>
        </DialogHeader>
        <form id="form-contenu-fiche" class="grid gap-4 sm:grid-cols-2" @submit.prevent="enregistrer">
          <label class="grid content-start gap-1.5 text-sm font-medium">
            Nouveaux doctorants (D1)
            <Textarea v-model="contenu.pieces_premiere" rows="14" class="font-normal" />
            <span v-if="erreurDe('pieces_premiere')" class="font-normal text-destructive">{{ erreurDe('pieces_premiere') }}</span>
          </label>
          <label class="grid content-start gap-1.5 text-sm font-medium">
            Réinscription (D2, D3, dérogation)
            <Textarea v-model="contenu.pieces_reinscription" rows="14" class="font-normal" />
            <span v-if="erreurDe('pieces_reinscription')" class="font-normal text-destructive">{{ erreurDe('pieces_reinscription') }}</span>
          </label>
          <label class="grid content-start gap-1.5 text-sm font-medium">
            Droits des doctorants étrangers (Ar)
            <Input v-model="contenu.droits_etrangers" type="number" min="0" step="1000" inputmode="numeric" />
            <span v-if="erreurDe('droits_etrangers')" class="font-normal text-destructive">{{ erreurDe('droits_etrangers') }}</span>
          </label>
          <p class="self-end text-xs leading-relaxed text-slate-500">Les droits des nationaux, le compte bancaire, la date limite et l'arrêté viennent des <NuxtLink to="/parametres" class="font-medium text-brand-700 hover:underline">Paramètres</NuxtLink>.</p>
        </form>
        <DialogFooter>
          <Button variant="outline" @click="fenetre = false">Annuler</Button>
          <Button type="submit" form="form-contenu-fiche" :disabled="occupe"><Loader2 v-if="occupe" class="animate-spin" /> Enregistrer</Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  </div>
</template>

<style scoped>
.fiche-colonnes {
  display: grid;
  grid-template-columns: auto minmax(0, 1fr) auto;
  align-items: center;
  gap: 0.875rem;
  padding-inline: 1rem;
}

/* Même seuil que « @4xl/page » : en colonnes */
@container page (min-width: 56rem) {
  .fiche-colonnes {
    grid-template-columns: auto minmax(0, 1.1fr) 7rem 5.5rem minmax(0, 1fr) 6.5rem;
    gap: 1.25rem;
  }
}
</style>
