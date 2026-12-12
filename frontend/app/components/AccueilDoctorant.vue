<script setup lang="ts">
import { CheckCheck, CircleHelp, Inbox, TriangleAlert } from '@lucide/vue'
import { Skeleton } from '@/components/ui/skeleton'
import type { MonEspace } from '~/types'
import type { NomIcone } from '~/components/app/Icone.vue'

/**
 * Accueil du doctorant, comme l'écran d'un téléphone : carte de doctorat, ce qui est à suivre,
 * puis une grande carte par menu avec l'essentiel. Le détail s'ouvre dans la page du menu.
 */
const api = useApi()
const { utilisateur } = useAuth()
const { data: espace, status, error } = useAsyncData('mon-espace', () => api<{ data: MonEspace }>('/api/mon-espace').then(r => r.data), { lazy: true })

const guide = ref<{ demarrer: () => void } | null>(null)

/* Squelette seulement si la réponse tarde */
const lent = ref(false)
onMounted(() => setTimeout(() => { lent.value = true }, 180))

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
const aujourdhui = new Intl.DateTimeFormat('fr-FR', { weekday: 'long', day: 'numeric', month: 'long' }).format(new Date())
const pluriel = (n: number, mot: string) => `${n} ${mot}${n > 1 ? 's' : ''}`

interface Tuile { cle: NomIcone, titre: string, vers: string, valeur: string, detail: string, ton?: 'alerte' | 'ok' }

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

const reperes = computed(() => {
  const d = espace.value?.doctorant
  return d ? [{ libelle: 'Équipe', valeur: d.equipe ?? 'Non précisée' }, { libelle: 'Année', valeur: d.annee ?? 'Non inscrit' }, { libelle: 'Statut', valeur: d.statut_libelle }] : []
})
const rienASuivre = computed(() => {
  const e = espace.value
  return !!e && !e.paiements.en_retard && !e.seances.prochaine && !e.demandes_en_cours
})

/* Le guide se lance seul à la première visite, une fois les cartes affichées ; « ?guide=1 » (Mon compte) le relance. */
const route = useRoute()
watch(espace, async (valeur) => {
  const demande = route.query.guide === '1'
  if (valeur && utilisateur.value && (demande || !utilisateur.value.guide_vu)) {
    if (demande) await navigateTo({ query: {} }, { replace: true })
    await nextTick()
    guide.value?.demarrer()
  }
}, { immediate: true })
</script>

<template>
  <div>
    <AppVide v-if="error?.statusCode === 404" icone="dossier" titre="Dossier en préparation" texte="Votre dossier n'est pas encore relié à votre compte. Contactez la scolarité de l'École." />

    <template v-else>
      <header class="mb-5 px-1 lg:mb-7" data-guide="accueil">
        <p class="text-sm font-medium text-slate-500 first-letter:uppercase">{{ aujourdhui }}</p>
        <h1 class="truncate text-[1.9rem] font-extrabold leading-tight tracking-tight text-slate-800 lg:text-4xl">{{ moment }}{{ prenom ? `, ${prenom}` : '' }}</h1>
      </header>

      <template v-if="espace">
        <div class="mb-7 grid gap-5 lg:mb-9 lg:grid-cols-[minmax(0,27rem)_minmax(0,1fr)] lg:gap-6">
          <NuxtLink to="/mon-dossier" class="flex rounded-3xl transition active:scale-[0.985]" aria-label="Ouvrir mon dossier">
            <AppCartePass :nom="espace.doctorant.nom_complet" :matricule="espace.doctorant.matricule" :photo-url="utilisateur?.photo_url" :niveau="espace.doctorant.niveau" :reperes="reperes" />
          </NuxtLink>

          <AppGroupe class="self-start" titre="À suivre">
            <AppLigne
              v-if="espace.paiements.en_retard > 0"
              vers="/paiements"
              :icone="TriangleAlert"
              teinte="rouge"
            >
              <span class="block text-[0.95rem] font-semibold text-destructive">{{ formaterMontant(espace.paiements.en_retard) }} en retard</span>
              <span class="block text-[0.8rem] text-slate-500">À régler auprès de la scolarité</span>
            </AppLigne>
            <AppLigne v-if="espace.seances.prochaine" :vers="`/seances/${espace.seances.prochaine.id}`">
              <template #avant><AppIcone nom="seances" :date="espace.seances.prochaine.date" class="size-11" /></template>
              <span class="line-clamp-2 text-[0.95rem] font-semibold leading-snug text-slate-800">{{ espace.seances.prochaine.intitule }}</span>
              <span class="mt-0.5 block text-[0.8rem] text-slate-500"><span class="font-semibold text-brand-700">{{ formaterDelai(espace.seances.prochaine.date) }}</span>, {{ espace.seances.prochaine.heure }}{{ espace.seances.prochaine.lieu ? `, ${espace.seances.prochaine.lieu}` : '' }}</span>
            </AppLigne>
            <AppLigne v-if="espace.demandes_en_cours" vers="/actes" :icone="Inbox" teinte="bleu" :titre="`${pluriel(espace.demandes_en_cours, 'demande')} de document en cours`" detail="Vous serez prévenu dès qu'un document est prêt" />
            <AppLigne v-if="rienASuivre" :icone="CheckCheck" teinte="vert" titre="Tout est en ordre" detail="Aucun retard, aucune séance prévue pour le moment" />
          </AppGroupe>
        </div>

        <div class="grid grid-cols-2 gap-3.5 sm:gap-5 lg:grid-cols-3 lg:gap-6">
          <NuxtLink
            v-for="tuile in tuiles"
            :key="tuile.cle"
            :to="tuile.vers"
            :data-guide="`tuile-${tuile.cle}`"
            class="carte-app group flex min-h-44 flex-col p-4 transition duration-200 active:scale-[0.97] hover:-translate-y-0.5 sm:p-5 lg:min-h-56 lg:p-7"
          >
            <span class="relative w-fit">
              <AppIcone :nom="tuile.cle" :date="tuile.cle === 'seances' ? espace.seances.prochaine?.date : null" class="size-16 lg:size-20" />
              <span v-if="tuile.ton === 'alerte'" class="absolute -right-1.5 -top-1.5 flex size-5.5 items-center justify-center rounded-full bg-[#e0352b] text-xs font-extrabold text-[#fff] shadow-[0_0_0_2px_var(--color-white)]" aria-hidden="true">!</span>
            </span>
            <span class="mt-4 text-[0.8rem] font-semibold text-slate-500 lg:mt-7 lg:text-sm">{{ tuile.titre }}</span>
            <span
              v-if="tuile.valeur"
              class="truncate text-[1.15rem] font-extrabold leading-tight tracking-tight sm:text-xl lg:text-2xl"
              :class="tuile.ton === 'alerte' ? 'text-destructive' : tuile.ton === 'ok' ? 'text-leaf-600' : 'text-slate-800'"
            >{{ tuile.valeur }}</span>
            <span class="mt-0.5 line-clamp-2 text-xs leading-snug text-slate-500 lg:text-sm">{{ tuile.detail }}</span>
          </NuxtLink>
        </div>

        <button
          type="button"
          class="mx-auto mt-7 flex items-center gap-1.5 rounded-full px-4 py-2 text-sm font-medium text-slate-500 hover:bg-gray-100 hover:text-brand-700"
          @click="guide?.demarrer()"
        >
          <CircleHelp class="size-4" aria-hidden="true" /> Revoir le guide
        </button>
      </template>

      <div v-else-if="status === 'pending' && lent" class="grid gap-7" aria-hidden="true">
        <div class="grid gap-5 lg:grid-cols-[minmax(0,27rem)_minmax(0,1fr)]"><Skeleton class="h-52 rounded-3xl" /><Skeleton class="h-32 rounded-3xl" /></div>
        <div class="grid grid-cols-2 gap-3.5 sm:gap-5 lg:grid-cols-3 lg:gap-6"><Skeleton v-for="n in 6" :key="n" class="h-44 rounded-3xl lg:h-56" /></div>
      </div>
      <p v-else-if="error" class="px-1 text-sm text-destructive">Impossible de charger votre espace. Réessayez dans un instant.</p>
    </template>

    <GuideBienvenue ref="guide" />
  </div>
</template>
