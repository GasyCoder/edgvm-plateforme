<script setup lang="ts">
import { NuxtLink } from '#components'

/**
 * Répartition d'un tout en parts (situation des paiements, avis des PV) : une barre unique,
 * 2 px d'espace entre les parts, et une légende chiffrée qui nomme chaque part (jamais la couleur seule).
 */
export interface PartRepartition { cle: string, libelle: string, valeur: number, couleur: string, lien?: string }

const props = defineProps<{ parts: PartRepartition[], description: string }>()

const total = computed(() => props.parts.reduce((s, p) => s + p.valeur, 0))
const pourcent = (v: number) => total.value ? Math.round(v / total.value * 100) : 0
const visibles = computed(() => props.parts.filter(p => p.valeur > 0))
</script>

<template>
  <div class="grid gap-3">
    <div v-if="total" class="flex h-3 w-full gap-[2px]" role="img" :aria-label="`${description} : ${parts.map(p => `${p.libelle} ${p.valeur}`).join(', ')}.`">
      <span
        v-for="(p, i) in visibles" :key="p.cle"
        class="h-full"
        :class="[i === 0 ? 'rounded-s' : '', i === visibles.length - 1 ? 'rounded-e' : '']"
        :style="{ flexGrow: p.valeur, flexBasis: 0, background: p.couleur }"
        :title="`${p.libelle} : ${p.valeur} (${pourcent(p.valeur)} %)`"
      />
    </div>
    <div v-else class="h-3 w-full rounded bg-gray-100" />
    <ul class="grid gap-1.5 sm:grid-cols-2">
      <li v-for="p in parts" :key="p.cle">
        <component :is="p.lien ? NuxtLink : 'div'" :to="p.lien" class="flex items-center gap-2 rounded px-1 py-0.5 text-sm" :class="p.lien ? 'hover:bg-gray-50' : ''">
          <span class="size-2.5 flex-none rounded-sm" :style="{ background: p.couleur }" />
          <span class="min-w-0 flex-1 truncate text-slate-600">{{ p.libelle }}</span>
          <span class="font-semibold tabular-nums text-slate-800">{{ p.valeur }}</span>
          <span class="w-9 text-end text-xs tabular-nums text-slate-400">{{ pourcent(p.valeur) }} %</span>
        </component>
      </li>
    </ul>
  </div>
</template>
