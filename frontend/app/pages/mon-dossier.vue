<script setup lang="ts">
/**
 * Dossier du doctorant connecté (thèse, inscriptions, pièces jointes, identité), ouvert depuis l'accueil.
 */
definePageMeta({ roles: ['doctorant'] })
useHead({ title: 'Mon dossier' })

const { utilisateur } = useAuth()
</script>

<template>
  <DoctorantDossier v-if="utilisateur?.doctorant_id" :id="utilisateur.doctorant_id" />
  <AppVide v-else icone="dossier" titre="Dossier en préparation" texte="Votre dossier n'est pas encore relié à votre compte. Contactez la scolarité de l'École." />
</template>
