<script setup lang="ts">
import { CalendarDays, CircleUserRound, FileDown, FileStack, FolderOpen, Wallet } from '@lucide/vue'
import type { Component } from 'vue'

/**
 * Icône d'une page de l'espace doctorant : la même que dans le menu, à plat sur un rond clair.
 * « date » (AAAA-MM-JJ) : jour d'une séance, sur un feuillet de calendrier.
 */
export type NomIcone = 'dossier' | 'paiements' | 'seances' | 'actes' | 'documents' | 'compte'
const props = defineProps<{ nom: NomIcone, date?: string | null }>()

const ICONES: Record<NomIcone, Component> = { dossier: FolderOpen, paiements: Wallet, seances: CalendarDays, actes: FileStack, documents: FileDown, compte: CircleUserRound }

const jour = computed(() => props.date ? new Date(`${props.date}T00:00:00`) : null)
const mois = computed(() => jour.value?.toLocaleDateString('fr-FR', { month: 'short' }))
</script>

<template>
  <svg v-if="jour" viewBox="0 0 48 48" xmlns="http://www.w3.org/2000/svg" class="block flex-none" aria-hidden="true">
    <rect width="48" height="48" rx="10" class="fill-brand-50" />
    <text x="24" y="16" text-anchor="middle" font-size="10" font-weight="600" class="fill-brand-700">{{ mois }}</text>
    <text x="24" y="37" text-anchor="middle" font-size="20" font-weight="600" class="fill-slate-800">{{ jour.getDate() }}</text>
  </svg>
  <span v-else class="flex flex-none items-center justify-center rounded-full bg-brand-50 text-brand-700" aria-hidden="true">
    <component :is="ICONES[nom]" class="size-1/2" :stroke-width="1.9" />
  </span>
</template>
