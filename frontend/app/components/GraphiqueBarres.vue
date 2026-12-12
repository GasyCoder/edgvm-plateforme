<script setup lang="ts">
import { NuxtLink } from '#components'

/**
 * Barres horizontales pour comparer des catégories (niveaux, équipes, statuts).
 * Chaque barre porte sa valeur écrite à côté ; une ligne peut mener à la liste filtrée.
 */
export interface ElementBarre { cle: string, libelle: string, detail?: string, valeur: number, couleur?: string, lien?: string }

const props = withDefaults(defineProps<{
  elements: ElementBarre[]
  formater?: (valeur: number) => string
  /** Afficher la part du total après la valeur */
  parts?: boolean
}>(), {
  formater: (v: number) => v.toLocaleString('fr-FR'),
  parts: false,
})

const max = computed(() => Math.max(...props.elements.map(e => e.valeur), 1))
const somme = computed(() => props.elements.reduce((s, e) => s + e.valeur, 0))
const part = (v: number) => somme.value ? Math.round(v / somme.value * 100) : 0
</script>

<template>
  <p v-if="!elements.length" class="text-sm text-slate-400">Aucune donnée pour le moment.</p>
  <!-- Une seule grille : la colonne des libellés prend la largeur du plus long, les barres restent alignées -->
  <ul v-else class="grid grid-cols-[max-content_1fr_auto] gap-x-3 gap-y-1">
    <li v-for="e in elements" :key="e.cle" class="col-span-3 grid grid-cols-subgrid">
      <component
        :is="e.lien ? NuxtLink : 'div'"
        :to="e.lien"
        class="col-span-3 grid grid-cols-subgrid items-center rounded px-1 py-1.5"
        :class="e.lien ? 'hover:bg-gray-50' : ''"
        :title="e.detail ? `${e.libelle} : ${e.detail}` : undefined"
      >
        <span class="max-w-[11rem] truncate text-sm font-medium text-slate-700 sm:max-w-none">{{ e.libelle }}</span>
        <span class="h-2.5 w-full rounded-e bg-gray-100">
          <span class="block h-full rounded-e transition-[width] duration-500" :style="{ width: `${(e.valeur / max) * 100}%`, minWidth: e.valeur ? '3px' : '0', background: e.couleur ?? '#267058' }" />
        </span>
        <span class="min-w-12 text-end text-sm tabular-nums">
          <span class="font-semibold text-slate-800">{{ formater(e.valeur) }}</span>
          <span v-if="parts" class="ms-1 text-xs text-slate-400">{{ part(e.valeur) }} %</span>
        </span>
      </component>
    </li>
  </ul>
</template>
