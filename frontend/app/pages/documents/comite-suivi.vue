<script setup lang="ts">
/*
 * Formulaires du comité de suivi de thèse, remplis avec les dossiers (`FichesDossiers`) : composition du comité en première année, puis
 * rapport à chaque rendez-vous. La plateforme choisit le formulaire d'après le niveau.
 */
definePageMeta({ roles: ['super_admin'] })
useHead({ title: 'Comité de suivi' })

const ONGLETS = [
  { valeur: 'tous', libelle: 'Tous' },
  { valeur: 'proposition', libelle: 'Proposition (D1)' },
  { valeur: 'rdv1', libelle: 'RDV 1, vers D2' },
  { valeur: 'rdv2', libelle: 'RDV 2, vers D3' },
  { valeur: 'rdv3', libelle: 'RDV 3, prolongation' },
]
const VIERGES = [['proposition', 'Proposition du comité (D1)'], ['rdv1', 'Rapport, RDV 1 (vers D2)'], ['rdv2', 'Rapport, RDV 2 (vers D3)'], ['rdv3', 'Rapport, RDV 3 (prolongation)']]
  .map(([type, libelle]) => ({ libelle: libelle!, lien: `/telechargements/formulaire-comite-vierge/${type}.pdf` }))
const MESSAGES = {
  propose: 'Chaque doctorant voit son formulaire dans son menu Documents.',
  retire: 'Les doctorants ne voient plus leur formulaire.',
  vide: 'Aucun doctorant actif ne doit remplir ce formulaire.',
}
</script>

<template>
  <FichesDossiers
    icone="evaluations"
    titre="Comité de suivi de thèse"
    description="Proposition du comité en première année, puis rapport à chaque rendez-vous, remplis avec le dossier. Avis et signatures s'écrivent à la main."
    adresse="formulaires-comite"
    filtre="type"
    colonne="Formulaire"
    :onglets="ONGLETS"
    :vierges="VIERGES"
    :messages="MESSAGES"
  />
</template>
