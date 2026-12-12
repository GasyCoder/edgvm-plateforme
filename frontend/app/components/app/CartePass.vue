<script setup lang="ts">
/** Carte d'identité du doctorant : photo, nom, matricule et trois repères. */
defineProps<{
  nom: string
  matricule: string
  photoUrl?: string | null
  niveau?: string | null
  reperes: Array<{ libelle: string, valeur: string }>
}>()
</script>

<template>
  <div class="carte-app flex w-full flex-col p-5">
    <div class="flex items-center gap-4">
      <AvatarCompte :nom="nom" :photo-url="photoUrl" class="size-14 text-lg" />
      <div class="min-w-0 flex-1">
        <p class="line-clamp-2 text-base font-semibold leading-snug text-slate-800">{{ nom }}</p>
        <p class="mt-0.5 text-sm tabular-nums text-slate-500">N° {{ matricule }}{{ niveau ? `, ${niveau}` : '' }}</p>
      </div>
    </div>
    <dl class="mt-4 grid grid-cols-3 gap-3 border-t border-gray-200 pt-4">
      <div v-for="repere in reperes" :key="repere.libelle" class="min-w-0">
        <dt class="text-xs text-slate-500">{{ repere.libelle }}</dt>
        <dd class="mt-0.5 truncate text-sm font-medium text-slate-800">{{ repere.valeur }}</dd>
      </div>
    </dl>
  </div>
</template>
