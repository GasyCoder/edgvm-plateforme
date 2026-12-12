<script setup lang="ts">
import { CalendarDays, Clock, MapPin, Wallet } from '@lucide/vue'
import type { PassageSeance, Seance } from '~/types'

/** Une séance vue par un doctorant : le rendez-vous en grand, puis les passages qu'il peut voir, avec leur jury. */
const props = defineProps<{ seance: Seance }>()
const { utilisateur } = useAuth()

const passages = computed(() => props.seance.passages ?? [])
const estLeMien = (p: PassageSeance) => p.doctorant.id === utilisateur.value?.doctorant_id
const monPassage = computed(() => passages.value.find(estLeMien))
const passee = computed(() => props.seance.date < new Date().toLocaleDateString('sv-SE'))
</script>

<template>
  <div class="grid gap-6 @4xl/page:grid-cols-[minmax(0,24rem)_minmax(0,1fr)] @4xl/page:items-start @4xl/page:gap-7 @6xl/page:grid-cols-[minmax(0,27rem)_minmax(0,1fr)] @6xl/page:gap-8">
    <div class="grid gap-5">
      <section class="carte-app flex items-start gap-4 p-4 sm:p-5" :class="seance.statut === 'annulee' ? 'bord-gauche etat-alerte' : ''">
        <AppIcone nom="seances" :date="seance.date" class="size-14" />
        <div class="min-w-0 flex-1">
          <p class="text-sm font-medium text-brand-700">{{ seance.type_libelle }}</p>
          <h1 class="text-lg font-semibold leading-snug text-slate-800">{{ seance.titre }}</h1>
          <span v-if="seance.statut === 'annulee'" class="mt-2 inline-block rounded-full bg-red-50 px-3 py-0.5 text-[0.8rem] font-medium text-destructive">Séance annulée</span>
          <span v-else class="mt-2 inline-block rounded-full px-3 py-0.5 text-[0.8rem] font-medium" :class="passee ? 'bg-gray-100 text-slate-600' : 'bg-brand-50 text-brand-800'">{{ formaterDelai(seance.date) }}</span>
        </div>
      </section>

      <AppGroupe>
        <AppLigne :icone="CalendarDays" :titre="formaterJour(seance.date)" :detail="seance.heure_fin ? `De ${seance.heure_debut} à ${seance.heure_fin}` : `À partir de ${seance.heure_debut}`" />
        <AppLigne v-if="monPassage" :icone="Clock" :titre="`Votre passage : ${monPassage.heure_debut}`" :detail="`Jusqu'à ${monPassage.heure_fin} (${monPassage.duree} minutes)`" />
        <AppLigne v-if="seance.lieu" :icone="MapPin" :titre="seance.lieu" detail="Lieu" />
        <AppLigne v-if="seance.exige_paiement_solde" :icone="Wallet" titre="Paiement soldé exigé" detail="Séance réservée aux doctorants à jour de paiement" />
      </AppGroupe>
    </div>

    <div class="grid gap-5">
      <section v-if="seance.description" class="carte-app p-5">
        <h2 class="text-[0.95rem] font-semibold text-slate-800">Informations</h2>
        <p class="mt-1.5 whitespace-pre-line text-[0.95rem] leading-relaxed text-slate-600">{{ seance.description }}</p>
      </section>

      <article v-for="passage in passages" :key="passage.id" class="carte-app overflow-hidden">
        <div class="flex items-center gap-3.5 p-4 sm:px-5">
          <AvatarCompte :nom="passage.doctorant.nom_complet" :photo-url="passage.doctorant.photo_url" class="size-12 text-sm" />
          <div class="min-w-0 flex-1">
            <h2 class="text-base font-semibold leading-snug text-slate-800">{{ estLeMien(passage) ? 'Votre passage' : passage.doctorant.nom_complet }}</h2>
            <p class="text-[0.8rem] text-slate-500">{{ [`${passage.heure_debut} à ${passage.heure_fin}`, passage.doctorant.niveau, passage.doctorant.equipe].filter(Boolean).join(', ') }}</p>
          </div>
        </div>
        <div v-if="passage.mention_libelle || passage.proces_verbal" class="-mt-1 px-4 pb-3 sm:px-5">
          <span v-if="passage.mention_libelle" class="inline-block rounded-full bg-leaf-50 px-3 py-1 text-[0.8rem] font-semibold text-leaf-600">Mention {{ passage.mention_libelle }}</span>
          <span v-if="passage.proces_verbal" class="inline-block rounded-full px-3 py-1 text-[0.8rem] font-semibold" :class="classeAvis(passage.proces_verbal.avis_comite)">{{ passage.proces_verbal.avis_comite_libelle }}</span>
        </div>
        <div v-if="passage.sujet" class="border-t border-gray-200 px-4 py-3 sm:px-5">
          <p class="text-xs text-slate-500">Sujet</p>
          <p class="mt-0.5 text-[0.95rem] font-medium leading-relaxed text-slate-700">{{ passage.sujet }}</p>
        </div>
        <div class="border-t border-gray-200 px-4 py-3 sm:px-5">
          <p class="text-xs text-slate-500">{{ seance.est_soutenance ? 'Jury' : 'Modération et jury' }}</p>
          <ul v-if="passage.intervenants.length" class="mt-2 grid gap-3">
            <li v-for="i in passage.intervenants" :key="`${i.role}-${i.id}`" class="flex items-center gap-3">
              <AvatarCompte :nom="i.nom_avec_titre" class="size-9 text-xs" />
              <span class="min-w-0"><span class="block text-[0.92rem] font-semibold leading-snug text-slate-800">{{ i.nom_avec_titre }}</span><span class="block text-xs text-slate-500">{{ [i.role_libelle, i.equipe].filter(Boolean).join(', ') }}</span></span>
            </li>
          </ul>
          <p v-else class="mt-0.5 text-[0.95rem] text-slate-500">Pas encore désigné.</p>
        </div>
        <a v-if="passage.avis_url" :href="passage.avis_url" target="_blank" rel="noopener" class="flex items-center gap-3 border-t border-gray-200 px-4 py-3 outline-none transition-colors hover:bg-gray-50 focus-visible:bg-brand-50 sm:px-5">
          <AppFichier nom="avis.pdf" class="h-10 w-8" />
          <span class="min-w-0"><span class="block text-[0.92rem] font-semibold text-slate-800">Avis de soutenance</span><span class="block text-xs text-slate-500">PDF signé par l'École</span></span>
        </a>
      </article>
      <AppVide v-if="!passages.length" icone="seances" titre="Programme à venir" texte="Aucun passage à afficher pour le moment." />
    </div>
  </div>
</template>
