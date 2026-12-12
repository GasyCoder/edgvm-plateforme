<script setup lang="ts">
/**
 * Dossier complet du doctorant connecté (thèse, inscriptions, paiements, actes, identité), ouvert depuis l'accueil.
 */
definePageMeta({ roles: ['doctorant'] })
useHead({ title: 'Mon dossier' })

const { utilisateur } = useAuth()
</script>

<template>
  <RetourAccueil />
  <FicheDoctorant v-if="utilisateur?.doctorant_id" :id="utilisateur.doctorant_id" />
  <EtatVide v-else titre="Dossier en préparation" texte="Votre dossier n'est pas encore relié à votre compte. Contactez la scolarité de l'École." />
</template>
