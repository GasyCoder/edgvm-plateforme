<script setup lang="ts">
import type { AvisEvaluation } from '~/types'

/** Les trois cases de la fiche d'évaluation : Validé, Non validé, Validé sous réserve. */
defineProps<{ nom: string, libelle: string, requis?: boolean, erreur?: string }>()
const avis = defineModel<AvisEvaluation | null>({ default: null })

const TEINTES = { valide: 'positif', non_valide: 'negatif', valide_sous_reserve: 'attention' } as const
const options = AVIS_EVALUATION.map(a => ({ ...a, teinte: TEINTES[a.valeur] }))
</script>

<template>
  <ChoixUnique v-model="avis" :nom="nom" :libelle="libelle" :options="options" :requis="requis" :erreur="erreur" />
</template>
