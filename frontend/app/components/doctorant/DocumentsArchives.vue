<script setup lang="ts">
import { CalendarCheck, FolderArchive } from '@lucide/vue'
import type { DocumentEcole, DocumentsNiveau } from '~/types'

/**
 * Archives de « Documents » : les séances terminées, par année universitaire (la plus récente en tête), puis les fichiers que l'École
 * a archivés. Tout reste lisible.
 */
const props = defineProps<{ programmes: DocumentsNiveau['programmes'], documents: DocumentEcole[] }>()

/* Programmes reçus du plus récent au plus ancien : les années suivent le même ordre */
const annees = computed(() => {
  const parAnnee = new Map<string, DocumentsNiveau['programmes']>()
  for (const programme of props.programmes) {
    const cle = programme.annee ?? 'Autres séances'
    parAnnee.set(cle, [...(parAnnee.get(cle) ?? []), programme])
  }
  return [...parAnnee.entries()]
})
</script>

<template>
  <AppVide v-if="!programmes.length && !documents.length" icone="documents" titre="Aucune archive" texte="Les séances terminées et les documents qui ne servent plus seront rangés ici." />
  <div v-else class="grid gap-7">
    <section v-if="programmes.length" aria-labelledby="titre-seances-terminees">
      <h2 id="titre-seances-terminees" class="titre-section"><CalendarCheck aria-hidden="true" />Séances terminées <span class="font-normal text-slate-500">({{ programmes.length }})</span></h2>
      <div class="carte-app @container overflow-hidden">
        <template v-for="([annee, seances], a) in annees" :key="annee">
          <h3 class="bandeau-app" :class="a ? 'border-t border-gray-200' : ''">{{ annee }}</h3>
          <ul class="divide-y divide-gray-200">
            <DoctorantProgrammeLigne v-for="p in seances" :key="p.id" :programme="p" />
          </ul>
        </template>
      </div>
    </section>

    <section v-if="documents.length" aria-labelledby="titre-documents-archives">
      <h2 id="titre-documents-archives" class="titre-section"><FolderArchive aria-hidden="true" />Anciens documents de l'École <span class="font-normal text-slate-500">({{ documents.length }})</span></h2>
      <ul class="carte-app @container divide-y divide-gray-200 overflow-hidden">
        <DoctorantFichierLigne v-for="d in documents" :key="d.id" :document="d" />
      </ul>
    </section>
  </div>
</template>
