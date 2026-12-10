<script setup lang="ts">
import { TriangleAlert } from '@lucide/vue'
import type { Anomalie, Pagine } from '~/types'

/**
 * Bloc « À vérifier » en tête de la fiche d'un doctorant (scolarité) : ses anomalies à traiter.
 * Rien ne s'affiche quand le dossier est en ordre.
 */
const props = defineProps<{ doctorantId: string }>()
const emit = defineEmits<{ change: [] }>()

const api = useApi()
const { data, refresh } = useAsyncData(
  () => `anomalies-dossier-${props.doctorantId}`,
  () => api<Pagine<Anomalie>>('/api/anomalies', { query: { doctorant: props.doctorantId, par_page: 50 } }),
  { lazy: true },
)

async function apresAction() {
  await refresh()
  emit('change')
}
</script>

<template>
  <section v-if="data?.data.length" class="rounded-lg border border-sun-300 bg-white" aria-labelledby="titre-anomalies-dossier">
    <h2 id="titre-anomalies-dossier" class="flex items-center gap-2 border-b border-sun-300 bg-sun-50 px-4 py-2.5 text-sm font-semibold text-sun-700 sm:px-5">
      <TriangleAlert class="size-4" aria-hidden="true" />
      À vérifier ({{ data.data.length }})
    </h2>
    <div class="px-4 sm:px-5">
      <ListeAnomalies :anomalies="data.data" dans-fiche @change="apresAction" />
    </div>
  </section>
</template>
