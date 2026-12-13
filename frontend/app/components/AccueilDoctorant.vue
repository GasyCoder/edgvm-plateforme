<script setup lang="ts">
import { CalendarDays, CheckCheck, CircleHelp, Inbox, TriangleAlert } from '@lucide/vue'
import { Skeleton } from '@/components/ui/skeleton'
import type { MonEspace } from '~/types'
import type { NomIcone } from '~/components/app/Icone.vue'

/**
 * Accueil du doctorant : ce qui est à suivre et une carte par menu avec l'essentiel. Le détail s'ouvre dans la page du menu.
 * Tout tient dans l'écran sans défilement, du téléphone au grand écran (grille : « .accueil » dans espace-app.css).
 */
const api = useApi()
const { utilisateur } = useAuth()
const { data: espace, status, error } = useDonnees('mon-espace', () => api<{ data: MonEspace }>('/api/mon-espace').then(r => r.data))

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

interface Tuile { cle: NomIcone, titre: string, vers: string, resume: string, detail: string, ton?: 'alerte' }

const tuiles = computed<Tuile[]>(() => {
  const e = espace.value
  if (!e) return []
  const p = e.paiements
  const s = e.seances.prochaine
  return [
    {
      cle: 'dossier',
      titre: 'Mon dossier',
      vers: '/mon-dossier',
      resume: [e.doctorant.niveau ?? e.doctorant.statut_libelle, e.doctorant.annee].filter(Boolean).join(', '),
      detail: 'Thèse, inscriptions, pièces',
    },
    {
      cle: 'paiements',
      titre: 'Mes paiements',
      vers: '/paiements',
      resume: p.en_retard > 0 ? `${formaterMontant(p.en_retard)} en retard` : p.reste > 0 ? `${formaterMontant(p.reste)} à payer` : p.du === 0 ? 'Aucun frais' : 'Tout est réglé',
      detail: e.versements_en_cours ? `${pluriel(e.versements_en_cours, 'versement')} en vérification` : p.en_retard > 0 ? `Reste à payer : ${formaterMontant(p.reste)}` : 'Frais, versements et reçus',
      ton: p.en_retard > 0 ? 'alerte' : undefined,
    },
    {
      cle: 'seances',
      titre: 'Mes séances',
      vers: '/seances',
      resume: s ? `${dateCourte(s.date)}, ${s.heure}` : 'Aucune prévue',
      detail: s ? s.intitule : 'Passages et soutenances',
    },
    {
      cle: 'actes',
      titre: 'Mes actes',
      vers: '/actes',
      resume: e.actes.valides ? pluriel(e.actes.valides, 'acte') : 'Aucun acte',
      detail: e.demandes_en_cours ? `${pluriel(e.demandes_en_cours, 'demande')} en cours` : 'Attestations et fiches signées',
    },
    {
      cle: 'documents',
      titre: 'Documents',
      vers: '/documents',
      resume: e.documents ? pluriel(e.documents, 'document') : 'Aucun document',
      detail: 'Charte, fiches à télécharger',
    },
    {
      cle: 'compte',
      titre: 'Mon compte',
      vers: '/mon-compte',
      resume: 'Profil et sécurité',
      detail: 'Photo, mot de passe',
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
  <div class="flex flex-1 flex-col">
    <AppVide v-if="error?.statusCode === 404" icone="dossier" titre="Dossier en préparation" texte="Votre dossier n'est pas encore relié à votre compte. Contactez la scolarité de l'École." />
    <p v-else-if="error" class="text-sm text-destructive">Impossible de charger votre espace. Réessayez dans un instant.</p>

    <div v-else class="accueil">
      <header class="flex items-center justify-between gap-3" data-guide="accueil">
        <div class="min-w-0">
          <h1 class="truncate text-xl font-semibold leading-tight text-slate-800 lg:text-2xl">{{ moment }}{{ prenom ? `, ${prenom}` : '' }}</h1>
          <p class="mt-0.5 truncate text-sm text-slate-500 first-letter:uppercase">{{ aujourdhui }}</p>
        </div>
        <button v-if="espace" type="button" class="inline-flex h-10 flex-none items-center gap-2 rounded-full px-3 text-sm font-medium text-slate-500 outline-none transition-colors hover:bg-gray-100 hover:text-brand-800 focus-visible:ring-2 focus-visible:ring-brand-500" aria-label="Revoir le guide" @click="guide?.demarrer()">
          <CircleHelp class="size-5" aria-hidden="true" /><span class="max-sm:hidden">Revoir le guide</span>
        </button>
      </header>

      <template v-if="espace">
        <NuxtLink to="/mon-dossier" class="accueil-identite rounded-xl outline-none focus-visible:ring-2 focus-visible:ring-brand-500" aria-label="Ouvrir mon dossier">
          <AppCartePass class="carte-lien" :nom="espace.doctorant.nom_complet" :matricule="espace.doctorant.matricule" :photo-url="utilisateur?.photo_url" :niveau="espace.doctorant.niveau" :reperes="reperes" />
        </NuxtLink>

        <AppGroupe class="accueil-suivi" titre="À suivre">
          <AppLigne v-if="espace.paiements.en_retard > 0" vers="/paiements" :icone="TriangleAlert" teinte="alerte" :titre="`${formaterMontant(espace.paiements.en_retard)} en retard`" detail="À régler auprès de la scolarité" />
          <AppLigne v-if="espace.seances.prochaine" :vers="`/seances/${espace.seances.prochaine.id}`" :icone="CalendarDays" teinte="marque">
            <span class="block truncate text-[0.95rem] font-medium leading-snug text-slate-800">{{ espace.seances.prochaine.intitule }}</span>
            <span class="mt-0.5 block truncate text-[0.8rem] text-slate-500">{{ formaterDelai(espace.seances.prochaine.date) }}, {{ espace.seances.prochaine.heure }}{{ espace.seances.prochaine.lieu ? `, ${espace.seances.prochaine.lieu}` : '' }}</span>
          </AppLigne>
          <AppLigne v-if="espace.demandes_en_cours" vers="/actes?onglet=demandes" :icone="Inbox" teinte="attention" :titre="`${pluriel(espace.demandes_en_cours, 'demande')} en cours`" detail="Vous serez prévenu quand c'est prêt" />
          <AppLigne v-if="rienASuivre" :icone="CheckCheck" teinte="positif" titre="Tout est en ordre" detail="Aucun retard, aucune séance prévue" />
        </AppGroupe>

        <nav class="accueil-menus" aria-label="Menus">
          <NuxtLink
            v-for="tuile in tuiles"
            :key="tuile.cle"
            :to="tuile.vers"
            :data-guide="`tuile-${tuile.cle}`"
            class="carte-app carte-lien tuile-app bord-bas outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
            :class="tuile.ton === 'alerte' ? 'etat-alerte' : 'etat-marque'"
          >
            <AppIcone :nom="tuile.cle" :date="tuile.cle === 'seances' ? espace.seances.prochaine?.date : null" class="tuile-icone" />
            <span class="block min-w-0">
              <span class="block truncate text-[0.95rem] font-semibold leading-snug text-slate-800 lg:text-base">{{ tuile.titre }}</span>
              <span class="block truncate text-[0.8rem] leading-snug max-[359px]:text-[0.7rem] lg:text-sm" :class="tuile.ton === 'alerte' ? 'font-medium text-destructive' : 'text-slate-600'">{{ tuile.resume }}</span>
              <span class="accueil-detail truncate text-[0.8rem] text-slate-500">{{ tuile.detail }}</span>
            </span>
          </NuxtLink>
        </nav>
      </template>

      <template v-else-if="status === 'pending' && lent">
        <Skeleton class="accueil-identite h-32 rounded-xl" aria-hidden="true" />
        <Skeleton class="accueil-suivi h-14 rounded-xl lg:h-44" aria-hidden="true" />
        <div class="accueil-menus" aria-hidden="true"><Skeleton v-for="n in 6" :key="n" class="rounded-xl" /></div>
      </template>
    </div>

    <GuideBienvenue ref="guide" />
  </div>
</template>
