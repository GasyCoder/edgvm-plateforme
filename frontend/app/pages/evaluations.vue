<script setup lang="ts">
import { Award, BellRing, Clock, ClipboardList, FileText, FolderOpen, GraduationCap, Loader2, Lock, LockOpen, MailCheck, Pencil, Search, Send, TriangleAlert, UserRound, X } from '@lucide/vue'
import { useDebounceFn } from '@vueuse/core'
import { toast } from 'vue-sonner'
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from '@/components/ui/alert-dialog'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { Input } from '@/components/ui/input'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import type { Evaluation, Pagine, ProcesVerbal } from '~/types'

/*
 * Trois publics bien séparés :
 * - Doctorants : résultats des PV d'évaluation (cloche et e-mail, fiche d'évaluation signée, directeur en copie), suites prévues par la fiche ;
 * - Candidats : décisions du jury sur les projets de thèse (évaluation, admission ou information) ;
 * - Soutenances : mention, remarques et PV signé du jury, à saisir une fois la thèse soutenue.
 * Un résultat ou une décision déjà envoyé se renvoie à tout moment.
 */
definePageMeta({ roles: ['super_admin'] })
useHead({ title: 'Évaluations' })

const route = useRoute()
const router = useRouter()
const api = useApi()
const { equipes } = useReferentiels()
const { rafraichir: rafraichirPastille } = useEvaluations()
onMounted(rafraichirPastille)

const ONGLETS = [
  { valeur: 'a_notifier', libelle: 'À notifier', icone: BellRing },
  { valeur: 'notifies', libelle: 'Notifiés', icone: MailCheck },
  { valeur: 'suites', libelle: 'Suites en attente', icone: ClipboardList },
] as const

const filtres = computed(() => ({
  onglet: (route.query.onglet as string) || 'a_notifier',
  recherche: (route.query.recherche as string) || '',
  equipe: (route.query.equipe as string) || 'toutes',
  niveau: (route.query.niveau as string) || 'tous',
  avis: (route.query.avis as string) || 'tous',
  admis: (route.query.admis as string) || 'tous',
  page: Number(route.query.page) || 1,
}))

/* L'onglet Candidatures a sa propre recherche : elle ne filtre pas les compteurs des PV */
const pourCandidatures = computed(() => filtres.value.onglet === 'candidatures')
const pourSoutenances = computed(() => filtres.value.onglet === 'soutenances')
/* Ces deux publics ont leur propre liste : la liste des PV ne suit plus l'adresse */
const horsPv = computed(() => pourCandidatures.value || pourSoutenances.value)
const { data, status, refresh } = useDonnees('evaluations', () => api<Pagine<Evaluation> & { compteurs: Record<string, number>, envoi?: EtatEnvoi }>('/api/evaluations', {
  query: {
    onglet: horsPv.value ? 'a_notifier' : filtres.value.onglet,
    recherche: !horsPv.value && filtres.value.recherche ? filtres.value.recherche : undefined,
    equipe: filtres.value.equipe !== 'toutes' ? filtres.value.equipe : undefined,
    niveau: filtres.value.niveau !== 'tous' ? filtres.value.niveau : undefined,
    avis: filtres.value.avis !== 'tous' ? filtres.value.avis : undefined,
    admis: filtres.value.admis !== 'tous' ? filtres.value.admis : undefined,
    page: horsPv.value ? 1 : filtres.value.page,
  },
}), { watch: [() => horsPv.value ? 'autres' : JSON.stringify(route.query)] })

/* Verrou de l'envoi des résultats : posé pendant les évaluations, personne ne peut notifier (refusé aussi par l'API) */
interface EtatEnvoi { bloque: boolean, le: string | null, par: string | null }
const envoiBloque = computed(() => data.value?.envoi?.bloque === true)
const reglageEnvoi = ref(false)
const confirmationEnvoi = ref(false)
async function reglerEnvoi(bloque: boolean) {
  reglageEnvoi.value = true
  try {
    const reponse = await api<{ data: EtatEnvoi, message: string }>('/api/evaluations/envoi', { method: 'PUT', body: { bloque } })
    toast.success(reponse.message)
    if (data.value) data.value = { ...data.value, envoi: reponse.data }
    refresh()
  }
  catch (e) {
    toast.error(messageErreur(e))
  }
  finally {
    reglageEnvoi.value = false
  }
}

const PAR_DEFAUT: Record<string, string> = { onglet: 'a_notifier', equipe: 'toutes', niveau: 'tous', avis: 'tous', admis: 'tous' }
function filtrer(valeurs: Record<string, string | number | undefined>) {
  const fusion: Record<string, unknown> = { ...route.query, page: undefined, ...valeurs }
  const query = Object.fromEntries(Object.entries(fusion)
    .filter(([cle, v]) => v !== undefined && v !== '' && PAR_DEFAUT[cle] !== v)
    .map(([k, v]) => [k, String(v)]))
  router.replace({ query })
}

const recherche = ref(filtres.value.recherche)
watch(recherche, useDebounceFn((terme: string) => filtrer({ recherche: terme.trim() || undefined }), 350))

/* Changer d'onglet repart d'une liste sans filtre (les candidatures ont les leurs) */
function choisirOnglet(onglet: string) {
  recherche.value = ''
  router.replace({ query: onglet === 'a_notifier' ? {} : { onglet } })
}

/* Onglet des doctorants, lié à l'adresse */
const ongletDoctorants = computed({
  get: () => filtres.value.onglet as typeof ONGLETS[number]['valeur'],
  set: (valeur: string) => choisirOnglet(valeur),
})

/* Public affiché : doctorants (PV), candidats (décisions du jury) ou soutenances, chacun avec ses onglets */
const PUBLICS = [
  { valeur: 'doctorants', libelle: 'Doctorants', icone: GraduationCap, court: 'Résultats des PV et suites' },
  { valeur: 'candidats', libelle: 'Candidats', icone: UserRound, court: 'Décisions sur les projets' },
  { valeur: 'soutenances', libelle: 'Soutenances', icone: Award, court: 'Mention et PV du jury' },
] as const
const publicActif = computed(() => pourCandidatures.value ? 'candidats' : pourSoutenances.value ? 'soutenances' : 'doctorants')
const aTraiter = computed(() => ({ doctorants: data.value?.compteurs.a_notifier, candidats: data.value?.compteurs.candidatures, soutenances: data.value?.compteurs.soutenances }))
function choisirPublic(valeur: 'doctorants' | 'candidats' | 'soutenances') {
  if (valeur === publicActif.value) return
  choisirOnglet(valeur === 'candidats' ? 'candidatures' : valeur === 'soutenances' ? 'soutenances' : 'a_notifier')
}

/* Export de tout l'onglet : mêmes filtres que la liste affichée */
const filtresExport = computed(() => Object.fromEntries(['onglet', 'recherche', 'equipe', 'niveau', 'avis', 'admis'].map(cle => [cle, route.query[cle] as string | undefined])))
const filtresActifs = computed(() => ['recherche', 'equipe', 'niveau', 'avis', 'admis'].some(cle => route.query[cle]))
function effacer() {
  recherche.value = ''
  filtrer({ recherche: undefined, equipe: undefined, niveau: undefined, avis: undefined, admis: undefined })
}

/* Sélection pour l'envoi groupé (vidée à chaque changement de page ou de filtre) */
const selection = ref<number[]>([])
watch(() => route.query, () => { selection.value = [] })
const lignes = computed(() => data.value?.data ?? [])
const toutCoche = computed<boolean | 'indeterminate'>(() => lignes.value.length > 0 && lignes.value.every(e => selection.value.includes(e.id)) ? true : selection.value.length ? 'indeterminate' : false)
function cocherTout(valeur: boolean | 'indeterminate') {
  selection.value = valeur === true ? lignes.value.map(e => e.id) : []
}
function cocher(id: number, valeur: boolean | 'indeterminate') {
  selection.value = valeur === true ? [...selection.value, id] : selection.value.filter(i => i !== id)
}

/* Liste à imprimer : les lignes cochées, sinon les doctorants évalués pendant les séances choisies, notifiés ou non */
const listeOuverte = ref(false)
const cochees = computed(() => lignes.value.filter(e => selection.value.includes(e.id)).map(e => ({ id: e.doctorant.id, nom: e.doctorant.nom_complet, detail: e.doctorant.equipe ?? undefined })))

/* Sélection déjà envoyée (et pas modifiée depuis) : le bouton dit « Renvoyer » */
const dejaEnvoyes = computed(() => lignes.value.filter(e => selection.value.includes(e.id)).every(e => e.notifie_le && !e.a_renvoyer))

const envoi = ref(false)
const aEnvoyer = ref<number[]>([])
/* Envoi bloqué : la fenêtre ne propose que l'essai à la scolarité */
function notifier(ids: number[]) {
  aEnvoyer.value = ids
  envoi.value = true
}
function apresEnvoi() {
  selection.value = []
  refresh()
  rafraichirPastille()
}

/* Corriger un PV déjà saisi : la liste n'a que son résumé, il est relu en entier avant d'ouvrir la fenêtre */
const correction = ref(false)
const pvCorrige = ref<ProcesVerbal | null>(null)
const doctorantCorrige = ref<{ id: string, nom_complet: string } | null>(null)
const ouverture = ref<number | null>(null)
async function modifier(e: Evaluation) {
  if (ouverture.value !== null) return
  ouverture.value = e.id
  try {
    const { data: proces } = await api<{ data: ProcesVerbal[] }>(`/api/doctorants/${e.doctorant.id}/proces-verbaux`)
    const pv = proces.find(p => p.id === e.id)
    if (!pv) {
      toast.error('Cette évaluation n\'existe plus : la liste est actualisée.')
      refresh()
      return
    }
    pvCorrige.value = pv
    doctorantCorrige.value = e.doctorant
    correction.value = true
  }
  catch (erreur) {
    toast.error(messageErreur(erreur))
  }
  finally {
    ouverture.value = null
  }
}
/* La fiche du doctorant montre le même PV, et l'inscription créée par « Admis » */
function apresCorrection() {
  clearNuxtData(cle => cle.startsWith('doctorant') || cle.startsWith('proces-verbaux'))
  apresEnvoi()
}

/* Colonnes du tableau quand la carte est assez large (sinon chaque ligne devient une fiche) */
const COLONNES = '@4xl/liste:grid-cols-[auto_minmax(0,1.3fr)_minmax(0,0.9fr)_minmax(0,1.2fr)_minmax(0,1.1fr)_auto]'
/* Bord jaune : résultat modifié depuis l'envoi ; rouge : suite dont le délai est dépassé */
const etatLigne = (e: Evaluation) => e.rappels.some(r => r.en_retard) && filtres.value.onglet === 'suites' ? 'bord-gauche etat-alerte' : e.a_renvoyer ? 'bord-gauche etat-attention' : ''
const VIDES = {
  a_notifier: { icone: MailCheck, titre: 'Tous les résultats ont été envoyés', texte: 'Un PV d\'évaluation enregistré apparaît ici jusqu\'à son envoi.' },
  notifies: { icone: Send, titre: 'Aucun résultat envoyé', texte: undefined },
  suites: { icone: ClipboardList, titre: 'Aucune suite en attente', texte: 'Les suites prévues par les fiches d\'évaluation apparaissent ici.' },
} as const
const vide = computed(() => VIDES[filtres.value.onglet as keyof typeof VIDES] ?? VIDES.a_notifier)

/** Décision du Conseil, en court : le texte libre s'il est saisi */
const admisTexte = (e: Evaluation) => e.decision_texte ?? (e.ajourne ? 'Ajourné(e)' : e.admis === null ? null : e.admis ? 'Admis' : 'Non admis')
const classeDecision = (e: Evaluation) => e.ajourne ? 'bg-orange-50 text-orange-700' : e.admis ? 'bg-brand-50 text-brand-800' : 'bg-gray-100 text-slate-600'
</script>

<template>
  <div>
    <EnTetePage icone="evaluations" titre="Évaluations" description="Résultats des doctorants, décisions sur les candidats et soutenances de thèse.">
      <template v-if="data && !envoiBloque" #actions>
        <Button variant="outline" :disabled="reglageEnvoi" title="Pendant les évaluations : personne ne pourra notifier les résultats" @click="reglerEnvoi(true)">
          <Loader2 v-if="reglageEnvoi" class="animate-spin" /><Lock v-else /> Bloquer l'envoi des résultats
        </Button>
      </template>
    </EnTetePage>

    <!-- Public : doctorants, candidats ou soutenances, avec ce qui reste à traiter -->
    <div class="mb-5 grid grid-cols-3 gap-2 sm:gap-3" role="group" aria-label="Public">
      <button
        v-for="p in PUBLICS"
        :key="p.valeur"
        type="button"
        class="carte-app flex items-center gap-3 px-4 py-3 text-left outline-none transition-colors focus-visible:ring-2 focus-visible:ring-brand-600 max-sm:flex-col max-sm:gap-1 max-sm:px-1.5 max-sm:py-2.5 max-sm:text-center"
        :class="publicActif === p.valeur ? 'border-brand-600 bg-brand-50/40 ring-1 ring-brand-600' : 'hover:border-gray-300 hover:bg-gray-50'"
        :aria-pressed="publicActif === p.valeur"
        @click="choisirPublic(p.valeur)"
      >
        <span class="grid size-10 flex-none place-items-center rounded-lg max-sm:size-8" :class="publicActif === p.valeur ? 'bg-brand-800 text-white' : 'bg-brand-50 text-brand-700'">
          <component :is="p.icone" class="size-5 max-sm:size-[1.1rem]" :stroke-width="1.9" aria-hidden="true" />
        </span>
        <span class="min-w-0 flex-1">
          <span class="block text-sm font-semibold text-slate-800 sm:text-[0.95rem]">{{ p.libelle }}</span>
          <span class="block truncate text-xs text-slate-500 max-sm:hidden">{{ p.court }}</span>
        </span>
        <span v-if="data" class="flex-none text-xs sm:text-right" :title="`${aTraiter[p.valeur] ?? 0} à traiter`">
          <span class="font-semibold tabular-nums sm:block sm:text-xl sm:leading-6" :class="aTraiter[p.valeur] ? 'text-sun-800' : 'text-slate-400'">{{ aTraiter[p.valeur] ?? 0 }}</span>
          <span class="text-slate-500 max-sm:ms-1 sm:block">à traiter</span>
        </span>
        <span v-else class="h-4 w-14 flex-none animate-pulse rounded bg-gray-100" />
      </button>
    </div>

    <CandidaturesEvaluations v-if="pourCandidatures" @change="apresEnvoi" />
    <SoutenancesEvaluations v-else-if="pourSoutenances" @change="apresEnvoi" />

    <template v-else>
      <section class="carte-app @container/liste overflow-hidden">
        <OngletsCompteurs v-model="ongletDoctorants" :options="ONGLETS" :compteurs="data?.compteurs" libelle="Résultats des doctorants" />

        <div v-if="envoiBloque" class="bord-gauche etat-attention flex flex-wrap items-center gap-x-4 gap-y-2 border-b border-gray-200 bg-sun-50 px-4 py-3 sm:px-5" role="status">
          <Lock class="size-5 flex-none text-sun-800" aria-hidden="true" />
          <div class="min-w-0 flex-1 text-sm">
            <p class="font-semibold text-slate-800">Envoi des résultats bloqué : évaluations en cours</p>
            <p class="text-slate-600">
              Personne ne peut notifier ni renvoyer un résultat. Saisie, modification, export des fiches et essai à votre adresse restent possibles.
              <template v-if="data?.envoi?.le"> Bloqué le {{ formaterDate(data.envoi.le) }}<template v-if="data.envoi.par"> par {{ data.envoi.par }}</template>.</template>
            </p>
          </div>
          <Button size="sm" variant="outline" :disabled="reglageEnvoi" @click="confirmationEnvoi = true"><LockOpen /> Autoriser l'envoi</Button>
        </div>

        <!-- Sélection, ou filtres -->
        <div v-if="selection.length" class="flex flex-wrap items-center gap-2 border-b border-gray-200 bg-brand-50/40 px-4 py-3 sm:px-5">
          <span class="me-1 text-sm font-semibold text-slate-700">{{ selection.length }} sélectionné{{ selection.length > 1 ? 's' : '' }}</span>
          <Button size="sm" :disabled="envoiBloque" :title="envoiBloque ? 'Envoi bloqué : évaluations en cours' : undefined" @click="notifier(selection)"><Send /> {{ dejaEnvoyes ? 'Renvoyer' : 'Notifier' }} ({{ selection.length }})</Button>
          <MenuExportFiches public="doctorants" :ids="selection" :nombre="selection.length" liste @liste="listeOuverte = true" />
          <Button size="sm" variant="ghost" class="text-slate-500" @click="selection = []"><X /> Désélectionner</Button>
        </div>
        <div v-else class="flex flex-col gap-2 border-b border-gray-200 px-4 py-3 sm:px-5 xl:flex-row xl:items-center">
          <div class="relative flex-1 xl:max-w-xs">
            <Search class="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" aria-hidden="true" />
            <Input v-model="recherche" type="search" placeholder="Nom ou matricule" class="pl-9" aria-label="Rechercher un doctorant" />
          </div>
          <div class="grid grid-cols-2 gap-2 sm:flex xl:ms-auto">
            <Select :model-value="filtres.equipe" @update:model-value="v => filtrer({ equipe: String(v) })">
              <SelectTrigger class="w-full sm:w-40" aria-label="Équipe d'accueil"><SelectValue /></SelectTrigger>
              <SelectContent>
                <SelectItem value="toutes">Toutes équipes</SelectItem>
                <SelectItem v-for="equipe in equipes" :key="equipe.id" :value="String(equipe.id)">{{ equipe.sigle }}</SelectItem>
              </SelectContent>
            </Select>
            <Select :model-value="filtres.niveau" @update:model-value="v => filtrer({ niveau: String(v) })">
              <SelectTrigger class="w-full sm:w-36" aria-label="Niveau"><SelectValue /></SelectTrigger>
              <SelectContent>
                <SelectItem value="tous">Tous niveaux</SelectItem>
                <SelectItem v-for="n in ['D1', 'D2', 'D3']" :key="n" :value="n">{{ n }}</SelectItem>
              </SelectContent>
            </Select>
            <Select :model-value="filtres.avis" @update:model-value="v => filtrer({ avis: String(v) })">
              <SelectTrigger class="w-full sm:w-44" aria-label="Avis du comité"><SelectValue /></SelectTrigger>
              <SelectContent>
                <SelectItem value="tous">Tous les avis</SelectItem>
                <SelectItem v-for="a in AVIS_EVALUATION" :key="a.valeur" :value="a.valeur">{{ a.libelle }}</SelectItem>
              </SelectContent>
            </Select>
            <Select :model-value="filtres.admis" @update:model-value="v => filtrer({ admis: String(v) })">
              <SelectTrigger class="w-full sm:w-36" aria-label="Admission"><SelectValue /></SelectTrigger>
              <SelectContent>
                <SelectItem value="tous">Toute décision</SelectItem>
                <SelectItem value="oui">Admis</SelectItem>
                <SelectItem value="non">Non admis</SelectItem>
                <SelectItem value="ajourne">Ajourné(e)</SelectItem>
                <SelectItem value="aucun">Non renseigné</SelectItem>
              </SelectContent>
            </Select>
            <Button v-if="filtresActifs" variant="ghost" class="text-slate-500" @click="effacer"><X /> Effacer</Button>
            <MenuExportFiches v-if="data" public="doctorants" :filtres="filtresExport" :nombre="data.meta.total" liste @liste="listeOuverte = true" />
          </div>
        </div>

        <!-- Tableau : une ligne par PV, en fiche quand la place manque -->
        <div :class="status === 'pending' && data ? 'opacity-60' : ''">
          <template v-if="lignes.length">
            <div class="bandeau-app grid grid-cols-[auto_minmax(0,1fr)] items-center gap-x-3 px-4 sm:px-5 @4xl/liste:gap-x-5" :class="COLONNES">
              <Checkbox :model-value="toutCoche" aria-label="Tout sélectionner" @update:model-value="cocherTout" />
              <span>{{ data?.meta.total }} évaluation{{ (data?.meta.total ?? 0) > 1 ? 's' : '' }}</span>
              <span class="hidden @4xl/liste:block">Évaluation</span>
              <span class="hidden @4xl/liste:block">Résultat</span>
              <span class="hidden @4xl/liste:block">Envoi</span>
              <span class="hidden @4xl/liste:block" />
            </div>
            <ul>
              <li
                v-for="e in lignes"
                :key="e.id"
                class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-3 gap-y-1.5 border-gray-200 px-4 py-3.5 not-last:border-b sm:px-5 @4xl/liste:items-center @4xl/liste:gap-x-5"
                :class="[COLONNES, etatLigne(e), selection.includes(e.id) ? 'bg-brand-50/50' : '']"
              >
                <Checkbox class="mt-0.5 @4xl/liste:mt-0" :model-value="selection.includes(e.id)" :aria-label="`Sélectionner ${e.doctorant.nom_complet}`" @update:model-value="v => cocher(e.id, v)" />
                <div class="min-w-0">
                  <NuxtLink :to="`/doctorants/${e.doctorant.id}`" class="font-semibold text-slate-800 hover:text-brand-700 hover:underline">{{ e.doctorant.nom_complet }}</NuxtLink>
                  <p class="text-xs text-slate-500">{{ [e.niveau, e.doctorant.equipe, e.doctorant.matricule].filter(Boolean).join(' · ') }}</p>
                </div>
                <div class="col-start-2 min-w-0 text-sm @4xl/liste:col-start-auto">
                  <p class="text-slate-700">{{ formaterDate(e.evalue_le) }}</p>
                  <p v-if="e.seance" class="truncate text-xs text-slate-500" :title="e.seance">{{ e.seance }}</p>
                </div>
                <div class="col-start-2 min-w-0 @4xl/liste:col-start-auto">
                  <p class="flex flex-wrap items-center gap-1.5 text-xs">
                    <span class="rounded px-2 py-0.5 font-semibold" :class="classeAvis(e.avis_comite)">{{ e.avis_comite_libelle }}</span>
                    <span v-if="admisTexte(e)" class="max-w-full truncate rounded px-2 py-0.5 font-semibold" :class="classeDecision(e)" :title="e.decision_conseil ?? undefined">{{ admisTexte(e) }}</span>
                    <span v-if="e.credits_accordes !== null" class="text-slate-500">{{ e.credits_accordes }} crédits</span>
                  </p>
                  <p v-if="e.inscription_suivante" class="mt-1 text-xs text-slate-600">{{ e.inscription_suivante.niveau }} en {{ e.inscription_suivante.annee }}, {{ e.inscription_suivante.statut_libelle.toLowerCase() }}</p>
                  <p v-else-if="e.admis && !e.est_derogation && (e.niveau === 'D1' || e.niveau === 'D2')" class="mt-1 text-xs font-medium text-sun-700">Pas encore inscrit en {{ e.niveau === 'D1' ? 'D2' : 'D3' }}</p>
                </div>
                <p class="col-start-2 flex items-start gap-1.5 text-xs @4xl/liste:col-start-auto" :class="e.a_renvoyer ? 'font-medium text-sun-800' : e.notifie_le ? 'text-slate-600' : 'text-slate-500'">
                  <component :is="e.a_renvoyer ? TriangleAlert : e.notifie_le ? MailCheck : Clock" class="mt-px size-3.5 flex-none" aria-hidden="true" />
                  <span>
                    <template v-if="e.a_renvoyer">Modifié depuis l'envoi du {{ formaterDate(e.notifie_le) }}<span class="block font-normal text-slate-500">En attente pour le doctorant</span></template>
                    <template v-else-if="e.notifie_le">Notifié le {{ formaterDate(e.notifie_le) }}<span v-if="e.directeur_en_copie" class="block text-slate-500">Directeur en copie</span></template>
                    <template v-else>Pas encore notifié<span class="block">En attente pour le doctorant</span></template>
                  </span>
                </p>
                <div class="col-start-2 flex items-center gap-1 @4xl/liste:col-start-auto @4xl/liste:justify-end">
                  <Button variant="ghost" size="icon-sm" class="text-slate-500" as-child>
                    <a :href="`/telechargements/proces-verbaux/${e.id}.pdf`" target="_blank" rel="noopener" :aria-label="`PV de ${e.doctorant.nom_complet}`" title="Voir le PV"><FileText /></a>
                  </Button>
                  <MenuExportFiches public="doctorants" :ids="[e.id]" :personne="e.doctorant.nom_complet" />
                  <Button variant="ghost" size="icon-sm" class="text-slate-500" as-child>
                    <NuxtLink :to="`/doctorants/${e.doctorant.id}`" :aria-label="`Dossier de ${e.doctorant.nom_complet}`" title="Dossier"><FolderOpen /></NuxtLink>
                  </Button>
                  <Button size="sm" variant="outline" :disabled="ouverture !== null" :aria-label="`Modifier l'évaluation de ${e.doctorant.nom_complet}`" title="Modifier l'évaluation" @click="modifier(e)">
                    <Loader2 v-if="ouverture === e.id" class="animate-spin" /><Pencil v-else /> Modifier
                  </Button>
                  <Button v-if="envoiBloque" size="sm" variant="outline" :aria-label="`M'envoyer un essai du résultat de ${e.doctorant.nom_complet}`" title="Envoi bloqué : essai à votre adresse seulement" @click="notifier([e.id])"><MailCheck /> Essai</Button>
                  <Button v-else size="sm" :variant="e.notifie_le && !e.a_renvoyer ? 'outline' : 'default'" @click="notifier([e.id])">
                    <Send /> {{ e.notifie_le && !e.a_renvoyer ? 'Renvoyer' : 'Notifier' }}
                  </Button>
                </div>
                <ul v-if="e.rappels.length && filtres.onglet === 'suites'" class="grid gap-1 text-xs [grid-column:2/-1]">
                  <li v-for="(r, i) in e.rappels" :key="i" class="flex items-start gap-1.5" :class="r.en_retard ? 'font-medium text-destructive' : 'text-sun-800'">
                    <component :is="r.en_retard ? TriangleAlert : Clock" class="mt-px size-3.5 flex-none" aria-hidden="true" />
                    <span>{{ r.message }}<template v-if="r.en_retard"> Délai dépassé.</template></span>
                  </li>
                </ul>
              </li>
            </ul>
          </template>

          <EtatVide v-else-if="data && filtresActifs" :icone="Search" titre="Aucune évaluation pour ces filtres" class="rounded-none border-none">
            <Button variant="outline" size="sm" class="mt-1" @click="effacer"><X /> Effacer les filtres</Button>
          </EtatVide>
          <EtatVide v-else-if="data" :icone="vide.icone" :titre="vide.titre" :texte="vide.texte" class="rounded-none border-none" />
          <div v-else class="divide-y divide-gray-200" aria-busy="true">
            <div v-for="n in 5" :key="n" class="flex items-center gap-3 px-4 py-4 sm:px-5">
              <div class="size-4 animate-pulse rounded bg-gray-200" />
              <div class="grid flex-1 gap-2">
                <div class="h-4 w-56 max-w-full animate-pulse rounded bg-gray-200" />
                <div class="h-3 w-40 animate-pulse rounded bg-gray-100" />
              </div>
              <div class="hidden h-5 w-24 animate-pulse rounded bg-gray-100 sm:block" />
              <div class="hidden h-8 w-24 animate-pulse rounded bg-gray-100 sm:block" />
            </div>
          </div>
        </div>
      </section>

      <PaginationSimple v-if="data" :meta="data.meta" @page="p => filtrer({ page: p })" />
    </template>

    <DialogueProcesVerbal v-model:open="correction" :doctorant="doctorantCorrige" :proces-verbal="pvCorrige" @enregistre="apresCorrection" />
    <DialogueListe v-model:open="listeOuverte" qui="doctorants" evaluations choix-seul :cochees="cochees" />
    <DialogueNotifierEvaluations v-model:open="envoi" :ids="aEnvoyer" :bloque="envoiBloque" @envoye="apresEnvoi" />

    <AlertDialog v-model:open="confirmationEnvoi">
      <AlertDialogContent>
        <AlertDialogHeader>
          <AlertDialogTitle>Autoriser l'envoi des résultats ?</AlertDialogTitle>
          <AlertDialogDescription>Les évaluations doivent être terminées. Ensuite, « Notifier » enverra à chaque doctorant choisi sa fiche d'évaluation signée, par e-mail et dans la cloche.</AlertDialogDescription>
        </AlertDialogHeader>
        <AlertDialogFooter>
          <AlertDialogCancel>Garder bloqué</AlertDialogCancel>
          <AlertDialogAction @click="reglerEnvoi(false)">Autoriser l'envoi</AlertDialogAction>
        </AlertDialogFooter>
      </AlertDialogContent>
    </AlertDialog>
  </div>
</template>
