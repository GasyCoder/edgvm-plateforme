<script setup lang="ts">
import { ArrowLeft } from '@lucide/vue'
import type { Doctorant } from '~/types'

definePageMeta({ roles: ['super_admin', 'membre_ead'] })
const route = useRoute()
/* Dossier chargé par la fiche : une fois admis, le dossier passe sous « Doctorants ». */
const { data: doctorant } = useNuxtData<Doctorant>(`doctorant-${route.params.id}`)
watch(doctorant, (d) => {
  if (d && !d.est_candidat) navigateTo({ path: cheminDossier(d), query: route.query }, { replace: true })
}, { immediate: true })
</script>

<template>
  <div>
    <NuxtLink to="/candidats" class="mb-4 inline-flex items-center gap-1.5 text-sm text-muted-foreground hover:text-foreground">
      <ArrowLeft class="size-4" /> Candidats
    </NuxtLink>
    <FicheDoctorant :id="String(route.params.id)" :key="String(route.params.id)" />
  </div>
</template>
