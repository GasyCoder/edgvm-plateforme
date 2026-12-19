<script setup lang="ts">
import type { DocumentsNiveau } from '~/types'

/** Programme d'une séance dans « Documents » : à venir ou, dans les archives, terminée (icône pâle). */
defineProps<{ programme: DocumentsNiveau['programmes'][number] }>()
</script>

<template>
  <DoctorantDocumentLigne :titre="programme.titre" :url="programme.url" affichable>
    <template #icone><AppIcone nom="seances" :date="programme.date" class="size-11" :class="programme.passee ? 'opacity-60' : ''" /></template>
    <p v-if="programme.mon_heure" class="mt-0.5 font-semibold text-brand-800">Votre passage : {{ programme.mon_heure }}</p>
    <p v-else class="mt-0.5">{{ programme.type_libelle }}</p>
    <template #premiere>
      <p>{{ formaterJour(programme.date) }}</p>
      <p class="tabular-nums">{{ programme.heure_debut }} à {{ programme.heure_fin }}</p>
      <p>{{ programme.lieu || 'Lieu à préciser' }}</p>
    </template>
  </DoctorantDocumentLigne>
</template>
