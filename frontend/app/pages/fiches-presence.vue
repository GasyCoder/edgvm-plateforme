<script setup lang="ts">
import { Columns2, FileText, QrCode, RectangleHorizontal, RectangleVertical, SunMedium } from '@lucide/vue'
import { useSessionStorage } from '@vueuse/core'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Textarea } from '@/components/ui/textarea'

/**
 * Fiche de présence vierge à imprimer et à faire signer (PDF, en-tête et QR code sur chaque feuille) : rien n'est enregistré.
 * La saisie est gardée dans l'onglet, pour refaire la même fiche.
 */
definePageMeta({ roles: ['super_admin'] })
useHead({ title: 'Fiches de présence' })

const { anneeCourante } = useReferentiels()

/* Mêmes limites que App\Support\FichePresence */
const TITRE_MAX = 140
const LIGNES_MAX = 300
const PAR_FEUILLE = { paysage: 15, portrait: 24 }

const vide = () => ({ titre: '', date: '', lieu: '', lignes: 30 as number | string, orientation: 'paysage' as 'paysage' | 'portrait', colonne: '', moments: 'separes' as 'separes' | 'journee' })
const fiche = useSessionStorage('edgvm-fiche-presence-3', vide(), { mergeDefaults: true })

/* Édition à changer ici chaque année */
const EDITION = '2ᵉ édition'
const titrePropose = (annee?: string) => `Fiche de présence pour la ${EDITION} de la Journée portes ouvertes des doctorants${annee ? ` de l’année universitaire ${annee}` : ''}`
watch(anneeCourante, (annee) => {
  if (annee && !fiche.value.titre) fiche.value.titre = titrePropose(annee.libelle)
}, { immediate: true })
function recommencer() {
  fiche.value = { ...vide(), titre: titrePropose(anneeCourante.value?.libelle) }
}

const titre = computed(() => fiche.value.titre.replace(/\s+/g, ' ').trim())
const lignes = computed(() => Number(fiche.value.lignes))
const lignesValides = computed(() => Number.isInteger(lignes.value) && lignes.value >= 1 && lignes.value <= LIGNES_MAX)
const feuilles = computed(() => lignesValides.value ? Math.ceil(lignes.value / PAR_FEUILLE[fiche.value.orientation]) : 0)
const aideLignes = computed(() => {
  if (!feuilles.value) return ''
  const reste = feuilles.value * PAR_FEUILLE[fiche.value.orientation] - lignes.value
  return `${feuilles.value} feuille${feuilles.value > 1 ? 's' : ''} A4, ${PAR_FEUILLE[fiche.value.orientation]} lignes par feuille${reste ? `. Il reste ${reste} ligne${reste > 1 ? 's' : ''} sur la dernière` : ''}.`
})
const complet = computed(() => Math.min(LIGNES_MAX, feuilles.value * PAR_FEUILLE[fiche.value.orientation]))

const prete = computed(() => !!titre.value && lignesValides.value)
/* Le matin et l'après-midi ont chacun leur fiche et leur PDF */
const fiches = computed(() => fiche.value.moments === 'separes'
  ? [{ moment: 'matin', libelle: 'Matin', bouton: 'PDF du matin' }, { moment: 'apres_midi', libelle: 'Après-midi', bouton: 'PDF de l\'après-midi' }]
  : [{ moment: '', libelle: '', bouton: 'Ouvrir le PDF' }])
function adresse(moment: string) {
  const { date, lieu, orientation, colonne } = fiche.value
  const valeurs = { titre: titre.value, lignes: String(lignes.value), orientation, date, lieu: lieu.trim(), colonne: colonne.trim(), moment }
  return `/telechargements/fiche-de-presence.pdf?${new URLSearchParams(Object.entries(valeurs).filter(([, valeur]) => valeur))}`
}

/* Aperçu : le haut de la première feuille */
const colonnes = computed(() => ['N°', 'Nom et prénom(s)', 'Téléphone', 'E-mail', ...(fiche.value.colonne.trim() ? [fiche.value.colonne.trim()] : []), 'Émargement'])
/* Largeurs proches de celles du PDF (égales sur téléphone) ; le nom prend le reste */
const largeur = (colonne: string, index: number) => index === 0 ? 'w-7 text-center sm:w-11' : index === 1 ? '' : colonne === 'E-mail' ? 'sm:w-[20%]' : 'sm:w-[17%]'
/* Sans date choisie, la feuille garde la place de l'écrire */
const dateImprimee = computed(() => {
  if (!fiche.value.date) return '........ / ........ / ............'
  const date = new Intl.DateTimeFormat('fr-FR', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }).format(new Date(`${fiche.value.date}T00:00:00`))
  return date.charAt(0).toUpperCase() + date.slice(1)
})
const apercues = computed(() => lignesValides.value ? Math.min(lignes.value, fiche.value.moments === 'separes' ? 4 : fiche.value.orientation === 'portrait' ? 10 : 6) : 0)
</script>

<template>
  <div>
    <EnTetePage icone="evaluations" titre="Fiches de présence" description="Une fiche vierge à imprimer : les participants écrivent leur nom et signent le jour même." />

    <div class="grid items-start gap-6 xl:grid-cols-[minmax(0,26rem)_minmax(0,1fr)]">
      <form class="rounded-md border border-gray-300 bg-white" novalidate @submit.prevent>
        <div class="grid gap-5 px-5 py-5 sm:px-6">
          <ChampFormulaire libelle="Titre de la fiche" pour="presence-titre" :erreur="titre ? '' : 'Écrivez le titre de la fiche.'" requis>
            <Textarea id="presence-titre" v-model="fiche.titre" rows="3" :maxlength="TITRE_MAX" :aria-invalid="!titre" />
          </ChampFormulaire>
          <div class="grid gap-5 sm:grid-cols-2">
            <ChampFormulaire libelle="Date" pour="presence-date" aide="Vide : à écrire à la main sur la feuille.">
              <Input id="presence-date" v-model="fiche.date" type="date" />
            </ChampFormulaire>
            <ChampFormulaire libelle="Lieu (facultatif)" pour="presence-lieu">
              <Input id="presence-lieu" v-model="fiche.lieu" maxlength="80" autocomplete="off" />
            </ChampFormulaire>
          </div>
          <ChampFormulaire libelle="Nombre de lignes" pour="presence-lignes" :erreur="lignesValides ? '' : `Choisissez entre 1 et ${LIGNES_MAX} lignes.`" :aide="aideLignes" requis>
            <div class="flex flex-wrap items-center gap-2">
              <Input id="presence-lignes" v-model="fiche.lignes" type="number" inputmode="numeric" min="1" :max="LIGNES_MAX" class="w-28" :aria-invalid="!lignesValides" />
              <Button v-if="lignesValides && complet > lignes" type="button" variant="outline" size="sm" @click="fiche.lignes = complet">Remplir la feuille ({{ complet }})</Button>
            </div>
          </ChampFormulaire>
          <div class="grid gap-2">
            <span class="text-sm font-medium">Sens de la feuille</span>
            <AppSegments v-model="fiche.orientation" boutons libelle="Sens de la feuille" :options="[{ valeur: 'paysage', libelle: 'Paysage', icone: RectangleHorizontal }, { valeur: 'portrait', libelle: 'Portrait', icone: RectangleVertical }]" />
          </div>
          <div class="grid gap-2">
            <span class="text-sm font-medium">Matin et après-midi</span>
            <AppSegments v-model="fiche.moments" boutons libelle="Matin et après-midi" :options="[{ valeur: 'separes', libelle: 'Fiches séparées', icone: Columns2 }, { valeur: 'journee', libelle: 'Une seule fiche', icone: SunMedium }]" />
          </div>
          <ChampFormulaire libelle="Colonne en plus (facultatif)" pour="presence-colonne" aide="Entre l'e-mail et l'émargement : Établissement, Niveau, Heure d'arrivée...">
            <Input id="presence-colonne" v-model="fiche.colonne" maxlength="30" autocomplete="off" />
          </ChampFormulaire>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-gray-200 px-5 py-4 sm:px-6">
          <Button type="button" variant="ghost" class="text-slate-500" @click="recommencer">Réinitialiser</Button>
          <div class="flex flex-wrap gap-2">
            <template v-for="f in fiches" :key="f.moment">
              <Button v-if="prete" as-child><a :href="adresse(f.moment)" target="_blank" rel="noopener"><FileText /> {{ f.bouton }}</a></Button>
              <Button v-else type="button" disabled><FileText /> {{ f.bouton }}</Button>
            </template>
          </div>
        </div>
      </form>

      <section class="rounded-md border border-gray-300 bg-white" aria-label="Aperçu de la fiche">
        <div class="flex items-center justify-between gap-3 border-b border-gray-200 px-5 py-3 sm:px-6">
          <h2 class="font-bold text-slate-700">Aperçu</h2>
          <span v-if="feuilles" class="text-sm text-slate-500">{{ lignes }} ligne{{ lignes > 1 ? 's' : '' }}, {{ feuilles }} feuille{{ feuilles > 1 ? 's' : '' }}{{ fiches.length > 1 ? ' par demi-journée' : '' }}</span>
        </div>
        <div v-for="f in fiches" :key="f.moment" class="border-b border-gray-200 px-3 py-5 last:border-b-0 sm:px-6">
          <div class="mx-auto" :class="fiche.orientation === 'portrait' ? 'max-w-xl' : 'max-w-4xl'">
            <div class="grid grid-cols-[3rem_minmax(0,1fr)_3rem] items-center gap-2 sm:grid-cols-[4rem_minmax(0,1fr)_4rem] sm:gap-3">
              <span />
              <div class="text-center">
                <p class="break-words text-sm font-bold text-slate-800 sm:text-base">{{ titre || 'Titre de la fiche' }}</p>
                <p v-if="f.libelle" class="mt-0.5 text-sm font-bold text-brand-800 sm:text-base">{{ f.libelle }}</p>
                <p class="mt-1 flex flex-wrap justify-center gap-x-4 break-words text-xs text-slate-700 sm:text-sm"><span><strong>Date :</strong> {{ dateImprimee }}</span><span v-if="fiche.lieu.trim()"><strong>Lieu :</strong> {{ fiche.lieu.trim() }}</span></p>
              </div>
              <QrCode class="size-10 justify-self-end text-slate-700 sm:size-12" :stroke-width="1.4" aria-label="QR code de vérification" />
            </div>
            <table class="mt-4 w-full table-fixed border-collapse text-left text-[0.55rem]" :class="fiche.orientation === 'portrait' ? 'sm:text-xs' : 'sm:text-sm'">
              <thead>
                <tr class="bg-brand-800 text-white">
                  <th v-for="(colonne, index) in colonnes" :key="`${index}-${colonne}`" scope="col" class="hyphens-auto break-words border border-brand-800 px-0.5 py-1.5 font-semibold sm:px-2" :class="largeur(colonne, index)">{{ colonne }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="numero in apercues" :key="numero">
                  <td v-for="(colonne, index) in colonnes" :key="`${index}-${colonne}`" class="h-8 border border-gray-300 px-1" :class="index === 0 ? 'text-center text-slate-600' : ''">{{ index === 0 ? numero : '' }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
        <p class="px-5 py-4 text-xs text-slate-500 sm:px-6">L'en-tête de l'École, les logos, le titre et le QR code sont sur chaque feuille du PDF. Le QR code confirme que la fiche vient de l'École.</p>
      </section>
    </div>
  </div>
</template>
