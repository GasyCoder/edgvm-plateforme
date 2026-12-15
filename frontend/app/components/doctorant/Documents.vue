<script setup lang="ts">
import { CalendarDays, FolderOpen, UsersRound } from '@lucide/vue'
import type { DocumentEcole, DocumentsNiveau } from '~/types'

/** « Documents » : les programmes et la liste de son niveau, puis les fichiers communs de l'École. */
const props = defineProps<{ documents: DocumentEcole[], niveau?: DocumentsNiveau }>()

const programmes = computed(() => {
  const tous = props.niveau?.programmes ?? []
  /* Les prochains d'abord, du plus proche au plus lointain ; puis les passés, du plus récent au plus ancien */
  return [...tous.filter(p => !p.passee), ...tous.filter(p => p.passee).reverse()]
})
const extension = (d: DocumentEcole) => d.nom_original.includes('.') ? d.nom_original.split('.').pop()!.toUpperCase() : ''
const vide = computed(() => !props.documents.length && !programmes.value.length && !props.niveau?.liste)
</script>

<template>
  <AppVide v-if="vide" icone="documents" titre="Aucun document" texte="Les programmes et les documents de l'École s'afficheront ici." />
  <div v-else class="carte-app @container divide-y divide-gray-200 overflow-hidden">
    <section v-if="programmes.length" aria-labelledby="titre-programmes">
      <h2 id="titre-programmes" class="bandeau-app flex items-center gap-2"><CalendarDays class="size-[1.1rem] text-brand-600" aria-hidden="true" />Programmes des séances</h2>
      <ul class="divide-y divide-gray-200">
        <DoctorantDocumentLigne v-for="p in programmes" :key="p.id" :titre="p.titre" :url="p.url" affichable>
          <template #icone><AppIcone nom="seances" :date="p.date" class="size-11" :class="p.passee ? 'opacity-60' : ''" /></template>
          <p v-if="p.mon_heure" class="mt-0.5 font-semibold text-brand-800">Votre passage : {{ p.mon_heure }}</p>
          <p v-else-if="p.passee" class="mt-0.5">Séance passée</p>
          <template #premiere><p>{{ formaterJour(p.date) }}</p><p class="tabular-nums">{{ p.heure_debut }} à {{ p.heure_fin }}</p></template>
          <template #seconde><p>{{ p.lieu || 'Lieu à préciser' }}</p></template>
        </DoctorantDocumentLigne>
      </ul>
    </section>

    <section v-if="niveau?.liste" aria-labelledby="titre-liste">
      <h2 id="titre-liste" class="bandeau-app flex items-center gap-2"><UsersRound class="size-[1.1rem] text-brand-600" aria-hidden="true" />Doctorants de mon niveau</h2>
      <ul>
        <DoctorantDocumentLigne :titre="niveau.liste.titre" :url="niveau.liste.url" affichable>
          <template #icone><AppFichier nom="liste.pdf" /></template>
          <p class="mt-0.5">Équipe, thème et encadrants</p>
          <template #premiere><p>{{ niveau.liste.nombre }} {{ niveau.liste.nombre > 1 ? 'doctorants' : 'doctorant' }}</p></template>
          <template #seconde><p class="@max-3xl:hidden">PDF</p></template>
        </DoctorantDocumentLigne>
      </ul>
    </section>

    <section v-if="documents.length" aria-labelledby="titre-ecole">
      <h2 id="titre-ecole" class="bandeau-app flex items-center gap-2"><FolderOpen class="size-[1.1rem] text-brand-600" aria-hidden="true" />Documents de l'École</h2>
      <ul class="divide-y divide-gray-200">
        <DoctorantDocumentLigne v-for="d in documents" :key="d.id" :titre="d.titre" :url="d.url" :affichable="d.affichable" telechargeable>
          <template #icone><AppFichier :nom="d.nom_original" :type="d.type_mime" /></template>
          <p v-if="d.description" class="mt-0.5">{{ d.description }}</p>
          <template #premiere><p>{{ formaterTaille(d.taille) }}</p></template>
          <template #seconde><p class="@max-3xl:hidden">{{ extension(d) === 'PDF' ? 'PDF' : ['DOC', 'DOCX'].includes(extension(d)) ? 'Word' : extension(d) }}</p></template>
        </DoctorantDocumentLigne>
      </ul>
    </section>
  </div>
</template>
