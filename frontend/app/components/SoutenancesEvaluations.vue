<script setup lang="ts">
import { CheckCheck, ClipboardPen, FileText, FolderOpen, GraduationCap, Pencil, Search } from '@lucide/vue'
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
]
const suivi = computed({ get: () => route.query.suivi === 'evaluees' ? 'evaluees' : 'a_evaluer', set: v => changer({ suivi: v === 'evaluees' ? v : undefined }) })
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
const onglets = computed(() => ONGLETS.map(o => ({ ...o, libelle: data.value ? `${o.libelle} (${data.value.compteurs[o.valeur] ?? 0})` : o.libelle })))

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
    <AppSegments v-model="suivi" :options="onglets" libelle="Soutenances" class="sans-barre mb-4 overflow-x-auto overflow-y-hidden" />

    <div class="-mx-3 border-y border-gray-300 bg-white sm:mx-0 sm:rounded-md sm:border-x">
      <div class="border-b p-4 sm:p-5">
        <div class="relative sm:max-w-xs">
          <Search class="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" aria-hidden="true" />
          <Input v-model="recherche" type="search" placeholder="Nom ou matricule" class="pl-9" aria-label="Rechercher une soutenance" />
        </div>
      </div>

      <ul v-if="data?.data.length" class="divide-y" :class="status === 'pending' ? 'opacity-60' : ''">
        <li v-for="s in data.data" :key="s.id" class="grid gap-x-6 gap-y-3 px-4 py-4 sm:px-6 lg:grid-cols-[minmax(0,1fr)_auto]">
          <div class="min-w-0">
            <p class="flex flex-wrap items-baseline gap-x-2">
              <NuxtLink :to="`/doctorants/${s.doctorant.id}`" class="font-semibold text-slate-800 hover:text-brand-700 hover:underline">{{ s.doctorant.nom_complet }}</NuxtLink>
              <span class="text-xs text-slate-500">{{ [s.doctorant.equipe, s.doctorant.matricule].filter(Boolean).join(', ') }}</span>
            </p>
            <p class="mt-1 text-sm text-slate-600">Soutenue le {{ formaterDate(s.date) }} à {{ s.heure }}{{ s.lieu ? `, ${s.lieu}` : '' }}</p>
            <p v-if="s.titre" class="mt-1 line-clamp-2 text-sm text-slate-500" :title="s.titre">{{ s.titre }}</p>
            <p v-if="s.mention_libelle" class="mt-2"><span class="rounded bg-leaf-50 px-2 py-0.5 text-xs font-semibold text-leaf-600">Mention {{ s.mention_libelle.toLowerCase() }}</span></p>
            <p v-if="s.observation" class="mt-2 whitespace-pre-line text-sm text-slate-600">{{ s.observation }}</p>
            <p v-if="!s.jury" class="mt-2 text-xs text-sun-800">Jury non enregistré dans la séance.</p>
          </div>
          <div class="flex flex-wrap items-center gap-2 lg:justify-end">
            <Button v-if="s.pv" variant="ghost" size="sm" class="text-slate-600" as-child><a :href="s.pv.url" target="_blank" rel="noopener"><FileText /> PV signé</a></Button>
            <Button variant="ghost" size="icon-sm" class="text-slate-500" as-child><NuxtLink :to="`/doctorants/${s.doctorant.id}`" :aria-label="`Dossier de ${s.doctorant.nom_complet}`" title="Dossier"><FolderOpen /></NuxtLink></Button>
            <Button size="sm" :variant="s.mention ? 'outline' : 'default'" @click="ouvrir(s)"><component :is="s.mention ? Pencil : ClipboardPen" /> {{ s.mention ? 'Modifier' : 'Saisir le résultat' }}</Button>
          </div>
        </li>
      </ul>
      <EtatVide
        v-else-if="data"
        :icone="GraduationCap"
        :titre="terme ? 'Aucune soutenance trouvée' : suivi === 'evaluees' ? 'Aucune soutenance évaluée' : 'Aucune soutenance à évaluer'"
        :texte="terme ? 'Essayez un autre nom.' : suivi === 'evaluees' ? undefined : 'Une soutenance apparaît ici à partir du jour où elle a lieu.'"
        class="border-none"
      />
      <div v-else class="divide-y" aria-busy="true">
        <div v-for="n in 3" :key="n" class="grid gap-2 px-4 py-5 sm:px-6"><div class="h-4 w-56 animate-pulse rounded bg-gray-200" /><div class="h-3 w-72 max-w-full animate-pulse rounded bg-gray-100" /></div>
      </div>
    </div>

    <PaginationSimple v-if="data" :meta="data.meta" @page="p => changer({ page: String(p) })" />
    <DialogueResultatSoutenance v-model:open="dialogue" :soutenance="choisie" @enregistre="apres" />
  </div>
</template>
