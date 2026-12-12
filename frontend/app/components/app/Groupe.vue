<script setup lang="ts">
/** Groupe de lignes arrondi, comme les listes d'une application : titre au dessus, note au dessous. */
defineProps<{ titre?: string, note?: string }>()
</script>

<template>
  <section>
    <div v-if="titre || $slots.action" class="mb-2 flex min-h-6 items-end justify-between gap-3 px-4">
      <h2 v-if="titre" class="text-[0.95rem] font-bold text-slate-700">{{ titre }}</h2>
      <slot name="action" />
    </div>
    <div class="carte-app groupe-app overflow-hidden"><slot /></div>
    <p v-if="note || $slots.note" class="mt-2 px-4 text-xs leading-relaxed text-slate-500"><slot name="note">{{ note }}</slot></p>
  </section>
</template>
