<script setup lang="ts">
import type { DemandeDocument } from '~/types'

/** Avancement d'une demande de document : envoyée, prête, retirée (papier) ou envoyée, délivrée (PDF). « dates » : jour de chaque étape. */
const props = defineProps<{ demande: DemandeDocument, dates?: boolean }>()

const jour = new Intl.DateTimeFormat('fr-FR', { day: 'numeric', month: 'short' })
const etapes = computed(() => {
  const d = props.demande
  const envoyee = { libelle: 'Envoyée', faite: true, le: d.demandee_le }
  return d.format === 'papier'
    ? [envoyee, { libelle: 'Prête', faite: ['prete', 'remise'].includes(d.statut), le: d.prete_le }, { libelle: 'Retirée', faite: d.statut === 'remise', le: d.remise_le }]
    : [envoyee, { libelle: 'Délivrée', faite: d.statut === 'delivree', le: d.traitee_le }]
})
</script>

<template>
  <ol class="flex gap-1.5" :aria-label="`Avancement : ${demande.statut_libelle}`">
    <li v-for="e in etapes" :key="e.libelle" class="min-w-0 flex-1 border-t-[3px] pt-1 text-xs" :class="e.faite ? 'border-brand-600 font-medium text-brand-800' : 'border-gray-200 text-slate-500'">
      {{ e.libelle }}
      <span v-if="dates && e.faite && e.le" class="block font-normal text-slate-500">{{ jour.format(new Date(e.le)) }}</span>
    </li>
  </ol>
</template>
