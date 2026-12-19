<script setup lang="ts">
import type { DocumentEcole } from '~/types'

/** Fichier de l'École dans « Documents » : en cours ou, dans les archives, avec la date où il a été rangé (icône pâle). */
const props = defineProps<{ document: DocumentEcole }>()
const format = computed(() => {
  const extension = props.document.nom_original.includes('.') ? props.document.nom_original.split('.').pop()!.toUpperCase() : ''
  return ['DOC', 'DOCX'].includes(extension) ? 'Word' : extension
})
</script>

<template>
  <DoctorantDocumentLigne :titre="document.titre" :url="document.url" :affichable="document.affichable" telechargeable>
    <template #icone><AppFichier :nom="document.nom_original" :type="document.type_mime" :pale="!!document.archive_le" /></template>
    <p v-if="document.description" class="mt-0.5">{{ document.description }}</p>
    <template #premiere>
      <p>{{ [format, formaterTaille(document.taille)].filter(Boolean).join(', ') }}</p>
      <p v-if="document.archive_le">Archivé le {{ formaterDate(document.archive_le) }}</p>
    </template>
  </DoctorantDocumentLigne>
</template>
