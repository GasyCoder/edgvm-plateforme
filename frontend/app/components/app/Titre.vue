<script setup lang="ts">
import type { NomIcone } from './Icone.vue'

/** Titre d'une page de l'espace doctorant : retour, icône du menu, titre et une phrase ; « action » : bouton à droite. */
defineProps<{ icone: NomIcone, titre: string, texte?: string }>()
</script>

<template>
  <div class="mb-5 flex items-center gap-3 sm:mb-6 sm:gap-4">
    <AppRetour court />
    <AppIcone :nom="icone" class="size-11 max-[359px]:hidden sm:size-12" />
    <div class="min-w-0 flex-1">
      <h1 class="text-xl font-semibold leading-tight text-slate-800 sm:text-2xl">{{ titre }}</h1>
      <p v-if="texte" class="mt-0.5 text-[0.82rem] leading-snug text-slate-500 sm:text-sm">{{ texte }}</p>
    </div>
    <slot name="action" />
  </div>
</template>
