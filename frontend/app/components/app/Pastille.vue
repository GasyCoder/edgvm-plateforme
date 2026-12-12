<script setup lang="ts">
import type { Component } from 'vue'

/** Petite icône de ligne, comme dans les réglages d'un téléphone : pictogramme blanc sur un carré arrondi de couleur. */
export type Teinte = 'vert' | 'bleu' | 'orange' | 'rouge' | 'jaune' | 'gris' | 'turquoise' | 'brun'
withDefaults(defineProps<{ icone: Component, teinte?: Teinte }>(), { teinte: 'vert' })

const DEGRADES: Record<Teinte, string> = {
  vert: 'linear-gradient(180deg, #45b983, #1b7a52)',
  bleu: 'linear-gradient(180deg, #58a6f5, #1f63c4)',
  orange: 'linear-gradient(180deg, #ffac52, #e8701d)',
  rouge: 'linear-gradient(180deg, #ff7467, #d4332b)',
  jaune: 'linear-gradient(180deg, #f3cb45, #c99409)',
  gris: 'linear-gradient(180deg, #97a3af, #5d6976)',
  turquoise: 'linear-gradient(180deg, #45c3c9, #157f8b)',
  brun: 'linear-gradient(180deg, #bd8254, #7c4a26)',
}
</script>

<template>
  <span class="flex size-8 flex-none items-center justify-center rounded-[0.6rem] text-[#fff] shadow-[inset_0_1px_0_rgb(255_255_255/0.35),0_1px_2px_rgb(15_23_42/0.18)]" :style="{ backgroundImage: DEGRADES[teinte] }" aria-hidden="true">
    <component :is="icone" class="size-[1.1rem]" :stroke-width="2.2" />
  </span>
</template>
