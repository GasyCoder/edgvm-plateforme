<script setup lang="ts" generic="T extends string">
import type { Component } from 'vue'

/**
 * Onglets soulignés en tête d'une carte, chacun avec son compteur (pages Évaluations et Séances).
 * Les onglets de « attention » montrent leur compteur en jaune quand il reste quelque chose à faire.
 * Sur téléphone la barre défile et l'onglet actif reste visible.
 */
const props = defineProps<{ options: ReadonlyArray<{ valeur: T, libelle: string, icone?: Component, sansCompteur?: boolean }>, compteurs?: Partial<Record<string, number>>, libelle: string, attention?: readonly string[] }>()
const classeCompteur = (valeur: T) => props.attention?.includes(valeur) && props.compteurs?.[valeur]
  ? 'bg-sun-100 text-sun-800'
  : modele.value === valeur ? 'bg-brand-100 text-brand-800' : 'bg-gray-100 text-slate-500'
const modele = defineModel<T>({ required: true })

const barre = ref<HTMLElement | null>(null)
const montrerActif = () => barre.value?.querySelector<HTMLElement>('[aria-selected="true"]')?.scrollIntoView({ block: 'nearest', inline: 'nearest' })
onMounted(montrerActif)
watch([modele, () => props.compteurs], () => nextTick(montrerActif))

function touche(evenement: KeyboardEvent) {
  const pas = evenement.key === 'ArrowRight' ? 1 : evenement.key === 'ArrowLeft' ? -1 : 0
  if (!pas) return
  evenement.preventDefault()
  const index = Math.max(0, props.options.findIndex(o => o.valeur === modele.value))
  const suivant = (index + pas + props.options.length) % props.options.length
  modele.value = props.options[suivant]!.valeur
  nextTick(() => barre.value?.querySelectorAll<HTMLElement>('[role=tab]')[suivant]?.focus())
}
</script>

<template>
  <div ref="barre" class="flex overflow-x-auto overflow-y-hidden border-b border-gray-200 px-1 [scrollbar-width:none] sm:px-2 [&::-webkit-scrollbar]:hidden" role="tablist" :aria-label="libelle" @keydown="touche">
    <button
      v-for="o in options"
      :key="o.valeur"
      type="button"
      role="tab"
      class="-mb-px flex flex-none items-center gap-2 border-b-2 px-3 py-3 text-sm font-medium outline-none transition-colors focus-visible:bg-brand-50"
      :class="modele === o.valeur ? 'border-brand-700 text-brand-800' : 'border-transparent text-slate-500 hover:text-slate-800'"
      :aria-selected="modele === o.valeur"
      :tabindex="modele === o.valeur ? 0 : -1"
      @click="modele = o.valeur"
    >
      <component :is="o.icone" v-if="o.icone" class="size-[1.15rem] flex-none" :stroke-width="1.9" aria-hidden="true" />
      {{ o.libelle }}
      <span v-if="compteurs && !o.sansCompteur" class="min-w-5 rounded-full px-1.5 text-center text-xs tabular-nums" :class="classeCompteur(o.valeur)">{{ compteurs[o.valeur] ?? 0 }}</span>
    </button>
  </div>
</template>
