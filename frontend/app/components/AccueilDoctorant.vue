<script setup lang="ts">
import { ChevronRight, CircleHelp, TriangleAlert } from '@lucide/vue'
import type { Component } from 'vue'
import { Skeleton } from '@/components/ui/skeleton'
import type { MonEspace } from '~/types'

/**
 * Accueil du doctorant, comme une application : une tuile par menu (même icône que dans le menu),
 * avec l'essentiel en un coup d'œil. Le détail s'ouvre dans la page du menu.
 */
const api = useApi()
const { utilisateur } = useAuth()
const { liens } = useNavigation()
const { data: espace, status, error } = useAsyncData('mon-espace', () => api<{ data: MonEspace }>('/api/mon-espace').then(r => r.data), { lazy: true })

const guide = ref<{ demarrer: () => void } | null>(null)

/* Squelette seulement si la réponse tarde */
const lent = ref(false)
onMounted(() => setTimeout(() => { lent.value = true }, 180))

const icone = (vers: string): Component | undefined => liens.value.find(l => l.vers === vers)?.icone

const prenom = computed(() => {
  const nom = espace.value?.doctorant.nom_complet ?? utilisateur.value?.name ?? ''
  const mots = nom.split(' ').filter(m => m && m !== m.toUpperCase())
  return mots[0] ?? nom.split(' ')[0] ?? ''
})

const moment = computed(() => {
  const heure = new Date().getHours()
  return heure < 18 ? 'Bonjour' : 'Bonsoir'
})

const dateCourte = (valeur: string) => new Intl.DateTimeFormat('fr-FR', { day: 'numeric', month: 'short' }).format(new Date(`${valeur}T00:00:00`))
const pluriel = (n: number, mot: string) => `${n} ${mot}${n > 1 ? 's' : ''}`

interface Tuile { cle: string, titre: string, vers: string, valeur: string, detail: string, ton?: 'alerte' | 'ok' }

const tuiles = computed<Tuile[]>(() => {
  const e = espace.value
  if (!e) return []
  const p = e.paiements
  return [
    {
      cle: 'dossier',
      titre: 'Mon dossier',
      vers: '/mon-dossier',
      valeur: e.doctorant.niveau ?? e.doctorant.statut_libelle,
      detail: 'Thèse, inscriptions, identité',
    },
    {
      cle: 'paiements',
      titre: 'Mes paiements',
      vers: '/paiements',
      valeur: p.reste > 0 ? formaterMontant(p.reste) : p.statut_libelle,
      detail: p.en_retard > 0 ? `dont ${formaterMontant(p.en_retard)} en retard` : (p.reste > 0 ? 'Reste à payer' : (p.du === 0 ? 'Aucun frais pour le moment' : 'Tout est réglé')),
      ton: p.en_retard > 0 ? 'alerte' : (p.reste === 0 ? 'ok' : undefined),
    },
    {
      cle: 'seances',
      titre: 'Mes séances',
      vers: '/seances',
      valeur: e.seances.prochaine ? dateCourte(e.seances.prochaine.date) : 'Aucune',
      detail: e.seances.prochaine ? `${e.seances.prochaine.heure}, ${e.seances.prochaine.intitule}` : 'Pas de séance prévue',
    },
    {
      cle: 'actes',
      titre: 'Mes actes',
      vers: '/actes',
      valeur: String(e.actes.valides),
      detail: e.demandes_en_cours ? `${pluriel(e.demandes_en_cours, 'demande')} en cours` : (e.actes.dernier ? e.actes.dernier.titre : 'Attestations et fiches'),
    },
    {
      cle: 'documents',
      titre: 'Documents',
      vers: '/documents',
      valeur: String(e.documents),
      detail: 'Charte, fiches à télécharger',
    },
    {
      cle: 'compte',
      titre: 'Mon compte',
      vers: '/mon-compte',
      valeur: '',
      detail: 'Photo, mot de passe, sécurité',
    },
  ]
})

/* Le guide se lance seul à la première visite, une fois les tuiles affichées. */
watch(espace, async (valeur) => {
  if (valeur && utilisateur.value && !utilisateur.value.guide_vu) {
    await nextTick()
    guide.value?.demarrer()
  }
}, { immediate: true })
</script>

<template>
  <div>
    <EtatVide v-if="error?.statusCode === 404" titre="Dossier en préparation" texte="Votre dossier n'est pas encore relié à votre compte. Contactez la scolarité de l'École." />

    <template v-else>
      <!-- Bonjour -->
      <section class="mb-5 flex items-center gap-4" data-guide="accueil">
        <AvatarCompte v-if="utilisateur" :nom="utilisateur.name" :photo-url="utilisateur.photo_url" class="size-14 text-lg sm:size-16" />
        <div class="min-w-0">
          <h1 class="truncate text-xl font-bold text-slate-700 sm:text-2xl">{{ moment }}{{ prenom ? `, ${prenom}` : '' }}</h1>
          <p v-if="espace" class="mt-0.5 flex flex-wrap items-center gap-x-2 text-sm text-slate-500">
            <span>{{ espace.doctorant.matricule }}</span>
            <template v-if="espace.doctorant.niveau"><span aria-hidden="true">·</span><span class="font-semibold text-brand-700">{{ espace.doctorant.niveau }}</span></template>
            <template v-if="espace.doctorant.equipe"><span aria-hidden="true">·</span><span>{{ espace.doctorant.equipe }}</span></template>
            <template v-if="espace.doctorant.annee"><span aria-hidden="true">·</span><span>{{ espace.doctorant.annee }}</span></template>
          </p>
          <Skeleton v-else-if="lent" class="mt-1.5 h-4 w-52" />
        </div>
      </section>

      <!-- Ce qui demande une action -->
      <NuxtLink
        v-if="espace && espace.paiements.en_retard > 0"
        to="/paiements"
        class="mb-4 flex items-center gap-3 rounded-xl border border-destructive/30 bg-destructive/5 px-4 py-3 text-sm text-destructive"
      >
        <TriangleAlert class="size-5 flex-none" aria-hidden="true" />
        <span class="min-w-0 flex-1"><span class="font-semibold">{{ formaterMontant(espace.paiements.en_retard) }} en retard.</span> Réglez-les auprès de la scolarité.</span>
        <ChevronRight class="size-4 flex-none" aria-hidden="true" />
      </NuxtLink>

      <!-- Tuiles -->
      <div v-if="espace" class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-3 lg:gap-6">
        <NuxtLink
          v-for="tuile in tuiles"
          :key="tuile.cle"
          :to="tuile.vers"
          :data-guide="`tuile-${tuile.cle}`"
          class="group flex min-h-36 flex-col rounded-2xl border border-gray-200 bg-card p-4 shadow-xs transition active:scale-[0.98] hover:border-brand-300 hover:shadow-sm sm:min-h-40 sm:p-5 lg:min-h-52 lg:p-7"
        >
          <div class="flex items-start justify-between">
            <span
              class="flex size-11 items-center justify-center rounded-xl lg:size-14 lg:rounded-2xl"
              :class="tuile.ton === 'alerte' ? 'bg-destructive/10 text-destructive' : 'bg-brand-50 text-brand-700'"
            >
              <component :is="icone(tuile.vers)" class="size-5 lg:size-7" aria-hidden="true" />
            </span>
            <ChevronRight class="size-4 text-slate-300 transition group-hover:translate-x-0.5 group-hover:text-brand-600" aria-hidden="true" />
          </div>
          <span class="mt-4 text-sm font-semibold text-slate-700 lg:mt-6 lg:text-base">{{ tuile.titre }}</span>
          <span
            v-if="tuile.valeur"
            class="truncate text-lg font-bold leading-tight sm:text-xl lg:text-2xl"
            :class="tuile.ton === 'alerte' ? 'text-destructive' : tuile.ton === 'ok' ? 'text-leaf-600' : 'text-brand-800'"
          >{{ tuile.valeur }}</span>
          <span class="mt-0.5 line-clamp-2 text-xs text-slate-500 lg:text-sm">{{ tuile.detail }}</span>
        </NuxtLink>
      </div>
      <div v-else-if="status === 'pending' && lent" class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-3 lg:gap-6" aria-hidden="true">
        <Skeleton v-for="n in 6" :key="n" class="h-36 rounded-2xl sm:h-40 lg:h-52" />
      </div>
      <p v-else-if="error" class="text-sm text-destructive">Impossible de charger votre espace. Réessayez dans un instant.</p>

      <button
        v-if="espace"
        type="button"
        class="mx-auto mt-6 flex items-center gap-1.5 rounded-full px-3 py-2 text-sm text-slate-500 hover:bg-gray-100 hover:text-brand-700"
        @click="guide?.demarrer()"
      >
        <CircleHelp class="size-4" aria-hidden="true" /> Revoir le guide
      </button>
    </template>

    <GuideBienvenue ref="guide" />
  </div>
</template>
