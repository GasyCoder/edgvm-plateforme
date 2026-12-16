<script setup lang="ts">
import { GraduationCap, Info, Presentation } from '@lucide/vue'
import type { PassageSeance, Seance } from '~/types'

/** Une séance vue par un doctorant : le rendez-vous en grand, puis les passages qu'il peut voir, avec leur sujet et leur jury. */
const props = defineProps<{ seance: Seance }>()
const { utilisateur } = useAuth()

const estLeMien = (p: PassageSeance) => p.doctorant.id === utilisateur.value?.doctorant_id
/* Le sien d'abord */
const passages = computed(() => [...(props.seance.passages ?? [])].sort((a, b) => Number(estLeMien(b)) - Number(estLeMien(a))))
</script>

<template>
  <div class="grid gap-6">
    <DoctorantSeanceCarte :seance="seance" />

    <section v-if="seance.description" aria-labelledby="titre-informations">
      <h2 id="titre-informations" class="titre-section"><Info aria-hidden="true" />Informations</h2>
      <p class="carte-app whitespace-pre-line px-4 py-4 text-[0.95rem] leading-relaxed text-slate-700 @3xl/page:px-6">{{ seance.description }}</p>
    </section>

    <section v-for="passage in passages" :key="passage.id">
      <h2 class="titre-section"><component :is="seance.est_soutenance ? GraduationCap : Presentation" aria-hidden="true" />{{ estLeMien(passage) ? 'Mon passage' : seance.est_soutenance ? 'Soutenance' : 'Passage' }}</h2>
      <div class="carte-app divide-y divide-gray-200 overflow-hidden">
        <div v-if="!estLeMien(passage)" class="flex items-center gap-4 px-4 py-4 @3xl/page:px-6">
          <AvatarCompte :nom="passage.doctorant.nom_complet" :photo-url="passage.doctorant.photo_url" class="size-12 text-sm" />
          <div class="min-w-0 flex-1">
            <p class="text-base font-semibold leading-snug text-slate-900">{{ passage.doctorant.nom_complet }}</p>
            <p class="mt-0.5 text-[0.85rem] text-slate-600">{{ [`${passage.heure_debut} à ${passage.heure_fin}`, passage.doctorant.niveau, passage.doctorant.equipe].filter(Boolean).join(', ') }}</p>
          </div>
        </div>
        <div v-if="passage.mention_libelle || passage.proces_verbal" class="flex flex-wrap items-center gap-x-3 gap-y-2 px-4 py-3.5 @3xl/page:px-6">
          <span class="text-[0.85rem] text-slate-600">Résultat</span>
          <span v-if="passage.mention_libelle" class="rounded-full bg-leaf-50 px-2.5 py-1 text-[0.8rem] font-semibold leading-tight text-leaf-600">Mention {{ passage.mention_libelle }}</span>
          <span v-if="passage.proces_verbal?.en_attente" class="rounded-full bg-sun-100 px-2.5 py-1 text-[0.8rem] font-semibold leading-tight text-sun-700">En attente</span>
          <span v-else-if="passage.proces_verbal" class="rounded-full px-2.5 py-1 text-[0.8rem] font-semibold leading-tight" :class="classeAvis(passage.proces_verbal.avis_comite)">{{ passage.proces_verbal.avis_comite_libelle }}</span>
          <NuxtLink v-if="passage.proces_verbal && !passage.proces_verbal.en_attente && estLeMien(passage)" to="/mon-dossier" class="text-[0.85rem] font-medium text-brand-700 underline-offset-2 hover:underline">Voir l'évaluation</NuxtLink>
        </div>
        <div v-if="passage.sujet" class="px-4 py-4 @3xl/page:px-6">
          <p class="text-[0.85rem] text-slate-600">Sujet</p>
          <p class="mt-1 text-pretty text-base font-semibold leading-relaxed text-slate-900 @3xl/page:text-lg">{{ passage.sujet }}</p>
        </div>
        <div class="px-4 py-4 @3xl/page:px-6">
          <p class="text-[0.85rem] text-slate-600">{{ seance.est_soutenance ? 'Jury' : 'Modération et jury' }}</p>
          <ul v-if="passage.intervenants.length" class="mt-3 grid gap-x-6 gap-y-4 @3xl/page:grid-cols-2 @5xl/page:grid-cols-3">
            <li v-for="i in passage.intervenants" :key="`${i.role}-${i.id}`" class="flex min-w-0 items-center gap-3">
              <AvatarCompte :nom="i.nom_avec_titre" class="size-10 text-xs" />
              <span class="min-w-0"><span class="block text-[0.95rem] font-semibold leading-snug text-slate-900">{{ i.nom_avec_titre }}</span><span class="mt-0.5 block text-[0.85rem] text-slate-600">{{ [i.role_libelle, i.equipe].filter(Boolean).join(', ') }}</span></span>
            </li>
          </ul>
          <p v-else class="mt-1 text-[0.95rem] text-slate-600">Pas encore désigné.</p>
        </div>
        <a v-if="passage.avis_url" :href="passage.avis_url" target="_blank" rel="noopener" class="flex items-center gap-3 px-4 py-3.5 outline-none transition-colors hover:bg-gray-50 focus-visible:bg-brand-50 @3xl/page:px-6">
          <AppFichier nom="avis.pdf" class="h-10 w-8" />
          <span class="min-w-0"><span class="block text-[0.95rem] font-semibold text-slate-900">Avis de soutenance</span><span class="block text-[0.85rem] text-slate-600">PDF signé par l'École</span></span>
        </a>
      </div>
    </section>
    <AppVide v-if="!passages.length" icone="seances" titre="Programme à venir" texte="Aucun passage à afficher pour le moment." />
  </div>
</template>
