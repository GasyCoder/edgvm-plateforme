<script setup lang="ts">
import { ChevronDown, FilePlus2, FileText, Printer, Search, UsersRound, X } from '@lucide/vue'
import { useDebounceFn } from '@vueuse/core'
import { toast } from 'vue-sonner'
import type { NomIcone } from '~/components/app/Icone.vue'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu'
import { Input } from '@/components/ui/input'
import { Skeleton } from '@/components/ui/skeleton'
import { Switch } from '@/components/ui/switch'
import type { LigneFicheInscription, Pagine } from '~/types'

/**
 * Fiches remplies avec les dossiers (fiche d'inscription, formulaires du comité de suivi) : un onglet par sorte, recherche, une fiche,
 * plusieurs cochées ou toute la liste, en PDF ou en Word (dessiné à l'ouverture, rien n'est enregistré), fiches vierges à remplir à la main et
 * « Proposée aux doctorants ». Le slot « ligne » ajoute une action sous ce qui manque au dossier.
 */
const props = defineProps<{
  icone: NomIcone
  titre: string
  description: string
  /** « fiches-inscription » : adresse de l'API et du PDF */
  adresse: string
  /** Filtre des onglets, dans l'adresse de la page et de l'API */
  filtre: string
  /** « vierge » : l'onglet donne cette fiche à remplir, en PDF et en Word, à la place d'une liste */
  onglets: ReadonlyArray<{ valeur: string, libelle: string, sansCompteur?: boolean, vierge?: { titre: string, texte: string, lien: string } }>
  /** Titre de la colonne de l'onglet */
  colonne: string
  vierges: ReadonlyArray<{ libelle: string, lien: string }>
  messages: { propose: string, retire: string, vide: string }
}>()

const api = useApi()
const route = useRoute()
const router = useRouter()

const onglet = computed({ get: () => (route.query[props.filtre] as string) || 'tous', set: v => changer({ [props.filtre]: v === 'tous' ? undefined : v }) })
const vierge = computed(() => props.onglets.find(o => o.valeur === onglet.value)?.vierge)
const terme = computed(() => (route.query.recherche as string) || '')
const recherche = ref(terme.value)
watch(recherche, useDebounceFn((valeur: string) => changer({ recherche: valeur.trim() || undefined }), 350))
function changer(valeurs: Record<string, string | undefined>) {
  router.replace({ query: { ...route.query, page: undefined, ...valeurs } })
}
const filtres = computed<Record<string, string | undefined>>(() => ({ [props.filtre]: onglet.value === 'tous' || vierge.value ? undefined : onglet.value, recherche: terme.value || undefined }))

type Reglages = { visible: boolean } & Record<string, unknown>
type Reponse = Pagine<LigneFicheInscription> & { compteurs: Record<string, number>, lot_max: number, reglages: Reglages }
const { data, status, refresh } = useDonnees(props.adresse, () => api<Reponse>(`/api/${props.adresse}`, {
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
    return { libelle: `Fiches ${i * taille + 1} à ${Math.min((i + 1) * taille, nombre.value)}`, lien: `/telechargements/${props.adresse}.pdf?${q}` }
  })
})
const libelleOuvrir = computed(() => cochees.value.length
  ? (nombre.value > 1 ? `Ouvrir les ${nombre.value} cochées` : 'Ouvrir la fiche cochée')
  : nombre.value > 1 ? `Ouvrir les ${nombre.value} fiches` : 'Ouvrir la fiche')

/* Réglages : ceux de la page (contenu de la fiche) passent par la même fonction */
async function regler(valeurs: Record<string, unknown>) {
  const reponse = await api<{ data: Reglages }>(`/api/${props.adresse}/reglages`, { method: 'PUT', body: valeurs })
  if (data.value) data.value = { ...data.value, reglages: reponse.data }
  refresh()
}
async function proposer(visible: boolean) {
  try {
    await regler({ visible })
    toast.success(visible ? props.messages.propose : props.messages.retire)
  }
  catch (e) {
    toast.error(messageErreur(e))
  }
}
defineExpose({ regler, actualiser: refresh, reglages: computed(() => data.value?.reglages) })
</script>

<template>
  <div class="@container/page">
    <EnTetePage :icone="icone" :titre="titre" :description="description">
      <template #actions>
        <slot name="actions" :pret="!!data" />
        <DropdownMenu>
          <DropdownMenuTrigger as-child><Button variant="outline" class="bg-white"><FilePlus2 /> Fiche vierge</Button></DropdownMenuTrigger>
          <DropdownMenuContent align="end" class="w-80">
            <div v-for="v in vierges" :key="v.lien" class="flex items-center gap-1">
              <DropdownMenuItem as-child class="min-w-0 flex-1"><a :href="v.lien" target="_blank" rel="noopener"><FileText /> {{ v.libelle }}</a></DropdownMenuItem>
              <DropdownMenuItem as-child><a :href="versionWord(v.lien)" :aria-label="`${v.libelle}, en Word`"><AppFichier nom="fiche.docx" class="!h-5 !w-4" /> Word</a></DropdownMenuItem>
            </div>
          </DropdownMenuContent>
        </DropdownMenu>
      </template>
    </EnTetePage>

    <section class="carte-app overflow-hidden" :aria-label="titre">
      <OngletsCompteurs v-model="onglet" :options="onglets" :compteurs="data?.compteurs" :libelle="colonne" />

      <div v-if="vierge" class="flex flex-col gap-4 p-4 @3xl/page:flex-row @3xl/page:items-center @3xl/page:p-6">
        <div class="min-w-0 flex-1">
          <h2 class="font-semibold text-slate-800">{{ vierge.titre }}</h2>
          <p class="mt-1 text-sm leading-relaxed text-slate-600">{{ vierge.texte }}</p>
        </div>
        <div class="flex flex-none gap-2">
          <Button class="@max-3xl/page:flex-1" as-child><a :href="versionWord(vierge.lien)"><AppFichier nom="fiche.docx" class="!h-5 !w-4" /> Télécharger en Word</a></Button>
          <Button variant="outline" class="bg-white @max-3xl/page:flex-1" as-child><a :href="vierge.lien" target="_blank" rel="noopener"><FileText /> Ouvrir le PDF</a></Button>
        </div>
      </div>

      <div v-if="!vierge" class="flex flex-col gap-3 border-b border-gray-200 p-4 @3xl/page:flex-row @3xl/page:items-center">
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
          <Button v-if="parties.length === 1" variant="outline" class="bg-white" as-child>
            <a :href="versionWord(parties[0]!.lien)" title="Télécharger en Word"><AppFichier nom="fiche.docx" class="!h-5 !w-4" /> Word</a>
          </Button>
          <DropdownMenu v-else-if="parties.length">
            <DropdownMenuTrigger as-child><Button variant="outline" class="bg-white"><AppFichier nom="fiche.docx" class="!h-5 !w-4" /> Word <ChevronDown /></Button></DropdownMenuTrigger>
            <DropdownMenuContent align="end" class="w-56">
              <DropdownMenuItem v-for="p in parties" :key="p.lien" as-child><a :href="versionWord(p.lien)"><FileText /> {{ p.libelle }}</a></DropdownMenuItem>
            </DropdownMenuContent>
          </DropdownMenu>
          <Button v-if="cochees.length" variant="ghost" size="icon" aria-label="Tout décocher" title="Tout décocher" @click="cochees = []"><X /></Button>
        </div>
      </div>

      <template v-if="vierge" />
      <template v-else-if="lignes.length">
        <div class="fiche-colonnes bandeau-app items-center">
          <Checkbox :model-value="pageCochee" aria-label="Cocher toute la page" @update:model-value="cocherPage" />
          <span>Doctorant</span><span class="@max-4xl/page:hidden">{{ colonne }}</span><span class="@max-4xl/page:hidden">Équipe</span><span class="@max-4xl/page:hidden">À écrire à la main</span><span />
        </div>
        <ul class="divide-y divide-gray-200" :class="status === 'pending' ? 'opacity-60' : ''">
          <li v-for="l in lignes" :key="l.id" class="fiche-colonnes py-3" :class="cochees.includes(l.id) ? 'bg-brand-50/50' : ''">
            <Checkbox :model-value="cochees.includes(l.id)" :aria-label="`Cocher ${l.nom_complet}`" @update:model-value="v => cocher(l.id, v)" />
            <div class="min-w-0">
              <NuxtLink :to="`/doctorants/${l.id}`" class="text-[0.95rem] font-medium leading-snug text-slate-800 hover:text-brand-700 hover:underline">{{ l.nom_complet }}</NuxtLink>
              <p class="text-[0.8rem] text-slate-500">{{ l.matricule }}<span class="@4xl/page:hidden">, {{ [l.formulaire, l.niveau, l.equipe].filter(Boolean).join(', ') }}</span></p>
              <p v-if="l.manques.length" class="mt-0.5 text-[0.8rem] leading-snug text-slate-600 @4xl/page:hidden">À écrire : {{ l.manques.join(', ') }}</p>
              <div class="@4xl/page:hidden"><slot name="ligne" :ligne="l" /></div>
            </div>
            <span class="flex items-center gap-2 @max-4xl/page:hidden">
              <span class="whitespace-nowrap rounded-md px-2 py-0.5 text-xs font-semibold" :class="l.formulaire || (l.niveau?.startsWith('D') && l.niveau.length === 2) ? 'bg-brand-50 text-brand-800' : 'bg-sun-100 text-sun-700'">{{ l.formulaire ?? l.niveau }}</span>
              <span v-if="l.formulaire" class="text-xs text-slate-500">{{ l.niveau }}</span>
            </span>
            <span class="text-sm text-slate-600 @max-4xl/page:hidden">{{ l.equipe }}</span>
            <div class="text-[0.85rem] leading-snug text-slate-600 @max-4xl/page:hidden"><p>{{ l.manques.length ? l.manques.join(', ') : 'Dossier complet' }}</p><slot name="ligne" :ligne="l" /></div>
            <div class="flex gap-1.5 justify-self-end @max-xl/page:flex-col">
              <Button variant="outline" size="sm" class="bg-white" as-child><a :href="l.url" target="_blank" rel="noopener" :aria-label="`Ouvrir la fiche de ${l.nom_complet}`"><FileText /> Ouvrir</a></Button>
              <Button variant="outline" size="sm" class="bg-white" as-child><a :href="versionWord(l.url)" :aria-label="`Télécharger en Word la fiche de ${l.nom_complet}`">Word</a></Button>
            </div>
          </li>
        </ul>
      </template>
      <div v-else-if="data" class="p-6">
        <EtatVide :icone="UsersRound" :titre="terme ? 'Aucun doctorant trouvé' : 'Aucun doctorant'" :texte="terme ? 'Essayez un autre nom, ou regardez dans les autres onglets.' : messages.vide" class="border-none" />
      </div>
      <div v-else aria-busy="true" class="divide-y divide-gray-200">
        <div v-for="n in 6" :key="n" class="flex items-center gap-4 px-4 py-4"><Skeleton class="size-4" /><div class="grid flex-1 gap-2"><Skeleton class="h-4 w-52 max-w-full" /><Skeleton class="h-3 w-28" /></div><Skeleton class="h-8 w-20" /></div>
      </div>
    </section>

    <PaginationSimple v-if="data && !vierge" :meta="data.meta" @page="p => router.replace({ query: { ...route.query, page: p > 1 ? String(p) : undefined } })" />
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
    grid-template-columns: auto minmax(0, 1.1fr) 9rem 5.5rem minmax(0, 1fr) 10.5rem;
    gap: 1.25rem;
  }
}
</style>
