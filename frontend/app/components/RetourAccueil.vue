<script setup lang="ts">
import { ChevronLeft } from '@lucide/vue'

/** Retour à l'accueil en tuiles, en haut des pages du doctorant (comme dans une application). */
const { estDoctorant } = useAuth()
const route = useRoute()
</script>

<template>
  <NuxtLink v-if="estDoctorant && route.path !== '/'" to="/" class="-ms-1.5 mb-2 inline-flex items-center gap-0.5 rounded-full py-1 pe-3 ps-1 text-sm font-semibold text-brand-700 hover:bg-brand-50">
    <ChevronLeft class="size-5" aria-hidden="true" /> Accueil
  </NuxtLink>
</template>
