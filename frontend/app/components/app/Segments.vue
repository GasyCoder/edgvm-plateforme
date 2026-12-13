<script setup lang="ts" generic="T extends string">
import type { Component } from 'vue'

/** Onglets soulignés d'une page, ou boutons accolés pour un réglage (« boutons »), avec une icône au trait (au dessus du texte sur téléphone). Flèches du clavier prises en charge. */
const props = defineProps<{ options: Array<{ valeur: T, libelle: string, icone?: Component }>, libelle: string, boutons?: boolean }>()
const modele = defineModel<T>({ required: true })
const index = computed(() => Math.max(0, props.options.findIndex(o => o.valeur === modele.value)))

function touche(evenement: KeyboardEvent) {
  const pas = evenement.key === 'ArrowRight' ? 1 : evenement.key === 'ArrowLeft' ? -1 : 0
  if (!pas) return
  evenement.preventDefault()
  const suivant = (index.value + pas + props.options.length) % props.options.length
  modele.value = props.options[suivant]!.valeur
  ;(evenement.currentTarget as HTMLElement).querySelectorAll<HTMLElement>('[role=radio]')[suivant]?.focus()
}
</script>

<template>
  <div
    role="radiogroup"
    :aria-label="libelle"
    class="flex"
    :class="boutons ? 'divide-x divide-gray-300 overflow-hidden rounded-full border border-gray-300' : 'border-b border-gray-200'"
    @keydown="touche"
  >
    <button
      v-for="option in options"
      :key="option.valeur"
      type="button"
      role="radio"
      :aria-checked="modele === option.valeur"
      :tabindex="modele === option.valeur ? 0 : -1"
      class="inline-flex items-center justify-center whitespace-nowrap text-sm font-medium outline-none transition-colors focus-visible:bg-brand-50"
      :class="[
        boutons ? 'min-h-10 flex-1 gap-1.5 px-3' : '-mb-px min-h-12 flex-auto flex-col gap-1 border-b-2 px-1.5 py-2 max-[359px]:text-[0.8rem] sm:flex-none sm:flex-row sm:gap-2 sm:px-5 sm:py-0',
        modele === option.valeur
          ? (boutons ? 'bg-brand-100 text-brand-900' : 'border-brand-700 text-brand-800')
          : (boutons ? 'text-slate-600 hover:bg-gray-50' : 'border-transparent text-slate-500 hover:bg-gray-50 hover:text-slate-700'),
      ]"
      @click="modele = option.valeur"
    >
      <component :is="option.icone" v-if="option.icone" class="shrink-0" :class="boutons ? 'size-4 max-[379px]:hidden' : 'size-[1.15rem]'" :stroke-width="1.9" aria-hidden="true" />
      {{ option.libelle }}
    </button>
  </div>
</template>
