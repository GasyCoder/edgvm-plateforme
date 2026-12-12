<script setup lang="ts">
import type { Component } from 'vue'

/** Groupe de lignes arrondi, comme les listes d'une application : titre (avec son icône) au dessus, note au dessous. */
defineProps<{ titre?: string, icone?: Component, note?: string }>()
</script>

<template>
  <section>
    <div v-if="titre || $slots.action" class="mb-2 flex min-h-6 items-end justify-between gap-3 px-4">
      <h2 v-if="titre" class="flex items-center gap-2 text-sm font-semibold text-slate-600"><component :is="icone" v-if="icone" class="size-[1.1rem] flex-none text-brand-600" :stroke-width="1.9" aria-hidden="true" />{{ titre }}</h2>
      <slot name="action" />
    </div>
    <div class="carte-app groupe-app overflow-hidden"><slot /></div>
    <p v-if="note || $slots.note" class="mt-2 px-4 text-xs leading-relaxed text-slate-500"><slot name="note">{{ note }}</slot></p>
  </section>
</template>
