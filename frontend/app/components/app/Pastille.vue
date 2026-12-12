<script setup lang="ts">
import type { Component } from 'vue'

/** Icône de ligne, à plat. Grise par défaut : la couleur est réservée à un état (à venir, réglé, à surveiller, en retard). */
export type Teinte = 'neutre' | 'marque' | 'positif' | 'attention' | 'alerte'
withDefaults(defineProps<{ icone: Component, teinte?: Teinte }>(), { teinte: 'neutre' })

const COULEURS: Record<Teinte, string> = {
  neutre: 'text-slate-500',
  marque: 'text-brand-700',
  positif: 'text-leaf-600',
  attention: 'text-sun-700',
  alerte: 'text-destructive',
}
</script>

<template>
  <span class="flex size-6 flex-none items-center justify-center" :class="COULEURS[teinte]" aria-hidden="true">
    <component :is="icone" class="size-[1.35rem]" :stroke-width="1.9" />
  </span>
</template>
