<script setup lang="ts">
import { CheckCheck, ClipboardPen, FileText, FolderOpen, GraduationCap, Pencil, Search, TriangleAlert } from '@lucide/vue'
import { useDebounceFn } from '@vueuse/core'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import type { Pagine, SoutenanceEvaluation } from '~/types'

/** Évaluations, public « Soutenances » : thèses soutenues dont la mention est à saisir d'après le PV du jury, puis évaluées. */
const emit = defineEmits<{ change: [] }>()
const route = useRoute()
const router = useRouter()
const api = useApi()

const ONGLETS = [
  { valeur: 'a_evaluer', libelle: 'À évaluer', icone: ClipboardPen },
  { valeur: 'evaluees', libelle: 'Évaluées', icone: CheckCheck },
] as const
const suivi = computed<'a_evaluer' | 'evaluees'>({ get: () => route.query.suivi === 'evaluees' ? 'evaluees' : 'a_evaluer', set: (v) => { recherche.value = ''; changer({ suivi: v === 'evaluees' ? v : undefined, recherche: undefined }) } })
const terme = computed(() => (route.query.recherche as string) || '')
const recherche = ref(terme.value)
watch(recherche, useDebounceFn((v: string) => changer({ recherche: v.trim() || undefined }), 350))
function changer(valeurs: Record<string, string | undefined>) {
  const query: Record<string, unknown> = { ...route.query, page: undefined, ...valeurs }
  router.replace({ query: Object.fromEntries(Object.entries(query).filter(([, v]) => v).map(([k, v]) => [k, String(v)])) })
}

const cle = computed(() => JSON.stringify([suivi.value, terme.value, route.query.page]))
const { data, status, refresh } = useDonnees('evaluations-soutenances', () => api<Pagine<SoutenanceEvaluation> & { compteurs: Record<string, number> }>('/api/evaluations/soutenances', {
  query: { suivi: suivi.value, recherche: terme.value || undefined, page: route.query.page },
}), { watch: [cle] })
/* Colonnes du tableau quand la carte est assez large (sinon chaque ligne devient une fiche) */
const COLONNES = '@4xl/liste:grid-cols-[minmax(0,1.1fr)_minmax(0,1.5fr)_minmax(0,1.2fr)_auto]'

const dialogue = ref(false)
const choisie = ref<SoutenanceEvaluation | null>(null)
function ouvrir(s: SoutenanceEvaluation) {
  choisie.value = s
  dialogue.value = true
}
function apres() {
  refresh()
  emit('change')
}
</script>

<template>
  <div>
    <section class="carte-app @container/liste overflow-hidden">
      <OngletsCompteurs v-model="suivi" :options="ONGLETS" :compteurs="data?.compteurs" libelle="Soutenances" />

      <div class="border-b border-gray-200 px-4 py-3 sm:px-5">
        <div class="relative xl:max-w-xs">
          <Search class="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" aria-hidden="true" />
          <Input v-model="recherche" type="search" placeholder="Nom ou matricule" class="pl-9" aria-label="Rechercher une soutenance" />
        </div>
      </div>

      <!-- Tableau : une ligne par soutenance, en fiche quand la place manque -->
      <div v-if="data?.data.length" :class="status === 'pending' ? 'opacity-60' : ''">
        <div class="bandeau-app grid gap-x-5 px-4 sm:px-5" :class="COLONNES">
          <span>{{ data.meta.total }} soutenance{{ data.meta.total > 1 ? 's' : '' }}</span>
          <span class="hidden @4xl/liste:block">Thèse</span>
          <span class="hidden @4xl/liste:block">Résultat</span>
          <span class="hidden @4xl/liste:block" />
        </div>
        <ul>
          <li
            v-for="s in data.data"
            :key="s.id"
            class="grid gap-y-1.5 border-gray-200 px-4 py-3.5 not-last:border-b sm:px-5 @4xl/liste:items-center @4xl/liste:gap-x-5"
            :class="[COLONNES, s.jury ? '' : 'bord-gauche etat-attention']"
          >
            <div class="min-w-0">
              <NuxtLink :to="`/doctorants/${s.doctorant.id}`" class="font-semibold text-slate-800 hover:text-brand-700 hover:underline">{{ s.doctorant.nom_complet }}</NuxtLink>
              <p class="text-xs text-slate-500">{{ [s.doctorant.equipe, s.doctorant.matricule].filter(Boolean).join(' · ') }}</p>
            </div>
            <div class="min-w-0 text-sm">
              <p class="text-slate-700">Soutenue le {{ formaterDate(s.date) }} à {{ s.heure }}<span v-if="s.lieu" class="text-slate-500">, {{ s.lieu }}</span></p>
              <p v-if="s.titre" class="line-clamp-2 text-xs text-slate-500" :title="s.titre">{{ s.titre }}</p>
            </div>
            <div class="min-w-0">
              <p v-if="s.mention_libelle"><span class="rounded bg-leaf-50 px-2 py-0.5 text-xs font-semibold text-leaf-600">Mention {{ s.mention_libelle.toLowerCase() }}</span></p>
              <p v-else class="text-xs text-slate-400">Pas encore saisi</p>
              <p v-if="s.observation" class="mt-1 line-clamp-2 whitespace-pre-line text-xs text-slate-600" :title="s.observation">{{ s.observation }}</p>
              <p v-if="!s.jury" class="mt-1 flex items-center gap-1.5 text-xs font-medium text-sun-800"><TriangleAlert class="size-3.5 flex-none" aria-hidden="true" /> Jury non enregistré dans la séance</p>
            </div>
            <div class="flex flex-wrap items-center gap-1 @4xl/liste:justify-end">
              <Button v-if="s.pv" variant="ghost" size="sm" class="text-slate-600" as-child><a :href="s.pv.url" target="_blank" rel="noopener"><FileText /> PV signé</a></Button>
              <Button variant="ghost" size="icon-sm" class="text-slate-500" as-child><NuxtLink :to="`/doctorants/${s.doctorant.id}`" :aria-label="`Dossier de ${s.doctorant.nom_complet}`" title="Dossier"><FolderOpen /></NuxtLink></Button>
              <Button size="sm" :variant="s.mention ? 'outline' : 'default'" @click="ouvrir(s)"><component :is="s.mention ? Pencil : ClipboardPen" /> {{ s.mention ? 'Modifier' : 'Saisir le résultat' }}</Button>
            </div>
          </li>
        </ul>
      </div>
      <EtatVide
        v-else-if="data"
        :icone="terme ? Search : GraduationCap"
        :titre="terme ? 'Aucune soutenance trouvée' : suivi === 'evaluees' ? 'Aucune soutenance évaluée' : 'Aucune soutenance à évaluer'"
        :texte="terme ? 'Essayez un autre nom.' : suivi === 'evaluees' ? undefined : 'Une soutenance apparaît ici à partir du jour où elle a lieu.'"
        class="rounded-none border-none"
      />
      <div v-else class="divide-y divide-gray-200" aria-busy="true">
        <div v-for="n in 3" :key="n" class="flex items-center gap-3 px-4 py-4 sm:px-5">
          <div class="grid flex-1 gap-2">
            <div class="h-4 w-56 max-w-full animate-pulse rounded bg-gray-200" />
            <div class="h-3 w-72 max-w-full animate-pulse rounded bg-gray-100" />
          </div>
          <div class="hidden h-8 w-32 animate-pulse rounded bg-gray-100 sm:block" />
        </div>
      </div>
    </section>

    <PaginationSimple v-if="data" :meta="data.meta" @page="p => changer({ page: String(p) })" />
    <DialogueResultatSoutenance v-model:open="dialogue" :soutenance="choisie" @enregistre="apres" />
  </div>
</template>
