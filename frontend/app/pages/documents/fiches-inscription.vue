<script setup lang="ts">
import { Loader2, Settings2 } from '@lucide/vue'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Textarea } from '@/components/ui/textarea'
import type { ReglagesFicheInscription } from '~/types'

/*
 * Fiches d'inscription de l'année, remplies avec les dossiers (`FichesDossiers`) : D2, D3 et dérogation. L'onglet D1 donne la
 * fiche vierge (Word et PDF), que les nouveaux remplissent eux-mêmes. « Contenu » : pièces à fournir.
 */
definePageMeta({ roles: ['super_admin'] })
useHead({ title: "Fiches d'inscription" })

const ONGLETS = [
  { valeur: 'tous', libelle: 'Tous' },
  {
    valeur: 'D1',
    libelle: 'D1',
    sansCompteur: true,
    vierge: {
      titre: 'Fiche vierge, première année (D1)',
      texte: 'La même pour tous les nouveaux doctorants : ils la remplissent dans Word ou à la main. Les pièces à fournir et les droits y sont déjà.',
      lien: '/telechargements/fiche-inscription-vierge/D1.pdf',
    },
  },
  { valeur: 'D2', libelle: 'D2' },
  { valeur: 'D3', libelle: 'D3' },
  { valeur: 'derogation', libelle: 'Dérogation' },
]
const VIERGES = [['D1', 'Première année (D1)'], ['D2', 'Deuxième année (D2)'], ['D3', 'Troisième année (D3)'], ['derogation', 'Dérogation']]
  .map(([n, libelle]) => ({ libelle: libelle!, lien: `/telechargements/fiche-inscription-vierge/${n}.pdf` }))
  .concat({ libelle: 'Demande de dérogation', lien: '/telechargements/demande-derogation-vierge.pdf' })
/* Remplie avec le dossier ; le doctorant en dérogation la trouve aussi dans son menu Documents */
const demandeDe = (id: string) => `/telechargements/doctorants/${id}/demande-derogation.pdf`
const MESSAGES = {
  propose: 'Chaque doctorant voit sa fiche dans son menu Documents.',
  retire: 'Les doctorants ne voient plus leur fiche.',
  vide: "Une fiche existe dès que l'inscription de l'année est annoncée au doctorant.",
}
const liste = ref<{ regler: (valeurs: Record<string, unknown>) => Promise<void>, reglages?: unknown } | null>(null)
const occupe = ref(false)

const fenetre = ref(false)
const contenu = reactive({ pieces_premiere: '', pieces_reinscription: '', pieces_derogation: '' })
const erreurs = ref<Record<string, string>>({})
const erreurDe = (champ: string) => Object.entries(erreurs.value).find(([cle]) => cle === champ || cle.startsWith(`${champ}.`))?.[1]
function ouvrirContenu() {
  const r = liste.value?.reglages as ReglagesFicheInscription | undefined
  if (!r) return
  Object.assign(contenu, { pieces_premiere: r.pieces_premiere.join('\n'), pieces_reinscription: r.pieces_reinscription.join('\n'), pieces_derogation: r.pieces_derogation.join('\n') })
  erreurs.value = {}
  fenetre.value = true
}
const enLignes = (texte: string) => texte.split('\n').map(l => l.trim()).filter(Boolean)
async function enregistrer() {
  occupe.value = true
  erreurs.value = {}
  try {
    await liste.value?.regler({ pieces_premiere: enLignes(contenu.pieces_premiere), pieces_reinscription: enLignes(contenu.pieces_reinscription), pieces_derogation: enLignes(contenu.pieces_derogation) })
    toast.success('Contenu de la fiche enregistré.')
    fenetre.value = false
  }
  catch (e) {
    erreurs.value = erreursDeValidation(e)
    if (!Object.keys(erreurs.value).length) toast.error(messageErreur(e))
  }
  finally {
    occupe.value = false
  }
}
</script>

<template>
  <div>
    <FichesDossiers
      ref="liste"
      icone="dossier"
      titre="Fiches d'inscription"
      description="Remplies avec le dossier de chaque doctorant réinscrit. En D1, la fiche est vierge."
      adresse="fiches-inscription"
      filtre="niveau"
      colonne="Niveau"
      :onglets="ONGLETS"
      :vierges="VIERGES"
      :messages="MESSAGES"
    >
      <template #actions="{ pret }">
        <Button variant="outline" class="bg-white" :disabled="!pret" @click="ouvrirContenu"><Settings2 /> Contenu de la fiche</Button>
      </template>
      <template #ligne="{ ligne: l }">
        <p v-if="l.niveau === 'Dérogation'" class="mt-0.5 text-[0.8rem] leading-snug text-slate-500">
          Demande de dérogation :
          <a :href="demandeDe(l.id)" target="_blank" rel="noopener" class="font-medium text-brand-700 underline-offset-2 hover:underline" :aria-label="`Demande de dérogation de ${l.nom_complet}, en PDF`">PDF</a>,
          <a :href="versionWord(demandeDe(l.id))" class="font-medium text-brand-700 underline-offset-2 hover:underline" :aria-label="`Demande de dérogation de ${l.nom_complet}, en Word`">Word</a>
        </p>
      </template>
    </FichesDossiers>

    <Dialog v-model:open="fenetre">
      <DialogContent class="max-h-[92dvh] gap-4 overflow-y-auto sm:max-w-3xl">
        <DialogHeader>
          <DialogTitle>Contenu de la fiche</DialogTitle>
          <DialogDescription>Pièces à fournir, une par ligne. Une liste vidée reprend celle du modèle de l'École.</DialogDescription>
        </DialogHeader>
        <form id="form-contenu-fiche" class="grid gap-4 sm:grid-cols-2" @submit.prevent="enregistrer">
          <label class="grid content-start gap-1.5 text-sm font-medium">
            Nouveaux doctorants (D1)
            <Textarea v-model="contenu.pieces_premiere" rows="14" class="font-normal" />
            <span v-if="erreurDe('pieces_premiere')" class="font-normal text-destructive">{{ erreurDe('pieces_premiere') }}</span>
          </label>
          <div class="grid content-start gap-4">
            <label class="grid content-start gap-1.5 text-sm font-medium">
              Réinscription (D2, D3, dérogation)
              <Textarea v-model="contenu.pieces_reinscription" rows="8" class="font-normal" />
              <span v-if="erreurDe('pieces_reinscription')" class="font-normal text-destructive">{{ erreurDe('pieces_reinscription') }}</span>
            </label>
            <label class="grid content-start gap-1.5 text-sm font-medium">
              En plus, pour une dérogation seulement
              <Textarea v-model="contenu.pieces_derogation" rows="4" class="font-normal" />
              <span v-if="erreurDe('pieces_derogation')" class="font-normal text-destructive">{{ erreurDe('pieces_derogation') }}</span>
            </label>
          </div>
          <p class="text-xs leading-relaxed text-slate-500 sm:col-span-2">Les droits (nationaux et étrangers) viennent des <NuxtLink to="/parametres?onglet=frais" class="font-medium text-brand-700 hover:underline">Frais et tarifs</NuxtLink> ; le compte bancaire, la date limite et l'arrêté, des <NuxtLink to="/parametres" class="font-medium text-brand-700 hover:underline">Paramètres</NuxtLink>.</p>
        </form>
        <DialogFooter>
          <Button variant="outline" @click="fenetre = false">Annuler</Button>
          <Button type="submit" form="form-contenu-fiche" :disabled="occupe"><Loader2 v-if="occupe" class="animate-spin" /> Enregistrer</Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  </div>
</template>
