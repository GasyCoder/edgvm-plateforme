<script setup lang="ts">
import type { NomIcone } from './Icone.vue'

/** Grand titre d'une page de l'espace doctorant, avec la même icône que sa carte de l'accueil. */
defineProps<{ icone: NomIcone, titre: string, texte?: string, date?: string | null }>()
</script>

<template>
  <div class="mb-5 flex items-center gap-4 px-1 sm:mb-6">
    <AppIcone :nom="icone" :date="date" class="size-14 sm:size-16" />
    <div class="min-w-0 flex-1">
      <h1 class="text-[1.65rem] font-extrabold leading-tight tracking-tight text-slate-800 sm:text-[2rem]">{{ titre }}</h1>
      <p v-if="texte" class="mt-0.5 text-sm leading-snug text-slate-500">{{ texte }}</p>
    </div>
  </div>
</template>
