<script setup lang="ts">
import type { Inscription } from '~/types'

/**
 * Niveau de l'année : D1, D2, D3 ou dérogation (avec alerte si la décision manque). Pas encore réinscrit : le dernier niveau connu.
 * « pas encore évalué » quand la liste dit qu'il n'a pas d'évaluation cette année (`evalue` faux), sinon « à réinscrire ».
 * Résultat d'évaluation pas encore envoyé : le niveau d'avant, « résultat en cours », jusqu'à l'envoi.
 */
withDefaults(defineProps<{ inscription?: Inscription | null, derniere?: Inscription | null, resultatEnCours?: boolean, evalue?: boolean }>(), { evalue: undefined })
</script>

<template>
  <span v-if="(!inscription || resultatEnCours) && derniere" class="inline-flex flex-wrap items-center gap-x-1.5 gap-y-0.5 text-xs" :title="resultatEnCours && inscription ? `Admis en ${inscription.niveau_aff} pour ${inscription.annee?.libelle ?? 'l\'année'}, résultat pas encore envoyé` : `Dernière inscription : ${derniere.annee?.libelle ?? ''}`">
    <span class="rounded-md px-2 py-0.5 font-semibold" :class="derniere.est_derogation ? 'bg-sun-100 text-sun-700' : 'bg-brand-50 text-brand-800'">{{ derniere.niveau_aff }}</span>
    <span class="whitespace-nowrap text-slate-500">{{ resultatEnCours ? 'résultat en cours' : evalue === false ? 'pas encore évalué' : 'à réinscrire' }}</span>
  </span>
  <span v-else-if="!inscription" class="inline-flex items-center rounded-md border border-dashed px-2 py-0.5 text-xs text-muted-foreground">Non inscrit</span>
  <span
    v-else
    class="inline-flex items-center gap-1 rounded-md px-2 py-0.5 text-xs font-semibold"
    :class="inscription.est_derogation ? 'bg-sun-100 text-sun-700' : 'bg-brand-50 text-brand-800'"
    :title="inscription.derogation_en_attente ? 'Décision de dérogation à enregistrer' : undefined"
  >
    {{ inscription.niveau_aff }}
    <span v-if="inscription.derogation_en_attente" class="size-1.5 rounded-full bg-destructive" aria-label="décision manquante" />
  </span>
</template>
