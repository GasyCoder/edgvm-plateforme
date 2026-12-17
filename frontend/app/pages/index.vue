<script setup lang="ts">
import { AlertTriangle, CalendarClock, CalendarX2, ClipboardCheck, GraduationCap, MapPin, ReceiptText, TriangleAlert, UserPlus, UserRoundSearch, Users, Wallet } from '@lucide/vue'
import { Button } from '@/components/ui/button'
import { Skeleton } from '@/components/ui/skeleton'
import type { AnneeUniversitaire } from '~/types'

/*
 * Tableau de bord de la scolarité et des membres d'équipe : chiffres de l'année, choses à traiter,
 * graphiques (niveaux, évolution des inscriptions, paiements, équipes, PV, actes). Tout vient de la base ;
 * un membre d'équipe ne voit que ses équipes, sans montants. Le doctorant voit son dossier.
 */
interface SeanceProchaine { id: number, titre: string, type: string, type_libelle: string, date: string, heure_debut: string, lieu: string | null, passages: number, statut: string, statut_libelle: string }
interface RappelPv { doctorant: { id: string, nom_complet: string }, type: string, message: string, en_retard: boolean }
interface TableauDeBord {
  annee: AnneeUniversitaire | null
  doctorants_actifs: number
  inscrits: number
  par_niveau: { D1: number, D2: number, D3: number, derogation: number }
  derogations_sans_decision: number
  doctorants_en_retard: number
  reste_a_recouvrer: number | null
  encaisse_annee: number | null
  versements_a_verifier: number
  actifs_sans_inscription: number
  boursiers: number
  par_equipe: Array<{ id: number, sigle: string, nom: string, doctorants: number }>
  statuts: { actif: number, suspendu: number, abandon: number, diplome: number }
  paiements_situation: { solde: number, partiel: number, a_venir: number, en_retard: number, rien_a_payer: number }
  inscrits_par_annee: Array<{ libelle: string, D1: number, D2: number, D3: number, derogation: number }>
  pv: { a_saisir: number, avis: { valide: number, non_valide: number, ajourne: number, valide_sous_reserve: number }, rappels: RappelPv[], rappels_total: number }
  seances_a_venir: SeanceProchaine[]
  soutenances: { soutenues_annee: number, livres_finaux_deposes: number }
  candidats: { en_attente: number, admis_jury: number, ajourne: number, non_admis: number } | null
  encaissements_par_mois: Array<{ mois: string, valeur: number }> | null
  actes_par_mois: Array<{ mois: string, valeur: number }> | null
}

const { utilisateur, estDoctorant, estSuperAdmin } = useAuth()
const api = useApi()
const { data, status } = useDonnees('tableau-de-bord', () => api<{ data: TableauDeBord }>('/api/tableau-de-bord').then(r => r.data), {
  immediate: !estDoctorant.value,
})
useHead({ title: estDoctorant.value ? 'Accueil' : 'Tableau de bord' })

/* Couleurs validées (validate_palette.js, surface blanche) : niveaux D1 vert clair, D2 bleu, D3 vert forêt, dérogation or */
const NIVEAUX = [
  { cle: 'D1', libelle: 'D1', couleur: '#62bd7d', filtre: 'D1' },
  { cle: 'D2', libelle: 'D2', couleur: '#2f78c4', filtre: 'D2' },
  { cle: 'D3', libelle: 'D3', couleur: '#0f6e4b', filtre: 'D3' },
  { cle: 'derogation', libelle: 'Dérogation', couleur: '#e0a41f', filtre: 'derogation' },
] as const
/* États : vert, or, rouge ; gris neutre pour « à payer » (toujours nommés à côté de la couleur) */
const ETAT = { bon: '#378a49', attention: '#d4ae16', grave: '#c42b2b', neutre: '#8a94a6', vide: '#cbd2dc' }
const MARQUE = '#267058'

const MOIS = new Intl.DateTimeFormat('fr-FR', { month: 'short' })
const MOIS_LONG = new Intl.DateTimeFormat('fr-FR', { month: 'long', year: 'numeric' })
const moisPoints = (liste: Array<{ mois: string, valeur: number }> | null) => (liste ?? []).map(m => {
  const date = new Date(`${m.mois}-01T00:00:00`)
  return { cle: m.mois, libelle: MOIS.format(date).replace('.', ''), detail: MOIS_LONG.format(date), valeurs: { valeur: m.valeur } }
})

const niveaux = computed(() => data.value ? NIVEAUX.map(n => ({ cle: n.cle, libelle: n.libelle, valeur: data.value!.par_niveau[n.cle], couleur: n.couleur, lien: `/doctorants?niveau=${n.filtre}` })) : [])
const evolution = computed(() => (data.value?.inscrits_par_annee ?? []).map(a => ({ cle: a.libelle, libelle: a.libelle, valeurs: { D1: a.D1, D2: a.D2, D3: a.D3, derogation: a.derogation } })))
const equipes = computed(() => (data.value?.par_equipe ?? []).map(e => ({ cle: String(e.id), libelle: e.sigle, detail: e.nom, valeur: e.doctorants, lien: `/doctorants?equipe=${e.id}` })))
const statuts = computed(() => data.value
  ? [
      { cle: 'actif', libelle: 'Actifs', valeur: data.value.statuts.actif, lien: '/doctorants?statut=actif' },
      { cle: 'suspendu', libelle: 'Suspendus', valeur: data.value.statuts.suspendu, lien: '/doctorants?statut=suspendu' },
      { cle: 'abandon', libelle: 'Abandons', valeur: data.value.statuts.abandon, lien: '/doctorants?statut=abandon' },
      { cle: 'diplome', libelle: 'Diplômés', valeur: data.value.statuts.diplome, lien: '/doctorants?statut=diplome' },
    ]
  : [])
const paiements = computed(() => {
  const p = data.value?.paiements_situation
  if (!p) return []
  const lien = (filtre: string) => estSuperAdmin.value ? `/doctorants?statut=actif&paiement=${filtre}` : undefined
  return [
    { cle: 'solde', libelle: 'À jour', valeur: p.solde, couleur: ETAT.bon, lien: lien('a_jour') },
    { cle: 'partiel', libelle: 'Partiel', valeur: p.partiel, couleur: ETAT.attention, lien: lien('partiel') },
    { cle: 'a_venir', libelle: 'À payer', valeur: p.a_venir, couleur: ETAT.neutre, lien: lien('a_payer') },
    { cle: 'en_retard', libelle: 'En retard', valeur: p.en_retard, couleur: ETAT.grave, lien: lien('en_retard') },
    { cle: 'rien_a_payer', libelle: 'Rien à payer', valeur: p.rien_a_payer, couleur: ETAT.vide, lien: lien('rien') },
  ]
})
const avisPv = computed(() => data.value
  ? [
      { cle: 'valide', libelle: 'Validé', valeur: data.value.pv.avis.valide, couleur: ETAT.bon },
      { cle: 'valide_sous_reserve', libelle: 'Validé sous réserve', valeur: data.value.pv.avis.valide_sous_reserve, couleur: ETAT.attention },
      { cle: 'ajourne', libelle: 'Ajourné(e)', valeur: data.value.pv.avis.ajourne ?? 0, couleur: '#dd7a1c' },
      { cle: 'non_valide', libelle: 'Non validé', valeur: data.value.pv.avis.non_valide, couleur: ETAT.grave },
    ]
  : [])
const totalAvis = computed(() => avisPv.value.reduce((s, a) => s + a.valeur, 0))
const candidats = computed(() => data.value?.candidats
  ? [
      { cle: 'en_attente', libelle: 'En attente du jury', valeur: data.value.candidats.en_attente, couleur: MARQUE, lien: '/candidats?etat=en_attente' },
      { cle: 'admis_jury', libelle: 'Admis, à inscrire', valeur: data.value.candidats.admis_jury, couleur: MARQUE, lien: '/candidats?etat=admis_jury' },
      { cle: 'ajourne', libelle: 'Ajournés', valeur: data.value.candidats.ajourne, couleur: MARQUE, lien: '/candidats?etat=ajourne' },
      { cle: 'non_admis', libelle: 'Non admis', valeur: data.value.candidats.non_admis, couleur: MARQUE, lien: '/candidats?etat=non_admis' },
    ]
  : [])
const totalEncaisse = computed(() => (data.value?.encaissements_par_mois ?? []).reduce((s, m) => s + m.valeur, 0))
const totalActes = computed(() => (data.value?.actes_par_mois ?? []).reduce((s, m) => s + m.valeur, 0))

/* À traiter : seulement ce qui demande une action */
const aTraiter = computed(() => {
  const d = data.value
  if (!d) return []
  return [
    { cle: 'versements', icone: ReceiptText, valeur: d.versements_a_verifier, libelle: 'Versements à vérifier', lien: '/paiements?onglet=a_verifier', ton: 'attention' },
    { cle: 'pv', icone: ClipboardCheck, valeur: d.pv.a_saisir, libelle: 'PV à saisir (séances passées)', lien: '/seances?periode=passees', ton: 'attention' },
    { cle: 'inscription', icone: CalendarX2, valeur: d.actifs_sans_inscription, libelle: 'Actifs non inscrits cette année', lien: '/doctorants?sans_inscription=1&statut=actif', ton: 'attention' },
    { cle: 'derogation', icone: TriangleAlert, valeur: d.derogations_sans_decision, libelle: 'Dérogations sans décision', lien: '/doctorants?niveau=derogation', ton: 'grave' },
    { cle: 'retard', icone: Wallet, valeur: d.doctorants_en_retard, libelle: 'En retard de paiement', lien: estSuperAdmin.value ? '/paiements?situation=en_retard' : '/doctorants', ton: 'grave' },
    { cle: 'soutenance', icone: GraduationCap, valeur: d.soutenances.livres_finaux_deposes, libelle: 'Livres finaux déposés, soutenance à programmer', lien: '/seances', ton: 'attention' },
    ...(d.candidats ? [{ cle: 'candidats', icone: UserRoundSearch, valeur: d.candidats.en_attente, libelle: 'Candidats en attente du jury', lien: '/candidats?etat=en_attente', ton: 'attention' }] : []),
  ].filter(e => e.valeur > 0)
})

const dansJours = (date: string) => {
  const jours = Math.round((new Date(`${date}T00:00:00`).getTime() - new Date(new Date().toDateString()).getTime()) / 86400000)
  return jours === 0 ? 'aujourd\'hui' : jours === 1 ? 'demain' : `dans ${jours} jours`
}
const nombre = (v: number) => v.toLocaleString('fr-FR')
const carte = 'rounded-md border border-gray-300 bg-white p-4 sm:p-5'
</script>

<template>
  <AccueilDoctorant v-if="estDoctorant && utilisateur?.doctorant_id" />

  <AppVide v-else-if="estDoctorant" icone="dossier" titre="Dossier en préparation" texte="Votre dossier n'est pas encore relié à votre compte. Contactez la scolarité de l'École." />

  <div v-else>
    <EnTetePage icone="tableau" titre="Tableau de bord" :description="data?.annee ? `Année universitaire ${data.annee.libelle}` : 'Aucune année universitaire en cours'">
      <template v-if="estSuperAdmin" #actions>
        <Button as-child><NuxtLink to="/doctorants/nouveau"><UserPlus /> Nouveau doctorant</NuxtLink></Button>
      </template>
    </EnTetePage>

    <!-- Squelette : tuiles, puis graphiques -->
    <div v-if="status === 'pending' && !data" class="grid gap-6">
      <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <Skeleton v-for="n in 4" :key="n" class="h-28 rounded-md" />
      </div>
      <div class="grid gap-4 lg:grid-cols-2">
        <Skeleton v-for="n in 4" :key="n" class="h-72 rounded-md" />
      </div>
    </div>

    <div v-else-if="data" class="grid gap-6">
      <!-- Chiffres clés -->
      <div class="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
        <NuxtLink to="/doctorants?statut=actif" :class="carte" class="transition-colors hover:border-brand-400">
          <p class="flex items-center gap-2 text-sm text-slate-500"><Users class="size-4 text-brand-600" /> Doctorants actifs</p>
          <p class="mt-2 text-2xl font-bold tabular-nums sm:text-3xl text-brand-900">{{ nombre(data.doctorants_actifs) }}</p>
          <p class="mt-1 text-xs text-slate-400">dont {{ nombre(data.boursiers) }} boursier{{ data.boursiers > 1 ? 's' : '' }}</p>
        </NuxtLink>
        <div :class="carte">
          <p class="text-sm text-slate-500">Inscrits {{ data.annee?.libelle ?? 'cette année' }}</p>
          <p class="mt-2 text-2xl font-bold tabular-nums sm:text-3xl text-brand-900">{{ nombre(data.inscrits) }}</p>
          <div class="mt-1.5 flex flex-wrap gap-1.5">
            <NuxtLink v-for="n in niveaux" :key="n.cle" :to="n.lien" class="inline-flex items-center gap-1 rounded bg-gray-100 px-1.5 py-0.5 text-xs text-slate-600 hover:bg-gray-200">
              <span class="size-2 rounded-sm" :style="{ background: n.couleur }" />{{ n.libelle }} <span class="font-semibold tabular-nums">{{ n.valeur }}</span>
            </NuxtLink>
          </div>
        </div>
        <template v-if="estSuperAdmin">
          <NuxtLink to="/paiements?onglet=journal" :class="carte" class="transition-colors hover:border-brand-400">
            <p class="text-sm text-slate-500">Encaissé cette année</p>
            <p class="mt-2 text-lg font-bold tabular-nums text-leaf-600 sm:text-2xl">{{ formaterMontant(data.encaisse_annee) }}</p>
            <p class="mt-1 text-xs text-slate-400">paiements non annulés</p>
          </NuxtLink>
          <NuxtLink to="/paiements" :class="carte" class="transition-colors hover:border-brand-400">
            <p class="text-sm text-slate-500">Reste à recouvrer</p>
            <p class="mt-2 text-lg font-bold tabular-nums text-brand-900 sm:text-2xl">{{ formaterMontant(data.reste_a_recouvrer) }}</p>
            <p class="mt-1 text-xs" :class="data.doctorants_en_retard ? 'text-destructive' : 'text-slate-400'">{{ nombre(data.doctorants_en_retard) }} doctorant{{ data.doctorants_en_retard > 1 ? 's' : '' }} en retard</p>
          </NuxtLink>
        </template>
        <template v-else>
          <div :class="carte">
            <p class="text-sm text-slate-500">PV d'évaluation à saisir</p>
            <p class="mt-2 text-2xl font-bold tabular-nums sm:text-3xl text-brand-900">{{ nombre(data.pv.a_saisir) }}</p>
            <p class="mt-1 text-xs text-slate-400">séances passées</p>
          </div>
          <div :class="carte">
            <p class="text-sm text-slate-500">En retard de paiement</p>
            <p class="mt-2 text-2xl font-bold tabular-nums sm:text-3xl" :class="data.doctorants_en_retard ? 'text-destructive' : 'text-brand-900'">{{ nombre(data.doctorants_en_retard) }}</p>
            <p class="mt-1 text-xs text-slate-400">doctorants de vos équipes</p>
          </div>
        </template>
      </div>

      <!-- À traiter, séances à venir, rappels des PV -->
      <div class="grid gap-4 lg:grid-cols-3">
        <section :class="carte" aria-labelledby="titre-traiter">
          <h2 id="titre-traiter" class="font-bold text-slate-700">À traiter</h2>
          <p v-if="!aTraiter.length" class="mt-3 text-sm text-leaf-600">Rien en attente. Tout est à jour.</p>
          <ul v-else class="mt-2 divide-y divide-gray-100">
            <li v-for="e in aTraiter" :key="e.cle">
              <NuxtLink :to="e.lien" class="flex items-center gap-3 py-2.5 hover:text-brand-700">
                <component :is="e.icone" class="size-4 flex-none" :class="e.ton === 'grave' ? 'text-destructive' : 'text-sun-700'" />
                <span class="min-w-0 flex-1 text-sm text-slate-600">{{ e.libelle }}</span>
                <span class="text-sm font-bold tabular-nums" :class="e.ton === 'grave' ? 'text-destructive' : 'text-slate-800'">{{ nombre(e.valeur) }}</span>
              </NuxtLink>
            </li>
          </ul>
        </section>

        <section :class="carte" aria-labelledby="titre-seances">
          <div class="flex items-baseline justify-between gap-3">
            <h2 id="titre-seances" class="font-bold text-slate-700">Prochaines séances</h2>
            <NuxtLink to="/seances" class="text-xs font-medium text-brand-700 hover:underline">Toutes</NuxtLink>
          </div>
          <p v-if="!data.seances_a_venir.length" class="mt-3 text-sm text-slate-400">Aucune séance programmée.</p>
          <ul v-else class="mt-2 divide-y divide-gray-100">
            <li v-for="s in data.seances_a_venir" :key="s.id">
              <NuxtLink :to="`/seances/${s.id}`" class="flex items-start gap-3 py-2.5 hover:text-brand-700">
                <span class="flex w-12 flex-none flex-col items-center rounded bg-brand-50 py-1 text-brand-800">
                  <span class="text-[10px] font-semibold uppercase">{{ new Date(`${s.date}T00:00:00`).toLocaleDateString('fr-FR', { month: 'short' }).replace('.', '') }}</span>
                  <span class="text-lg font-bold leading-none tabular-nums">{{ new Date(`${s.date}T00:00:00`).getDate() }}</span>
                </span>
                <span class="min-w-0 flex-1">
                  <span class="block truncate text-sm font-semibold text-slate-700">{{ s.titre }}</span>
                  <span class="flex flex-wrap items-center gap-x-2 text-xs text-slate-400">
                    <span class="inline-flex items-center gap-1"><CalendarClock class="size-3" />{{ s.heure_debut }}, {{ dansJours(s.date) }}</span>
                    <span v-if="s.lieu" class="inline-flex items-center gap-1"><MapPin class="size-3" />{{ s.lieu }}</span>
                  </span>
                </span>
                <span class="flex-none text-xs tabular-nums text-slate-500">{{ s.passages }} passage{{ s.passages > 1 ? 's' : '' }}</span>
              </NuxtLink>
            </li>
          </ul>
        </section>

        <section :class="carte" aria-labelledby="titre-rappels">
          <div class="flex items-baseline justify-between gap-3">
            <h2 id="titre-rappels" class="font-bold text-slate-700">Suites des évaluations</h2>
            <span v-if="data.pv.rappels_total" class="text-xs text-slate-400">{{ data.pv.rappels_total }} rappel{{ data.pv.rappels_total > 1 ? 's' : '' }}</span>
          </div>
          <p v-if="!data.pv.rappels.length" class="mt-3 text-sm text-slate-400">Aucune suite en attente.</p>
          <ul v-else class="mt-2 divide-y divide-gray-100">
            <li v-for="(r, i) in data.pv.rappels" :key="i">
              <NuxtLink :to="`/doctorants/${r.doctorant.id}`" class="flex items-start gap-2.5 py-2.5 hover:text-brand-700">
                <AlertTriangle class="mt-0.5 size-4 flex-none" :class="r.en_retard ? 'text-destructive' : 'text-sun-700'" />
                <span class="min-w-0 flex-1">
                  <span class="block truncate text-sm font-semibold text-slate-700">{{ r.doctorant.nom_complet }}</span>
                  <span class="block text-xs" :class="r.en_retard ? 'text-destructive' : 'text-slate-500'">{{ r.message }}<template v-if="r.en_retard"> Délai dépassé.</template></span>
                </span>
              </NuxtLink>
            </li>
          </ul>
        </section>
      </div>

      <!-- Graphiques -->
      <div class="grid gap-4 lg:grid-cols-2">
        <section :class="carte" aria-labelledby="titre-niveaux">
          <h2 id="titre-niveaux" class="font-bold text-slate-700">Doctorants par niveau</h2>
          <p class="mb-4 text-xs text-slate-400">Année {{ data.annee?.libelle }}, {{ nombre(data.inscrits) }} inscrits</p>
          <GraphiqueBarres :elements="niveaux" parts />
        </section>

        <section :class="carte" aria-labelledby="titre-evolution">
          <h2 id="titre-evolution" class="font-bold text-slate-700">Évolution des inscriptions</h2>
          <p class="mb-4 text-xs text-slate-400">Inscriptions par année universitaire et par niveau</p>
          <GraphiqueColonnes
            :series="NIVEAUX.map(n => ({ cle: n.cle, libelle: n.libelle, couleur: n.couleur }))"
            :points="evolution"
            description="Inscriptions par année universitaire, par niveau"
          />
        </section>

        <section v-if="data.encaissements_par_mois" :class="carte" aria-labelledby="titre-encaissements">
          <h2 id="titre-encaissements" class="font-bold text-slate-700">Encaissements par mois</h2>
          <p class="mb-4 text-xs text-slate-400">{{ formaterMontant(totalEncaisse) }} encaissés depuis la rentrée (montants en Ar)</p>
          <GraphiqueColonnes
            :series="[{ cle: 'valeur', libelle: 'Encaissé', couleur: MARQUE }]"
            :points="moisPoints(data.encaissements_par_mois)"
            :formater="formaterMontant"
            :formater-axe="formaterCompact"
            description="Montants encaissés chaque mois de l'année universitaire"
          />
        </section>

        <section :class="carte" aria-labelledby="titre-paiements">
          <h2 id="titre-paiements" class="font-bold text-slate-700">Situation des paiements</h2>
          <p class="mb-4 text-xs text-slate-400">{{ nombre(data.doctorants_actifs) }} doctorants actifs</p>
          <BarreRepartition :parts="paiements" description="Situation de paiement des doctorants actifs" />
        </section>

        <section :class="carte" aria-labelledby="titre-equipes">
          <h2 id="titre-equipes" class="font-bold text-slate-700">Doctorants actifs par équipe d'accueil</h2>
          <p class="mb-4 text-xs text-slate-400">Survolez un sigle pour le nom de l'équipe</p>
          <GraphiqueBarres :elements="equipes" />
        </section>

        <section :class="carte" aria-labelledby="titre-pv">
          <h2 id="titre-pv" class="font-bold text-slate-700">Avis des comités de suivi</h2>
          <p class="mb-4 text-xs text-slate-400">{{ nombre(totalAvis) }} PV d'évaluation cette année, {{ nombre(data.pv.a_saisir) }} encore à saisir</p>
          <BarreRepartition :parts="avisPv" description="Avis des comités de suivi cette année" />
          <p class="mt-4 flex items-center gap-2 border-t border-gray-100 pt-3 text-sm text-slate-600">
            <GraduationCap class="size-4 text-brand-600" /> {{ nombre(data.soutenances.soutenues_annee) }} thèse{{ data.soutenances.soutenues_annee > 1 ? 's' : '' }} soutenue{{ data.soutenances.soutenues_annee > 1 ? 's' : '' }} cette année
          </p>
        </section>

        <section :class="carte" aria-labelledby="titre-statuts">
          <h2 id="titre-statuts" class="font-bold text-slate-700">Dossiers par statut</h2>
          <p class="mb-4 text-xs text-slate-400">Tous les doctorants, hors candidats</p>
          <GraphiqueBarres :elements="statuts" parts />
        </section>

        <section v-if="data.candidats" :class="carte" aria-labelledby="titre-candidats">
          <h2 id="titre-candidats" class="font-bold text-slate-700">Candidats</h2>
          <p class="mb-4 text-xs text-slate-400">Selon la décision du jury de présentation de projet</p>
          <GraphiqueBarres :elements="candidats" />
        </section>

        <section v-if="data.actes_par_mois" :class="carte" class="lg:col-span-2" aria-labelledby="titre-actes">
          <h2 id="titre-actes" class="font-bold text-slate-700">Actes délivrés par mois</h2>
          <p class="mb-4 text-xs text-slate-400">{{ nombre(totalActes) }} acte{{ totalActes > 1 ? 's' : '' }} non annulé{{ totalActes > 1 ? 's' : '' }} depuis la rentrée</p>
          <GraphiqueColonnes
            :series="[{ cle: 'valeur', libelle: 'Actes', couleur: MARQUE }]"
            :points="moisPoints(data.actes_par_mois)"
            :hauteur="180"
            description="Nombre d'actes délivrés chaque mois de l'année universitaire"
          />
        </section>
      </div>
    </div>
  </div>
</template>
