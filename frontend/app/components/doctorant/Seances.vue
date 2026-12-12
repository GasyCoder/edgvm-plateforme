<script setup lang="ts">
import { CalendarClock, ChevronRight, Clock, History, MapPin } from '@lucide/vue'
import { Skeleton } from '@/components/ui/skeleton'
import type { Pagine, Seance } from '~/types'

/** « Mes séances » : une carte par séance, avec sa page de calendrier. */
const api = useApi()
const route = useRoute()
const router = useRouter()
const periode = computed<'a_venir' | 'passees'>({
  get: () => route.query.periode === 'passees' ? 'passees' : 'a_venir',
  set: v => router.replace({ query: { periode: v === 'passees' ? v : undefined } }),
})
const { data, status, error } = useDonnees('seances', () => api<Pagine<Seance>>('/api/seances', { query: { periode: periode.value } }), { watch: [periode], selon: () => periode.value })
</script>

<template>
  <div>
    <AppTitre icone="seances" titre="Mes séances" texte="Vos passages et les soutenances annoncées." />
    <AppSegments v-model="periode" :options="[{ valeur: 'a_venir', libelle: 'À venir', icone: CalendarClock }, { valeur: 'passees', libelle: 'Passées', icone: History }]" libelle="Période" class="mb-5" />

    <div v-if="status === 'pending'" class="grid gap-3.5 @2xl/page:grid-cols-2 @5xl/page:grid-cols-3" aria-busy="true"><Skeleton v-for="n in 3" :key="n" class="h-32 rounded-xl" /></div>
    <p v-else-if="error" class="px-1 text-sm text-destructive">{{ messageErreur(error) }}</p>
    <AppVide v-else-if="!data?.data.length" icone="seances" :titre="periode === 'a_venir' ? 'Aucune séance prévue' : 'Aucune séance passée'" :texte="periode === 'a_venir' ? 'Vous serez prévenu par e-mail et dans la cloche dès que votre passage est programmé.' : undefined" />

    <div v-else class="grid gap-3.5 @2xl/page:grid-cols-2 @5xl/page:grid-cols-3 @4xl/page:gap-5">
      <NuxtLink
        v-for="seance in data.data"
        :key="seance.id"
        :to="`/seances/${seance.id}`"
        class="carte-app carte-lien flex items-start gap-3.5 p-4"
        :class="seance.statut === 'annulee' ? 'bord-gauche etat-alerte opacity-60' : ''"
      >
        <AppIcone nom="seances" :date="seance.date" class="size-12" />
        <span class="min-w-0 flex-1">
          <span class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs font-semibold">
            <span class="text-brand-700">{{ seance.type_libelle }}</span>
            <span v-if="seance.statut === 'annulee'" class="rounded-full bg-red-50 px-2 py-0.5 text-destructive">Annulée</span>
            <span v-else-if="periode === 'a_venir'" class="rounded-full bg-brand-50 px-2 py-0.5 text-brand-800">{{ formaterDelai(seance.date) }}</span>
          </span>
          <span class="mt-1 line-clamp-2 block text-base font-semibold leading-snug text-slate-800">{{ seance.titre }}</span>
          <span class="mt-1.5 grid gap-0.5 text-[0.8rem] text-slate-500">
            <span class="flex items-start gap-1.5"><Clock class="mt-0.5 size-3.5 flex-none" aria-hidden="true" />{{ formaterJour(seance.date) }}, {{ seance.heure_debut }}</span>
            <span v-if="seance.lieu" class="flex items-start gap-1.5"><MapPin class="mt-0.5 size-3.5 flex-none" aria-hidden="true" />{{ seance.lieu }}</span>
          </span>
        </span>
        <ChevronRight class="mt-1 size-4 flex-none self-center text-slate-400" aria-hidden="true" />
      </NuxtLink>
    </div>
  </div>
</template>
