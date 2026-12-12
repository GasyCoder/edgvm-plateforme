<script setup lang="ts">
import type { NomIcone } from './Icone.vue'

/** Rien à afficher : la grande icône de la page et une phrase. */
defineProps<{ icone: NomIcone, titre: string, texte?: string }>()
</script>

<template>
  <div class="carte-app flex flex-col items-center gap-1 px-6 py-12 text-center">
    <AppIcone :nom="icone" class="mb-3 size-16 opacity-90" />
    <p class="text-base font-bold text-slate-800">{{ titre }}</p>
    <p v-if="texte" class="max-w-sm text-sm text-slate-500">{{ texte }}</p>
    <slot />
  </div>
</template>
