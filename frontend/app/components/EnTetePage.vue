<script setup lang="ts">
import type { NomIcone } from '~/components/app/Icone.vue'

/** En-tête de page : titre et phrase de contexte à gauche (avec l'icône réaliste de la page si « icone »), actions à droite. */
defineProps<{ titre: string, description?: string, icone?: NomIcone }>()
</script>

<template>
  <div class="mb-6 flex flex-col gap-4 sm:mb-7 sm:flex-row sm:items-end sm:justify-between">
    <div :class="icone ? 'flex min-w-0 items-center gap-4' : 'min-w-0'">
      <AppIcone v-if="icone" :nom="icone" class="size-12" />
      <div class="min-w-0">
        <slot name="avant" />
        <h1 class="text-2xl font-bold tracking-tight text-slate-700 sm:text-[1.75rem]">{{ titre }}</h1>
        <p v-if="description" class="mt-1 text-sm" :class="icone ? 'text-slate-500' : 'text-slate-400'">{{ description }}</p>
      </div>
    </div>
    <div v-if="$slots.actions" class="flex flex-wrap items-center gap-2 sm:gap-3">
      <slot name="actions" />
    </div>
  </div>
</template>
