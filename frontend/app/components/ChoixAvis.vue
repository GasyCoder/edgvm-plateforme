<script setup lang="ts">
import type { AvisEvaluation } from '~/types'

/** Les cases de la fiche d'évaluation : Validé, Non validé, Ajourné(e) (PV d'un doctorant : « ajourne »), Validé sous réserve. */
const props = defineProps<{ nom: string, libelle: string, requis?: boolean, erreur?: string, ajourne?: boolean }>()
const avis = defineModel<AvisEvaluation | null>({ default: null })

const TEINTES = { valide: 'positif', non_valide: 'negatif', ajourne: 'report', valide_sous_reserve: 'attention' } as const
const options = computed(() => AVIS_EVALUATION.filter(a => props.ajourne || a.valeur !== 'ajourne').map(a => ({ ...a, teinte: TEINTES[a.valeur] })))
</script>

<template>
  <ChoixUnique v-model="avis" :nom="nom" :libelle="libelle" :options="options" :requis="requis" :erreur="erreur" />
</template>
