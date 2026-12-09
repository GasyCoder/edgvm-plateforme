<script setup lang="ts">
import type { AvisEvaluation } from '~/types'

/** Les trois cases de la fiche (Validé, Non validé, Validé sous réserve), un clic sur la case cochée la décoche. */
const props = defineProps<{ nom: string, libelle: string, requis?: boolean, erreur?: string }>()
const avis = defineModel<AvisEvaluation | null>({ default: null })
const basculer = (valeur: AvisEvaluation) => { avis.value = avis.value === valeur && !props.requis ? null : valeur }
</script>

<template>
  <fieldset class="grid gap-2">
    <legend class="mb-2 text-sm font-medium">{{ libelle }}<span v-if="requis" class="text-destructive" aria-hidden="true">*</span></legend>
    <div class="grid grid-cols-1 gap-2 min-[420px]:grid-cols-3">
      <label
        v-for="choix in AVIS_EVALUATION"
        :key="choix.valeur"
        class="flex cursor-pointer items-center justify-center gap-2 rounded-md border whitespace-nowrap px-2 py-2 text-center text-sm has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-brand-500"
        :class="avis === choix.valeur ? `border-transparent font-semibold ${classeAvis(choix.valeur)}` : 'border-gray-300 text-slate-600 hover:bg-gray-50'"
      >
        <input type="radio" :name="nom" :value="choix.valeur" :checked="avis === choix.valeur" class="sr-only" @click="basculer(choix.valeur)">
        {{ choix.libelle }}
      </label>
    </div>
    <p v-if="erreur" class="text-sm text-destructive">{{ erreur }}</p>
  </fieldset>
</template>
