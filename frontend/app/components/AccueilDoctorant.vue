<script setup lang="ts">
import { CalendarDays, Check, CheckCheck, ChevronRight, CircleHelp, Clock, GraduationCap, Inbox, ReceiptText, TriangleAlert } from '@lucide/vue'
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
      resume: [e.doctorant.niveau ?? e.doctorant.statut_libelle, e.doctorant.annee, e.doctorant.resultat_en_cours && 'résultats en cours'].filter(Boolean).join(', '),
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
      resume: e.documents ? pluriel(e.documents, 'document') : 'Programmes et liste',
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
  return !!e && !e.paiements.en_retard && !e.seances.prochaine && !e.demandes_en_cours && !e.versements_en_cours && !e.evaluation_en_attente
})

/* Parcours du doctorat : D1, D2, D3 puis soutenance ; une dérogation reste sur l'étape D3, un docteur a tout franchi. */
const ETAPES = ['D1', 'D2', 'D3', 'Soutenance'] as const
const etapeCourante = computed(() => {
  const d = espace.value?.doctorant
  if (!d) return -1
  if (d.statut === 'diplome') return ETAPES.length
  return d.niveau === 'Dérogation' ? 2 : ETAPES.indexOf(d.niveau as typeof ETAPES[number])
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
          <AppCartePass class="carte-lien" :nom="espace.doctorant.nom_complet" :matricule="espace.doctorant.matricule" :photo-url="utilisateur?.photo_url" :niveau="espace.doctorant.niveau" :resultat-en-cours="espace.doctorant.resultat_en_cours" :reperes="reperes" />
        </NuxtLink>

        <AppGroupe class="accueil-suivi" titre="À suivre">
          <AppLigne v-if="espace.paiements.en_retard > 0" vers="/paiements" :icone="TriangleAlert" teinte="alerte" :titre="`${formaterMontant(espace.paiements.en_retard)} en retard`" detail="À régler auprès de la scolarité" />
          <AppLigne v-if="espace.seances.prochaine" :vers="`/seances/${espace.seances.prochaine.id}`" :icone="CalendarDays" teinte="marque">
            <span class="block truncate text-[0.95rem] font-medium leading-snug text-slate-800">{{ espace.seances.prochaine.intitule }}</span>
            <span class="mt-0.5 block truncate text-[0.8rem] text-slate-500">{{ formaterDelai(espace.seances.prochaine.date) }}, {{ espace.seances.prochaine.heure }}{{ espace.seances.prochaine.lieu ? `, ${espace.seances.prochaine.lieu}` : '' }}</span>
          </AppLigne>
          <AppLigne v-if="espace.evaluation_en_attente" vers="/mon-dossier" :icone="Clock" teinte="attention" titre="Évaluation : résultats en cours" detail="L'École vous préviendra de votre résultat" />
          <AppLigne v-if="espace.demandes_en_cours" vers="/actes?onglet=demandes" :icone="Inbox" teinte="attention" :titre="`${pluriel(espace.demandes_en_cours, 'demande')} en cours`" detail="Vous serez prévenu quand c'est prêt" />
          <AppLigne v-if="espace.versements_en_cours" vers="/paiements" :icone="ReceiptText" teinte="attention" :titre="`${pluriel(espace.versements_en_cours, 'reçu')} en vérification`" detail="La scolarité vérifie votre versement" />
          <AppLigne v-if="rienASuivre" :icone="CheckCheck" teinte="positif" titre="Tout est en ordre" detail="Aucun retard, aucune séance prévue" />
        </AppGroupe>

        <div class="accueil-principal">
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

        <!-- Ma thèse : sujet et étape du doctorat, quand la hauteur de l'écran le permet -->
        <section class="accueil-these carte-app overflow-hidden" aria-labelledby="titre-these">
          <NuxtLink to="/mon-dossier" class="carte-lien flex items-center gap-3 px-4 py-3 outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-brand-500">
            <span class="min-w-0 flex-1">
              <span id="titre-these" class="flex items-center gap-1.5 text-xs text-slate-500"><GraduationCap class="size-4 text-brand-600" aria-hidden="true" /> Ma thèse</span>
              <span class="accueil-sujet mt-0.5 block text-[0.95rem] font-medium leading-snug text-slate-800">{{ espace.doctorant.sujet_these || 'Sujet pas encore enregistré' }}</span>
            </span>
            <ChevronRight class="size-4 flex-none text-slate-400" aria-hidden="true" />
          </NuxtLink>
          <ol class="grid grid-cols-4 border-t border-gray-200" aria-label="Étapes du doctorat">
            <li
              v-for="(etape, i) in ETAPES"
              :key="etape"
              class="flex min-w-0 flex-col items-center gap-1 border-gray-200 px-1 py-2 text-center not-last:border-e lg:flex-row lg:gap-2 lg:px-4 lg:py-2.5 lg:text-start"
              :aria-current="i === etapeCourante ? 'step' : undefined"
            >
              <span
                class="flex size-6 flex-none items-center justify-center rounded-full text-xs font-semibold tabular-nums"
                :class="i < etapeCourante ? 'bg-brand-600 text-white' : i === etapeCourante ? 'bg-brand-50 text-brand-800 ring-2 ring-brand-600' : 'bg-gray-100 text-slate-400'"
              >
                <Check v-if="i < etapeCourante" class="size-3.5" :stroke-width="3" aria-hidden="true" />
                <template v-else>{{ i + 1 }}</template>
              </span>
              <span class="min-w-0 max-w-full">
                <span class="block truncate text-xs lg:text-sm" :class="i === etapeCourante ? 'font-semibold text-slate-800' : i < etapeCourante ? 'text-slate-700' : 'text-slate-400'">{{ etape }}</span>
                <span v-if="i === etapeCourante" class="hidden truncate text-xs text-brand-700 lg:block">{{ espace.doctorant.niveau === 'Dérogation' ? 'Dérogation' : 'En cours' }}</span>
              </span>
            </li>
          </ol>
        </section>
        </div>
      </template>

      <template v-else-if="status === 'pending' && lent">
        <Skeleton class="accueil-identite h-32 rounded-xl" aria-hidden="true" />
        <Skeleton class="accueil-suivi h-14 rounded-xl lg:h-44" aria-hidden="true" />
        <div class="accueil-principal"><div class="accueil-menus" aria-hidden="true"><Skeleton v-for="n in 6" :key="n" class="rounded-xl" /></div></div>
      </template>
    </div>

    <GuideBienvenue ref="guide" />
  </div>
</template>
