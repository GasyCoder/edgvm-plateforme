<script setup lang="ts">
import type { LigneFicheInscription } from '~/types'

/*
 * Formulaires du comité de suivi de thèse, remplis avec les dossiers (`FichesDossiers`) : composition du comité en première année, puis
 * rapport à chaque rendez-vous. La plateforme choisit le formulaire d'après le niveau.
 * Les deux personnalités extérieures d'un doctorant s'ajoutent depuis sa ligne, ou depuis sa fiche.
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
const VIERGES = [['proposition', 'Proposition du comité (D1 seulement)'], ['rdv1', 'Rapport, RDV 1 (vers D2)'], ['rdv2', 'Rapport, RDV 2 (vers D3)'], ['rdv3', 'Rapport, RDV 3 (prolongation)']]
  .map(([type, libelle]) => ({ libelle: libelle!, lien: `/telechargements/formulaire-comite-vierge/${type}.pdf` }))
const MESSAGES = {
  propose: 'Chaque doctorant voit son formulaire dans son menu Documents.',
  retire: 'Les doctorants ne voient plus leur formulaire.',
  vide: 'Aucun doctorant actif ne doit remplir ce formulaire.',
}
const liste = ref<{ actualiser: () => unknown } | null>(null)
const dialogue = ref(false)
const ligne = ref<LigneFicheInscription | null>(null)
function composer(l: LigneFicheInscription) {
  ligne.value = l
  dialogue.value = true
}
</script>

<template>
  <div>
    <FichesDossiers
      ref="liste"
      icone="evaluations"
      titre="Comité de suivi de thèse"
      description="Proposition du comité pour les D1 seulement, rapport du comité pour les autres. Avis et signatures s'écrivent à la main."
      adresse="formulaires-comite"
      filtre="type"
      colonne="Formulaire"
      :onglets="ONGLETS"
      :vierges="VIERGES"
      :messages="MESSAGES"
    >
      <template #ligne="{ ligne: l }">
        <p class="mt-0.5 text-[0.8rem] leading-snug text-slate-500">
          <template v-if="l.comite_suivi?.length"><span class="me-1.5">{{ l.comite_suivi.map(p => p.nom_avec_titre).join(', ') }}</span></template>
          <button type="button" class="font-medium text-brand-700 underline-offset-2 hover:underline" :aria-label="`Personnalités extérieures de ${l.nom_complet}`" @click="composer(l)">{{ l.comite_suivi?.length ? 'Modifier' : l.formulaire === 'Proposition' ? 'Ajouter les personnalités' : 'Ajouter les noms' }}</button>
        </p>
      </template>
    </FichesDossiers>
    <DialogueComiteSuivi v-if="ligne" v-model:open="dialogue" :doctorant="ligne" :comite="ligne.comite_suivi ?? []" :proposition="ligne.formulaire === 'Proposition'" @enregistre="liste?.actualiser()" />
  </div>
</template>
