<script setup lang="ts" generic="T extends string">
/** Choix d'un onglet en un geste, comme dans une application (pastille blanche sur fond gris). */
const props = defineProps<{ options: Array<{ valeur: T, libelle: string }>, libelle: string }>()
const modele = defineModel<T>({ required: true })
const index = computed(() => Math.max(0, props.options.findIndex(o => o.valeur === modele.value)))

function touche(evenement: KeyboardEvent) {
  const pas = evenement.key === 'ArrowRight' ? 1 : evenement.key === 'ArrowLeft' ? -1 : 0
  if (!pas) return
  evenement.preventDefault()
  const suivant = (index.value + pas + props.options.length) % props.options.length
  modele.value = props.options[suivant]!.valeur
  ;(evenement.currentTarget as HTMLElement).querySelectorAll<HTMLElement>('[role=radio]')[suivant]?.focus()
}
</script>

<template>
  <div role="radiogroup" :aria-label="libelle" class="relative grid rounded-full bg-[rgb(118_128_128/0.16)] p-1" :style="{ gridTemplateColumns: `repeat(${options.length}, minmax(0, 1fr))` }" @keydown="touche">
    <span class="pastille-segment absolute inset-y-1 left-1 rounded-full transition-transform duration-250 ease-out" :style="{ width: `calc((100% - 0.5rem) / ${options.length})`, transform: `translateX(${index * 100}%)` }" aria-hidden="true" />
    <button
      v-for="option in options"
      :key="option.valeur"
      type="button"
      role="radio"
      :aria-checked="modele === option.valeur"
      :tabindex="modele === option.valeur ? 0 : -1"
      class="relative min-h-9 truncate rounded-full px-0.5 text-[0.82rem] font-semibold max-[359px]:text-[0.68rem] max-[359px]:tracking-tight outline-none transition-colors focus-visible:ring-2 focus-visible:ring-brand-500 sm:text-sm"
      :class="modele === option.valeur ? 'text-slate-800' : 'text-slate-500'"
      @click="modele = option.valeur"
    >{{ option.libelle }}</button>
  </div>
</template>
