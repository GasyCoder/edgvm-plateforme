<script setup lang="ts">
import { CalendarCheck, CalendarClock, GraduationCap, History } from '@lucide/vue'
import type { Component } from 'vue'
import { Skeleton } from '@/components/ui/skeleton'
import type { Pagine, Seance } from '~/types'

/** « Mes séances » : son prochain passage en grand, puis ses autres passages et les soutenances annoncées en tableaux ; l'aide à côté. */
const api = useApi()
const { utilisateur } = useAuth()
const route = useRoute()
const router = useRouter()
const periode = computed<'a_venir' | 'passees'>({
  get: () => route.query.periode === 'passees' ? 'passees' : 'a_venir',
  set: v => router.replace({ query: { periode: v === 'passees' ? v : undefined } }),
})
const page = ref(1)
watch(periode, () => { page.value = 1 })
const { data, status, error } = useDonnees('seances', () => api<Pagine<Seance>>('/api/seances', { query: { periode: periode.value, page: page.value > 1 ? page.value : undefined } }), { watch: [periode, page], selon: () => `${periode.value}-${page.value}` })

const monPassage = (s: Seance) => s.passages?.find(p => p.doctorant.id === utilisateur.value?.doctorant_id)
const aVenir = computed(() => periode.value === 'a_venir')
const miennes = computed(() => (data.value?.data ?? []).filter(monPassage))
/* Le rendez-vous à ne pas manquer : son premier passage à venir, sauf séance annulée */
const prochaine = computed(() => aVenir.value && page.value === 1 ? miennes.value.find(s => s.statut !== 'annulee') : undefined)
const groupes = computed<Array<{ titre: string, icone: Component, seances: Seance[] }>>(() => [
  { titre: !aVenir.value ? 'Mes passages' : prochaine.value ? 'Mes autres passages' : 'Mes passages', icone: CalendarCheck, seances: miennes.value.filter(s => s !== prochaine.value) },
  { titre: aVenir.value ? 'Soutenances annoncées' : 'Soutenances', icone: GraduationCap, seances: (data.value?.data ?? []).filter(s => !monPassage(s)) },
].filter(g => g.seances.length))
const precision = (s: Seance) => [s.type_libelle, monPassage(s) ? '' : s.passages?.map(p => p.doctorant.nom_complet).join(', ')].filter(Boolean).join(' : ')

const ETAPES = [
  ['La scolarité programme', 'Elle fixe la date, l\'heure et le lieu de votre passage.'],
  ['Vous êtes convoqué', 'Par e-mail et dans la cloche. La séance s\'affiche ici.'],
  ['Vous présentez', 'À l\'heure de votre passage, devant les modérateurs (le jury, pour une soutenance).'],
  ['Vous lisez le résultat', 'Ici, dans «\u00A0Passées\u00A0», et dans «\u00A0Mon dossier\u00A0».'],
] as const
</script>

<template>
  <div>
    <AppTitre icone="seances" titre="Mes séances" texte="Vos passages et les soutenances annoncées." />

    <div class="grid gap-8 @5xl/page:grid-cols-[minmax(0,1fr)_21rem] @5xl/page:gap-0">
      <div class="grid min-w-0 content-start gap-6 @5xl/page:pe-7">
        <AppSegments v-model="periode" :options="[{ valeur: 'a_venir', libelle: 'À venir', icone: CalendarClock }, { valeur: 'passees', libelle: 'Passées', icone: History }]" libelle="Période" />

        <div v-if="status === 'pending'" class="grid gap-6" aria-busy="true"><Skeleton class="h-44 rounded-xl" /><Skeleton class="h-32 rounded-xl" /></div>
        <p v-else-if="error" class="px-1 text-sm text-destructive">{{ messageErreur(error) }}</p>
        <AppVide v-else-if="!data?.data.length" icone="seances" :titre="aVenir ? 'Aucune séance prévue' : 'Aucune séance passée'" :texte="aVenir ? 'Vous serez prévenu par e-mail et dans la cloche dès que votre passage est programmé.' : 'Vos passages et leurs résultats s\'afficheront ici.'" />

        <template v-else>
          <section v-if="prochaine" aria-labelledby="titre-prochain">
            <h2 id="titre-prochain" class="titre-section"><CalendarClock aria-hidden="true" />Mon prochain passage</h2>
            <DoctorantSeanceCarte :seance="prochaine" lien />
          </section>

          <section v-for="groupe in groupes" :key="groupe.titre">
            <h2 class="titre-section"><component :is="groupe.icone" aria-hidden="true" />{{ groupe.titre }}</h2>
            <div class="carte-app tableau-app [--colonnes:minmax(0,1fr)_9.5rem_12rem_9.5rem]">
              <div class="tableau-entete" aria-hidden="true"><span>Séance</span><span>Heure</span><span>Lieu</span><span>État</span></div>
              <ul>
                <li v-for="s in groupe.seances" :key="s.id" class="tableau-ligne avec-etat relative transition-colors hover:bg-gray-50" :class="s.statut === 'annulee' ? 'bord-gauche etat-alerte' : ''">
                  <div class="tableau-cellule flex items-start gap-3.5">
                    <AppIcone nom="seances" :date="s.date" class="size-11" />
                    <div class="min-w-0">
                      <NuxtLink :to="`/seances/${s.id}`" class="text-[0.95rem] font-semibold leading-snug text-slate-900 outline-none after:absolute after:inset-0 focus-visible:after:ring-2 focus-visible:after:ring-inset focus-visible:after:ring-brand-500">{{ s.titre }}</NuxtLink>
                      <p class="mt-0.5 text-[0.85rem] leading-snug text-slate-600">{{ precision(s) }}</p>
                      <p class="mt-0.5 text-[0.85rem] leading-snug text-slate-600">{{ formaterJour(s.date) }}</p>
                    </div>
                  </div>
                  <dl class="tableau-montants en-deux">
                    <div class="tableau-cellule"><dt>Heure</dt><dd class="text-start! text-slate-800">{{ monPassage(s) ? `${monPassage(s)!.heure_debut} à ${monPassage(s)!.heure_fin}` : s.heure_debut }}</dd></div>
                    <div class="tableau-cellule"><dt>Lieu</dt><dd class="text-start! text-slate-800">{{ s.lieu || 'À préciser' }}</dd></div>
                  </dl>
                  <div class="tableau-cellule tableau-etat"><DoctorantSeanceEtat :seance="s" /></div>
                </li>
              </ul>
            </div>
          </section>
          <PaginationSimple v-if="data.meta.last_page > 1" :meta="data.meta" @page="p => page = p" />
        </template>
      </div>

      <AppAide titre="Comment ça se passe ?" :etapes="ETAPES" />
    </div>
  </div>
</template>
