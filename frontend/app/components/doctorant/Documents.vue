<script setup lang="ts">
import { Download } from '@lucide/vue'
import type { DocumentEcole } from '~/types'

/** « Documents » : les fichiers communs de l'École. Toucher la ligne ouvre le fichier, la flèche le télécharge. */
defineProps<{ documents: DocumentEcole[] }>()
</script>

<template>
  <AppVide v-if="!documents.length" icone="documents" titre="Aucun document" texte="Les documents de l'École s'afficheront ici." />
  <div v-else class="grid gap-3.5 md:grid-cols-2 lg:gap-5 xl:grid-cols-3">
    <div v-for="d in documents" :key="d.id" class="carte-app relative flex items-center gap-4 p-4 transition has-[a.ouvrir:active]:scale-[0.985] sm:p-5">
      <AppFichier :nom="d.nom_original" :type="d.type_mime" class="h-15 w-12.5" />
      <div class="min-w-0 flex-1">
        <a :href="d.affichable ? `${d.url}?afficher=1` : d.url" :target="d.affichable ? '_blank' : undefined" rel="noopener" class="ouvrir block text-base font-bold leading-snug text-slate-800 outline-none after:absolute after:inset-0 after:rounded-[1.35rem] focus-visible:after:ring-2 focus-visible:after:ring-brand-500">{{ d.titre }}</a>
        <p v-if="d.description" class="mt-0.5 line-clamp-2 text-[0.8rem] leading-snug text-slate-500">{{ d.description }}</p>
        <p class="mt-0.5 text-[0.8rem] text-slate-500">{{ formaterTaille(d.taille) }}</p>
      </div>
      <a :href="d.url" class="relative z-10 flex size-11 flex-none items-center justify-center rounded-full bg-brand-50 text-brand-700 transition hover:bg-brand-100 active:scale-90" :aria-label="`Télécharger ${d.titre}`" title="Télécharger"><Download class="size-5" :stroke-width="2.2" aria-hidden="true" /></a>
    </div>
  </div>
</template>
