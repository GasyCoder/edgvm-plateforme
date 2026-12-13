<script setup lang="ts">
import { CalendarDays, Clock, MapPin, Wallet } from '@lucide/vue'
import type { Repere } from '../app/Reperes.vue'
import type { Seance } from '~/types'

/** Rendez-vous en grand : la séance, puis la date, l'heure de son passage et le lieu. En tête de la fiche ; dans la liste (« lien »), toute la carte ouvre la fiche. */
const props = defineProps<{ seance: Seance, lien?: boolean }>()
const { utilisateur } = useAuth()

const monPassage = computed(() => props.seance.passages?.find(p => p.doctorant.id === utilisateur.value?.doctorant_id))
const passee = computed(() => props.seance.date < new Date().toLocaleDateString('sv-SE'))
const horaires = computed(() => props.seance.heure_fin ? `${props.seance.heure_debut} à ${props.seance.heure_fin}` : `À partir de ${props.seance.heure_debut}`)
const reperes = computed<Repere[]>(() => [
  { libelle: 'Date', valeur: formaterJour(props.seance.date), detail: monPassage.value ? `Séance : ${horaires.value}` : null, icone: CalendarDays },
  monPassage.value
    ? { libelle: 'Votre passage', valeur: `${monPassage.value.heure_debut} à ${monPassage.value.heure_fin}`, detail: `${monPassage.value.duree} minutes`, icone: Clock }
    : { libelle: 'Horaires', valeur: horaires.value, icone: Clock },
  { libelle: 'Lieu', valeur: props.seance.lieu || 'À préciser', icone: MapPin },
  ...(props.seance.exige_paiement_solde && monPassage.value && !passee.value ? [{ libelle: 'Condition', valeur: 'Paiement soldé', detail: 'Vos frais doivent être réglés', icone: Wallet }] : []),
])
</script>

<template>
  <section class="carte-app overflow-hidden" :class="[seance.statut === 'annulee' ? 'bord-gauche etat-alerte' : '', lien ? 'carte-lien relative' : '']">
    <div class="flex items-start gap-4 p-4 @3xl/page:items-center @3xl/page:px-6 @3xl/page:py-5">
      <AppIcone nom="seances" :date="seance.date" class="size-14 @3xl/page:size-16" />
      <div class="min-w-0 flex-1">
        <p class="text-[0.9rem] text-slate-600">{{ seance.type_libelle }}</p>
        <component :is="lien ? 'h3' : 'h1'" class="mt-0.5 text-lg font-semibold leading-snug text-slate-900 @3xl/page:text-xl">
          <NuxtLink v-if="lien" :to="`/seances/${seance.id}`" class="outline-none after:absolute after:inset-0 after:rounded-xl focus-visible:after:ring-2 focus-visible:after:ring-brand-500">{{ seance.titre }}</NuxtLink>
          <template v-else>{{ seance.titre }}</template>
        </component>
        <DoctorantSeanceEtat :seance="seance" class="mt-2 @3xl/page:hidden" />
      </div>
      <DoctorantSeanceEtat :seance="seance" class="flex-none @max-3xl/page:hidden" />
    </div>
    <AppReperes :reperes="reperes" />
  </section>
</template>
