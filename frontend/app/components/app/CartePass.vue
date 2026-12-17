<script setup lang="ts">
/** Carte d'identité du doctorant : photo, nom, matricule et trois repères ; « Résultats en cours » tant que l'École n'a pas envoyé son résultat. */
defineProps<{
  resultatEnCours?: boolean
  nom: string
  matricule: string
  photoUrl?: string | null
  niveau?: string | null
  reperes: Array<{ libelle: string, valeur: string }>
}>()
</script>

<template>
  <div class="carte-app flex w-full flex-col p-4">
    <div class="flex items-center gap-4">
      <AvatarCompte :nom="nom" :photo-url="photoUrl" class="size-12 text-base" />
      <div class="min-w-0 flex-1">
        <p class="line-clamp-2 text-base font-semibold leading-snug text-slate-800">{{ nom }}</p>
        <p class="mt-0.5 text-sm tabular-nums text-slate-500">
          N° {{ matricule }}{{ niveau ? `, ${niveau}` : '' }}
          <span v-if="resultatEnCours" class="ms-1 inline-block whitespace-nowrap rounded bg-sun-100 px-1.5 py-px text-xs font-semibold text-sun-800">Résultats en cours</span>
        </p>
      </div>
    </div>
    <dl class="mt-3.5 grid grid-cols-3 border-t border-gray-200 pt-3.5">
      <div v-for="repere in reperes" :key="repere.libelle" class="min-w-0 border-e border-gray-200 px-3 first:ps-0 last:border-e-0 last:pe-0">
        <dt class="text-xs text-slate-500">{{ repere.libelle }}</dt>
        <dd class="mt-0.5 truncate text-sm font-medium text-slate-800">{{ repere.valeur }}</dd>
      </div>
    </dl>
  </div>
</template>
