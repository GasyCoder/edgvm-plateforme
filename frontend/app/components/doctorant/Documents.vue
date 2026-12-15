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
/* Un seul programme : la liste se place à côté, pour ne pas laisser la moitié de l'écran vide */
const coteACote = computed(() => programmes.value.length === 1 && !!props.niveau?.liste)
const extension = (d: DocumentEcole) => d.nom_original.includes('.') ? d.nom_original.split('.').pop()!.toUpperCase() : ''
const vide = computed(() => !props.documents.length && !programmes.value.length && !props.niveau?.liste)
</script>

<template>
  <AppVide v-if="vide" icone="documents" titre="Aucun document" texte="Les programmes et les documents de l'École s'afficheront ici." />
  <div v-else class="grid gap-8">
    <div v-if="programmes.length || niveau?.liste" class="grid gap-8" :class="coteACote ? '@3xl/page:grid-cols-2 @3xl/page:gap-x-3.5 @4xl/page:gap-x-5' : ''">
      <section v-if="programmes.length" aria-labelledby="titre-programmes">
        <h2 id="titre-programmes" class="titre-section"><CalendarDays aria-hidden="true" />Programmes des séances</h2>
        <div class="grid gap-3.5 @4xl/page:gap-5" :class="coteACote ? '' : '@3xl/page:grid-cols-2'">
          <DoctorantDocumentCarte v-for="p in programmes" :key="p.id" :titre="p.titre" :url="p.url" affichable>
            <template #icone><AppIcone nom="seances" :date="p.date" class="size-12" :class="p.passee ? 'opacity-60' : ''" /></template>
            <p>{{ formaterJour(p.date) }}, {{ p.heure_debut }} à {{ p.heure_fin }}</p>
            <p v-if="p.lieu">{{ p.lieu }}</p>
            <p v-if="p.mon_heure" class="font-semibold text-brand-800">Votre passage : {{ p.mon_heure }}</p>
            <p v-else-if="p.passee">Séance passée</p>
          </DoctorantDocumentCarte>
        </div>
      </section>

      <section v-if="niveau?.liste" aria-labelledby="titre-liste">
        <h2 id="titre-liste" class="titre-section"><UsersRound aria-hidden="true" />Doctorants de mon niveau</h2>
        <div class="grid gap-3.5 @4xl/page:gap-5" :class="coteACote ? '' : '@3xl/page:grid-cols-2'">
          <DoctorantDocumentCarte :titre="niveau.liste.titre" :url="niveau.liste.url" affichable>
            <template #icone><AppFichier nom="liste.pdf" /></template>
            <p>{{ niveau.liste.nombre }} {{ niveau.liste.nombre > 1 ? 'doctorants' : 'doctorant' }} : équipe, thème et encadrants</p>
          </DoctorantDocumentCarte>
        </div>
      </section>
    </div>

    <section v-if="documents.length" aria-labelledby="titre-ecole">
      <h2 id="titre-ecole" class="titre-section"><FolderOpen aria-hidden="true" />Documents de l'École</h2>
      <div class="grid gap-3.5 @3xl/page:grid-cols-2 @4xl/page:gap-5">
        <DoctorantDocumentCarte v-for="d in documents" :key="d.id" :titre="d.titre" :url="d.url" :affichable="d.affichable" telechargeable>
          <template #icone><AppFichier :nom="d.nom_original" :type="d.type_mime" /></template>
          <p v-if="d.description" class="line-clamp-2">{{ d.description }}</p>
          <p>{{ [extension(d), formaterTaille(d.taille)].filter(Boolean).join(', ') }}</p>
        </DoctorantDocumentCarte>
      </div>
    </section>
  </div>
</template>
