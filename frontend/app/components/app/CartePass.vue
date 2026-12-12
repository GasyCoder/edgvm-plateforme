<script setup lang="ts">
/** Carte de doctorat façon portefeuille de téléphone : photo, nom, matricule et trois repères. */
defineProps<{
  nom: string
  matricule: string
  photoUrl?: string | null
  niveau?: string | null
  reperes: Array<{ libelle: string, valeur: string }>
}>()

const { application } = useApplication()
</script>

<template>
  <div class="carte-pass relative flex w-full flex-col overflow-hidden p-5">
    <div class="flex items-center gap-3">
      <span class="flex size-9 flex-none items-center justify-center rounded-full bg-[#fff] p-1"><img :src="application.logos.edgvm" alt="" class="size-full object-contain"></span>
      <p class="min-w-0 flex-1 truncate text-sm font-bold max-[359px]:text-xs">{{ application.nom }}<span class="font-normal opacity-80">, carte de doctorat</span></p>
      <span v-if="niveau" class="flex-none rounded-full bg-[rgb(255_255_255/0.2)] px-3 py-1 text-xs font-bold">{{ niveau }}</span>
    </div>
    <div class="mt-5 flex items-center gap-4">
      <img v-if="photoUrl" :src="photoUrl" :alt="`Photo de ${nom}`" class="h-[4.6rem] w-[3.6rem] flex-none rounded-xl object-cover object-top shadow-[0_0_0_2px_rgb(255_255_255/0.75),0_6px_14px_-4px_rgb(0_0_0/0.5)]">
      <span v-else class="flex h-[4.6rem] w-[3.6rem] flex-none items-center justify-center rounded-xl bg-[rgb(255_255_255/0.18)] text-xl font-bold shadow-[0_0_0_2px_rgb(255_255_255/0.55)]" aria-hidden="true">{{ initiales(nom) }}</span>
      <div class="min-w-0">
        <p class="line-clamp-2 text-lg font-extrabold leading-tight sm:text-xl">{{ nom }}</p>
        <p class="mt-1 text-sm tabular-nums opacity-85">N° {{ matricule }}</p>
      </div>
    </div>
    <dl class="mt-auto grid grid-cols-3 gap-3 pt-5">
      <div v-for="repere in reperes" :key="repere.libelle" class="min-w-0 last:text-end">
        <dt class="text-[0.7rem] opacity-75">{{ repere.libelle }}</dt>
        <dd class="truncate text-sm font-bold">{{ repere.valeur }}</dd>
      </div>
    </dl>
  </div>
</template>
