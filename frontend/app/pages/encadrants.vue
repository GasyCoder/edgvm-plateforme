<script setup lang="ts">
import { ChevronDown, CircleAlert, CircleCheck, FileSpreadsheet, FileText, GraduationCap, Loader2, Search, Settings2, UserRoundCheck, UsersRound, X } from '@lucide/vue'
import { useDebounceFn } from '@vueuse/core'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'

/**
 * Directeurs de thèse : doctorants actifs qu'ils dirigent (par niveau), co-directions et co-encadrements,
 * comparés à la limite de l'École. Dit qui peut encore accueillir de nouveaux candidats.
 */
definePageMeta({ roles: ['super_admin'] })
useHead({ title: 'Directeurs de thèse' })

type Etat = 'atteint' | 'proche' | 'disponible'
interface Encadre { uuid: string, nom: string, niveau: string, role: 'directeur' | 'co_directeur' | 'co_encadrant' }
interface Encadrant {
  cle: string
  nom: string
  equipe: string | null
  niveaux: Record<'D1' | 'D2' | 'D3' | 'Dérogation' | 'Autre', number>
  direction: number
  co_direction: number
  co_encadrement: number
  candidats: number
  charge: number
  limite: number
  places: number
  etat: Etat
  doctorants: Encadre[]
}
interface Reponse { data: Encadrant[], meta: { limite: number, co_direction: number, sans_directeur: number, compteurs: Record<'tous' | Etat, number> } }

const api = useApi()
const { data: reponse, refresh } = useDonnees('encadrements', () => api<Reponse>('/api/encadrements'))

const route = useRoute()
const router = useRouter()
type Onglet = 'tous' | Etat
const ONGLETS = [
  { valeur: 'tous', libelle: 'Tous les directeurs', icone: UsersRound },
  { valeur: 'atteint', libelle: 'Limite atteinte', icone: CircleAlert },
  { valeur: 'proche', libelle: 'Proches de la limite', icone: CircleAlert },
  { valeur: 'disponible', libelle: 'Places disponibles', icone: CircleCheck },
] as const
const onglet = computed<Onglet>({
  get: () => (['atteint', 'proche', 'disponible'] as string[]).includes(route.query.etat as string) ? route.query.etat as Etat : 'tous',
  set: valeur => router.replace({ query: { ...route.query, etat: valeur === 'tous' ? undefined : valeur } }),
})
const recherche = ref((route.query.recherche as string) || '')
watch(recherche, useDebounceFn((terme: string) => router.replace({ query: { ...route.query, recherche: terme.trim() || undefined } }), 250))
const sansAccents = (texte: string) => texte.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase()

const liste = computed(() => {
  const terme = sansAccents(((route.query.recherche as string) || '').trim())
  return (reponse.value?.data ?? [])
    .filter(e => onglet.value === 'tous' || e.etat === onglet.value)
    .filter(e => !terme || sansAccents([e.nom, e.equipe, ...e.doctorants.map(d => d.nom)].filter(Boolean).join(' ')).includes(terme))
})
/** Adresse d'export : garde l'onglet et la recherche affichés. */
function adresseExport(format: 'pdf' | 'xlsx'): string {
  const parametres = new URLSearchParams()
  if (onglet.value !== 'tous') {
    parametres.set('etat', onglet.value)
  }
  const terme = ((route.query.recherche as string) || '').trim()
  if (terme) {
    parametres.set('recherche', terme)
  }
  const suite = parametres.toString()
  return `/telechargements/directeurs-de-these.${format}${suite ? `?${suite}` : ''}`
}

const filtresActifs = computed(() => Boolean(route.query.recherche) || onglet.value !== 'tous')
function effacer() {
  recherche.value = ''
  router.replace({ query: {} })
}

const ouverts = ref<string[]>([])
const basculer = (cle: string) => { ouverts.value = ouverts.value.includes(cle) ? ouverts.value.filter(c => c !== cle) : [...ouverts.value, cle] }

const nombre = (valeur: number) => String(valeur).replace('.', ',')
const ETATS: Record<Etat, { libelle: (e: Encadrant) => string, classe: string, bord: string }> = {
  atteint: { libelle: e => e.charge > e.limite ? `Dépassé de ${nombre(Math.round((e.charge - e.limite) * 10) / 10)}` : 'Déjà atteint', classe: 'bg-red-50 text-red-700', bord: 'bord-gauche etat-alerte' },
  proche: { libelle: e => `Plus que ${nombre(e.places)} place${e.places > 1 ? 's' : ''}`, classe: 'bg-sun-100 text-sun-800', bord: 'bord-gauche etat-attention' },
  disponible: { libelle: e => `${nombre(e.places)} places`, classe: 'bg-brand-50 text-brand-800', bord: '' },
}
const ROLES: Record<Encadre['role'], string> = { directeur: 'Direction', co_directeur: 'Co-direction', co_encadrant: 'Co-encadrement' }
const jauge = (e: Encadrant) => `${Math.min(100, (e.charge / e.limite) * 100)}%`

/* Réglage : limite par directeur et poids d'une co-direction */
const dialogueReglage = ref(false)
const reglage = reactive({ limite: 12, co_direction: 0 })
const envoi = ref(false)
const POIDS = [{ valeur: 0, libelle: 'Ne compte pas' }, { valeur: 0.5, libelle: 'Compte pour moitié' }, { valeur: 1, libelle: 'Compte en entier' }]
function ouvrirReglage() {
  reglage.limite = reponse.value?.meta.limite ?? 12
  reglage.co_direction = reponse.value?.meta.co_direction ?? 0
  dialogueReglage.value = true
}
async function enregistrerReglage() {
  envoi.value = true
  try {
    const r = await api<{ message: string }>('/api/encadrements/reglages', { method: 'PUT', body: { ...reglage } })
    toast.success(r.message)
    dialogueReglage.value = false
    await refresh()
  }
  catch (e) {
    toast.error(messageErreur(e))
  }
  finally {
    envoi.value = false
  }
}

const COLONNES = '@5xl/liste:grid-cols-[minmax(0,2.2fr)_repeat(4,minmax(0,0.45fr))_minmax(0,1.3fr)_minmax(0,0.7fr)_minmax(0,0.7fr)_minmax(0,1fr)_1.5rem]'
</script>

<template>
  <div>
    <EnTetePage icone="membres" titre="Directeurs de thèse" description="Doctorants actifs de chaque directeur, comparés à la limite de l'École.">
      <template #actions>
        <Button variant="outline" class="bg-white" :title="`${reponse?.meta.limite ?? 12} doctorants au plus par directeur`" @click="ouvrirReglage"><Settings2 /> Limite : {{ reponse?.meta.limite ?? 12 }}</Button>
        <Button variant="outline" class="bg-white" as-child><a :href="adresseExport('pdf')" target="_blank" rel="noopener"><FileText /> PDF</a></Button>
        <Button variant="outline" class="bg-white" as-child><a :href="adresseExport('xlsx')"><FileSpreadsheet /> Excel</a></Button>
      </template>
    </EnTetePage>

    <section class="carte-app @container/liste overflow-hidden">
      <OngletsCompteurs v-model="onglet" :options="ONGLETS" :compteurs="reponse?.meta.compteurs" :attention="['atteint', 'proche']" libelle="Directeurs de thèse" />

      <div class="flex flex-wrap items-center gap-2 border-b border-gray-200 px-4 py-3 sm:px-5">
        <div class="relative min-w-0 flex-1 sm:max-w-xs">
          <Search class="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" aria-hidden="true" />
          <Input v-model="recherche" type="search" placeholder="Directeur, équipe ou doctorant" class="pl-9" aria-label="Rechercher un directeur" />
        </div>
        <Button v-if="filtresActifs" variant="ghost" class="text-slate-500" @click="effacer"><X /> Effacer</Button>
        <p v-if="reponse" class="ms-auto text-sm text-slate-500">
          {{ reponse.meta.co_direction ? `Une co-direction compte pour ${reponse.meta.co_direction === 1 ? '1' : 'moitié'}.` : 'Seule la direction compte dans la limite.' }}
          <NuxtLink v-if="reponse.meta.sans_directeur" to="/doctorants" class="ms-1 font-medium text-sun-800 hover:underline">{{ reponse.meta.sans_directeur }} doctorant{{ reponse.meta.sans_directeur > 1 ? 's' : '' }} sans directeur saisi</NuxtLink>
        </p>
      </div>

      <template v-if="liste.length">
        <div class="bandeau-app hidden gap-x-4 px-5 @5xl/liste:grid" :class="COLONNES">
          <span>Directeur de thèse</span>
          <span class="text-center">D1</span>
          <span class="text-center">D2</span>
          <span class="text-center">D3</span>
          <span class="text-center" title="Dérogation">Dérog.</span>
          <span>Direction / limite</span>
          <span class="text-center">Co-direction</span>
          <span class="text-center" title="Candidats qui proposent ce directeur">Candidats</span>
          <span>Nouveaux candidats</span>
          <span />
        </div>
        <ul>
          <li v-for="e in liste" :key="e.cle" class="border-gray-200 not-last:border-b" :class="ETATS[e.etat].bord">
            <button
              type="button"
              class="grid w-full grid-cols-[minmax(0,1fr)_auto] items-center gap-x-4 gap-y-2 px-4 py-3 text-start transition-colors hover:bg-gray-50/70 sm:px-5"
              :class="COLONNES"
              :aria-expanded="ouverts.includes(e.cle)"
              @click="basculer(e.cle)"
            >
              <span class="min-w-0">
                <span class="block font-semibold leading-snug text-slate-800">{{ e.nom }}</span>
                <span class="block text-xs text-slate-500">
                  <template v-if="e.equipe">{{ e.equipe }}<span class="@5xl/liste:hidden"> · </span></template>
                  <span class="@5xl/liste:hidden">D1 {{ e.niveaux.D1 }} · D2 {{ e.niveaux.D2 }} · D3 {{ e.niveaux.D3 }}<template v-if="e.niveaux['Dérogation']"> · Dérog. {{ e.niveaux['Dérogation'] }}</template><template v-if="e.co_direction"> · co-direction {{ e.co_direction }}</template><template v-if="e.candidats"> · {{ e.candidats }} candidat{{ e.candidats > 1 ? 's' : '' }}</template></span>
                </span>
              </span>
              <span v-for="n in (['D1', 'D2', 'D3', 'Dérogation'] as const)" :key="n" class="hidden text-center text-sm tabular-nums @5xl/liste:block" :class="e.niveaux[n] ? 'text-slate-700' : 'text-slate-300'">{{ e.niveaux[n] }}</span>
              <span class="col-span-2 grid gap-1 @5xl/liste:col-span-1">
                <span class="flex items-baseline justify-between text-sm"><span class="font-semibold tabular-nums text-slate-800">{{ nombre(e.charge) }} / {{ e.limite }}</span><span v-if="e.co_encadrement" class="text-xs text-slate-400">+ {{ e.co_encadrement }} co-encadr.</span></span>
                <span class="h-1.5 overflow-hidden rounded-full bg-gray-100" aria-hidden="true"><span class="block h-full rounded-full" :class="e.etat === 'atteint' ? 'bg-red-500' : e.etat === 'proche' ? 'bg-sun-400' : 'bg-brand-600'" :style="{ width: jauge(e) }" /></span>
              </span>
              <span class="hidden text-center text-sm tabular-nums @5xl/liste:block" :class="e.co_direction ? 'text-slate-700' : 'text-slate-300'">{{ e.co_direction }}</span>
              <span class="hidden text-center text-sm tabular-nums @5xl/liste:block" :class="e.candidats ? 'text-slate-700' : 'text-slate-300'">{{ e.candidats }}</span>
              <span class="col-start-2 row-start-1 @5xl/liste:col-start-auto @5xl/liste:row-start-auto"><span class="inline-flex rounded-full px-2 py-0.5 text-xs font-semibold" :class="ETATS[e.etat].classe">{{ ETATS[e.etat].libelle(e) }}</span></span>
              <ChevronDown class="hidden size-4 text-slate-400 transition-transform @5xl/liste:block" :class="ouverts.includes(e.cle) ? 'rotate-180' : ''" aria-hidden="true" />
            </button>
            <ul v-if="ouverts.includes(e.cle)" class="grid gap-x-6 border-t border-gray-100 bg-gray-50/60 px-4 py-2 sm:px-5 @3xl/liste:grid-cols-2 @6xl/liste:grid-cols-3">
              <li v-for="d in e.doctorants" :key="d.uuid + d.role" class="flex items-center gap-2 py-1 text-sm">
                <GraduationCap class="size-4 flex-none text-slate-400" aria-hidden="true" />
                <NuxtLink :to="`/doctorants/${d.uuid}`" class="min-w-0 flex-1 truncate text-slate-700 hover:text-brand-800 hover:underline">{{ d.nom }}</NuxtLink>
                <span class="flex-none text-xs text-slate-500">{{ d.niveau || 'à réinscrire' }}</span>
                <span v-if="d.role !== 'directeur'" class="flex-none rounded bg-white px-1.5 text-xs text-slate-500 ring-1 ring-gray-200">{{ ROLES[d.role] }}</span>
              </li>
            </ul>
          </li>
        </ul>
      </template>

      <EtatVide v-else-if="reponse && filtresActifs" :icone="Search" titre="Aucun directeur pour ces filtres" class="rounded-none border-none">
        <Button variant="outline" size="sm" class="mt-1" @click="effacer"><X /> Effacer les filtres</Button>
      </EtatVide>
      <EtatVide v-else-if="reponse" :icone="UserRoundCheck" titre="Aucun directeur de thèse saisi" texte="Le directeur se renseigne dans le dossier de chaque doctorant." class="rounded-none border-none" />
      <div v-else class="divide-y divide-gray-200" aria-busy="true">
        <div v-for="n in 8" :key="n" class="flex items-center gap-4 px-4 py-4 sm:px-5">
          <div class="grid flex-1 gap-2">
            <div class="h-4 w-64 max-w-full animate-pulse rounded bg-gray-200" />
            <div class="h-3 w-24 animate-pulse rounded bg-gray-100" />
          </div>
          <div class="hidden h-2 w-40 animate-pulse rounded-full bg-gray-100 sm:block" />
          <div class="h-5 w-20 animate-pulse rounded-full bg-gray-100" />
        </div>
      </div>
    </section>

    <Dialog v-model:open="dialogueReglage">
      <DialogContent class="sm:max-w-md">
        <DialogHeader>
          <DialogTitle>Limite par directeur de thèse</DialogTitle>
          <DialogDescription>Nombre de doctorants actifs qu'un directeur peut diriger en même temps, tous niveaux confondus.</DialogDescription>
        </DialogHeader>
        <form id="form-limite" class="grid gap-4" @submit.prevent="enregistrerReglage">
          <ChampFormulaire libelle="Limite" pour="limite-directeur" requis>
            <Input id="limite-directeur" v-model.number="reglage.limite" type="number" min="1" max="100" class="w-28" />
          </ChampFormulaire>
          <fieldset class="grid gap-2">
            <legend class="mb-1 text-sm font-medium text-slate-800">Une co-direction</legend>
            <div class="flex flex-wrap gap-1.5">
              <button
                v-for="p in POIDS"
                :key="p.valeur"
                type="button"
                class="rounded-md border px-3 py-1.5 text-sm font-medium transition-colors"
                :class="reglage.co_direction === p.valeur ? 'border-brand-600 bg-brand-50 text-brand-800' : 'border-gray-200 text-slate-600 hover:bg-gray-50'"
                :aria-pressed="reglage.co_direction === p.valeur"
                @click="reglage.co_direction = p.valeur"
              >
                {{ p.libelle }}
              </button>
            </div>
            <p class="text-xs text-slate-500">Le co-encadrement est seulement indiqué, il ne compte pas.</p>
          </fieldset>
        </form>
        <DialogFooter>
          <Button variant="outline" @click="dialogueReglage = false">Annuler</Button>
          <Button type="submit" form="form-limite" :disabled="envoi"><Loader2 v-if="envoi" class="animate-spin" /> Enregistrer</Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  </div>
</template>
