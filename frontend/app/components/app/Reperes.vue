<script setup lang="ts">
import type { Component } from 'vue'

/** Bas d'une carte : repères côte à côte (équipe, date, lieu...) séparés par des filets, l'un sous l'autre quand la place manque. */
export interface Repere { libelle: string, valeur: string, detail?: string | null, icone: Component }
defineProps<{ reperes: Repere[] }>()
</script>

<template>
  <dl class="grid divide-gray-200 border-t border-gray-200 @max-3xl/page:divide-y @3xl/page:auto-cols-fr @3xl/page:grid-flow-col @3xl/page:divide-x">
    <div v-for="r in reperes" :key="r.libelle" class="flex min-w-0 gap-3 px-4 py-3.5 @3xl/page:px-6 @3xl/page:py-4">
      <component :is="r.icone" class="mt-0.5 size-5 flex-none text-slate-500" :stroke-width="1.8" aria-hidden="true" />
      <div class="min-w-0">
        <dt class="text-[0.85rem] text-slate-600">{{ r.libelle }}</dt>
        <dd class="mt-0.5 text-[0.95rem] font-semibold leading-snug text-slate-900">{{ r.valeur }}<span v-if="r.detail" class="mt-0.5 block text-[0.85rem] font-normal text-slate-600">{{ r.detail }}</span></dd>
      </div>
    </div>
  </dl>
</template>
