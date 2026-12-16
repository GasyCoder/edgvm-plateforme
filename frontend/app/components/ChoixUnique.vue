<script setup lang="ts" generic="T extends string | boolean">
import { Check } from '@lucide/vue'

/**
 * Une réponse à cocher parmi deux ou trois, comme sur une fiche papier : grande case avec sa coche, teintée selon la réponse.
 * Au clavier : flèches pour changer. Sans « requis », un clic sur la case cochée la décoche.
 */
type Teinte = 'positif' | 'negatif' | 'attention' | 'neutre'
const props = defineProps<{
  nom: string
  libelle: string
  options: { valeur: T, libelle: string, teinte?: Teinte }[]
  requis?: boolean
  erreur?: string
}>()
const choix = defineModel<T | null>({ default: null })
const basculer = (valeur: T) => { choix.value = choix.value === valeur && !props.requis ? null : valeur }

const CASES: Record<Teinte, string> = {
  positif: 'border-leaf-600 bg-leaf-50',
  negatif: 'border-destructive bg-red-50',
  attention: 'border-sun-600 bg-sun-50',
  neutre: 'border-slate-500 bg-gray-100',
}
const COCHES: Record<Teinte, string> = {
  positif: 'border-leaf-600 bg-leaf-600',
  negatif: 'border-destructive bg-destructive',
  attention: 'border-sun-600 bg-sun-600',
  neutre: 'border-slate-500 bg-slate-500',
}
</script>

<template>
  <fieldset class="min-w-0">
    <legend class="mb-2 lg:mb-1.5 text-sm font-medium text-slate-700">{{ libelle }}<span v-if="requis" class="ms-1 text-destructive" aria-hidden="true">*</span></legend>
    <div class="grid gap-2" :class="options.length > 2 ? 'sm:grid-cols-[repeat(3,auto)]' : 'grid-cols-2'">
      <label
        v-for="option in options"
        :key="String(option.valeur)"
        class="flex min-h-11 cursor-pointer lg:min-h-10 items-center gap-2.5 rounded-lg border px-3 py-2 text-sm font-medium leading-tight transition-colors has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-brand-500 has-[:focus-visible]:ring-offset-1"
        :class="choix === option.valeur ? `text-slate-900 ${CASES[option.teinte ?? 'neutre']}` : erreur ? 'border-destructive text-slate-700 hover:bg-gray-50' : 'border-gray-300 text-slate-700 hover:border-gray-400 hover:bg-gray-50'"
      >
        <input type="radio" :name="nom" :value="String(option.valeur)" :checked="choix === option.valeur" :required="requis" class="sr-only" @click="basculer(option.valeur)">
        <span class="flex size-5 flex-none items-center justify-center rounded-full border-2" :class="choix === option.valeur ? COCHES[option.teinte ?? 'neutre'] : 'border-gray-400 bg-white'" aria-hidden="true">
          <Check v-if="choix === option.valeur" class="size-3 text-white" :stroke-width="4" />
        </span>
        {{ option.libelle }}
      </label>
    </div>
    <p v-if="erreur" data-erreur class="mt-2 text-sm text-destructive">{{ erreur }}</p>
  </fieldset>
</template>
