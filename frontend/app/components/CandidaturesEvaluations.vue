<script setup lang="ts">
import { ClipboardCheck, Clock, FolderOpen, ListChecks, ListOrdered, Loader2, Mail, MailCheck, Pencil, Plus, Printer, Search, Send, Trash2, UserCheck, X } from '@lucide/vue'
import { useDebounceFn } from '@vueuse/core'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { Input } from '@/components/ui/input'
import { AlertDialog, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from '@/components/ui/alert-dialog'
import type { Candidature, Pagine, PassageADecider } from '~/types'

/**
 * Candidats passés devant le jury d'une présentation de projet, en trois temps :
 * évaluation à saisir, décision à appliquer (admettre, ou informer l'ajourné et le non admis),
 * puis décision envoyée, dont l'e-mail se renvoie à tout moment.
 */
const emit = defineEmits<{ change: [] }>()

const route = useRoute()
const router = useRouter()
const api = useApi()

type Suivi = 'a_evaluer' | 'a_traiter' | 'envoyees'
const suivi = computed<Suivi>(() => ['a_traiter', 'envoyees'].includes(route.query.suivi as string) ? route.query.suivi as Suivi : 'a_evaluer')
const { data, status, refresh } = useDonnees('evaluations-candidatures', () => api<Pagine<Candidature> & { compteurs: Record<Suivi, number> }>('/api/evaluations/candidatures', {
  query: {
    suivi: suivi.value,
    recherche: (route.query.recherche as string) || undefined,
    page: Number(route.query.page) || 1,
  },
}), { watch: [() => route.query] })
const lignes = computed(() => data.value?.data ?? [])

function filtrer(valeurs: Record<string, string | number | undefined>) {
  const fusion: Record<string, unknown> = { ...route.query, page: undefined, ...valeurs }
  router.replace({ query: Object.fromEntries(Object.entries(fusion).filter(([, v]) => v !== undefined && v !== '').map(([k, v]) => [k, String(v)])) })
}
const recherche = ref((route.query.recherche as string) || '')
watch(recherche, useDebounceFn((terme: string) => filtrer({ recherche: terme.trim() || undefined }), 350))

const SUIVIS = [
  { valeur: 'a_evaluer', libelle: 'À évaluer', icone: ClipboardCheck, vide: 'Toutes les présentations passées sont évaluées' },
  { valeur: 'a_traiter', libelle: 'À admettre ou informer', icone: UserCheck, vide: 'Toutes les décisions du jury ont été appliquées' },
  { valeur: 'envoyees', libelle: 'Décision envoyée', icone: MailCheck, vide: 'Aucune décision envoyée pour le moment' },
] as const
function choisirSuivi(valeur: Suivi) {
  recherche.value = ''
  router.replace({ query: { onglet: 'candidatures', ...(valeur === 'a_evaluer' ? {} : { suivi: valeur }) } })
}
const suiviModele = computed({ get: () => suivi.value, set: (v: Suivi) => choisirSuivi(v) })
const videActuel = computed(() => SUIVIS.find(o => o.valeur === suivi.value) ?? SUIVIS[0])
/* Colonnes du tableau quand la carte est assez large (sinon chaque ligne devient une fiche) ; actions à largeur fixe pour que les titres restent au-dessus de leurs colonnes */
const COLONNES = '@4xl/liste:grid-cols-[auto_minmax(0,1.4fr)_minmax(0,1fr)_minmax(0,0.85fr)_minmax(0,0.7fr)_13.5rem] @6xl/liste:grid-cols-[auto_minmax(0,1.4fr)_minmax(0,1fr)_minmax(0,0.85fr)_minmax(0,0.7fr)_20.5rem]'

const enCours = ref<number | null>(null)
const aAdmettre = ref<Candidature | null>(null)
const confirmation = ref(false)
function demanderAdmission(c: Candidature) {
  aAdmettre.value = c
  confirmation.value = true
}

async function agir(c: Candidature, chemin: string) {
  enCours.value = c.id
  try {
    const reponse = await api<{ message: string }>(chemin, { method: 'POST' })
    toast.success(reponse.message)
    confirmation.value = false
    information.value = false
    apresChangement()
  }
  catch (e) {
    toast.error(messageErreur(e))
  }
  finally {
    enCours.value = null
  }
}
const admettre = () => aAdmettre.value && agir(aAdmettre.value, `/api/doctorants/${aAdmettre.value.doctorant.id}/admettre`)

/* Sélection multiple : admettre les admis, informer les ajournés et non admis, imprimer les fiches */
const selection = ref<number[]>([])
watch(() => route.query, () => { selection.value = [] })
const choisies = computed(() => lignes.value.filter(c => selection.value.includes(c.id)))
const etatEntete = computed<boolean | 'indeterminate'>(() => lignes.value.length > 0 && lignes.value.every(c => selection.value.includes(c.id)) ? true : selection.value.length ? 'indeterminate' : false)
const basculerTout = (coche: boolean | 'indeterminate') => { selection.value = coche === true ? lignes.value.map(c => c.id) : [] }
const basculer = (id: number, coche: boolean | 'indeterminate') => { selection.value = coche === true ? [...selection.value, id] : selection.value.filter(s => s !== id) }
/* Toute la page cochée : « Sélectionner les N candidats » prend tout l'onglet (liste et export seulement, comme sur la page Candidats) */
const totalOnglet = computed(() => data.value?.meta.total ?? 0)
const toutesPages = ref(false)
const peutToutPrendre = computed(() => etatEntete.value === true && totalOnglet.value > lignes.value.length)
watch(selection, () => { if (etatEntete.value !== true) toutesPages.value = false })
const lotAdmettre = computed(() => choisies.value.filter(c => c.etat === 'a_admettre'))
const lotInformer = computed(() => choisies.value.filter(c => c.etat === 'a_informer'))
const lotFiches = computed(() => [...new Set(choisies.value.filter(c => c.etat !== 'admis').map(c => c.doctorant.id))])
const lienFiches = computed(() => `/telechargements/fiches-candidature.pdf?${lotFiches.value.map(id => `ids[]=${encodeURIComponent(id)}`).join('&')}`)
/* Liste des candidats en PDF (N°, nom, ordre alphabétique) : la sélection, ou tout l'onglet affiché */
function lienListe(ids?: number[]) {
  const query = new URLSearchParams()
  if (ids) ids.forEach(id => query.append('ids[]', String(id)))
  else {
    query.set('tous', '1')
    query.set('suivi', suivi.value)
    if (route.query.recherche) query.set('recherche', String(route.query.recherche))
  }
  return `/telechargements/evaluations/liste-candidats.pdf?${query}`
}
/* Liste à exporter avec des colonnes à cocher (téléphone, e-mail...) : les candidats cochés */
const listeOuverte = ref(false)
const cochees = computed(() => choisies.value.map(c => ({ id: c.doctorant.id, nom: c.doctorant.nom_complet, admis: c.decision === 'admis' })))
/* Fiche remplie avec la décision : seulement pour une évaluation déjà saisie */
const lotExport = computed(() => choisies.value.filter(c => c.decision).map(c => c.id))
const lotLettres = computed(() => choisies.value.filter(c => c.decision === 'admis').map(c => c.id))
const confirmationLot = ref(false)
/* Annoncer la décision par e-mail : toujours confirmé, un e-mail parti ne se reprend pas */
const aInformer = ref<Candidature[]>([])
const information = ref(false)
/* Une seule ligne : cette présentation ; plusieurs : toutes celles des candidats choisis */
const confirmerInformation = () => aInformer.value.length === 1 ? agir(aInformer.value[0]!, `/api/passages/${aInformer.value[0]!.id}/informer`) : agirLot('informer')
function demanderInformation(cibles: Candidature[]) {
  aInformer.value = cibles
  information.value = true
}
/* Dossiers de candidats jamais admis, supprimables */
const lotSupprimable = computed(() => [...new Map(choisies.value.filter(c => c.etat !== 'admis').map(c => [c.doctorant.id, { id: c.doctorant.id, nom_complet: c.doctorant.nom_complet }])).values()])
const suppression = ref(false)
const envoiLot = ref<'admettre' | 'informer' | 'renvoyer' | null>(null)
async function agirLot(action: 'admettre' | 'informer') {
  envoiLot.value = action
  try {
    const cibles = action === 'admettre' ? lotAdmettre.value : aInformer.value
    const reponse = await api<{ message: string, refus?: { raison: string }[] }>(`/api/candidats/${action}`, { method: 'POST', body: { ids: [...new Set(cibles.map(c => c.doctorant.id))] } })
    toast.success(reponse.message)
    if (reponse.refus?.length) toast.warning(reponse.refus.map(r => r.raison).join(' '))
    confirmationLot.value = false
    information.value = false
    selection.value = []
    apresChangement()
  }
  catch (e) {
    toast.error(messageErreur(e))
  }
  finally {
    envoiLot.value = null
  }
}
/* Renvoi de l'e-mail déjà envoyé : décision (ajourné, non admis) ou admission (avec ses pièces) */
const lotRenvoyer = computed(() => choisies.value.filter(c => c.renvoi !== null))
const aRenvoyer = ref<Candidature[]>([])
const renvoi = ref(false)
function demanderRenvoi(cibles: Candidature[]) {
  aRenvoyer.value = cibles
  renvoi.value = true
}
async function renvoyer() {
  envoiLot.value = 'renvoyer'
  try {
    const reponse = await api<{ message: string, refus: { doctorant: string, raison: string }[] }>('/api/evaluations/candidatures/renvoyer', { method: 'POST', body: { passages: aRenvoyer.value.map(c => c.id) } })
    toast.success(reponse.message)
    if (reponse.refus.length) toast.warning(reponse.refus.map(r => `${r.doctorant} : ${r.raison}`).join(' '))
    renvoi.value = false
    selection.value = []
    apresChangement()
  }
  catch (e) {
    toast.error(messageErreur(e))
  }
  finally {
    envoiLot.value = null
  }
}

function apresChangement() {
  clearNuxtData(cle => cle.startsWith('doctorant') || cle.startsWith('candidats'))
  refresh()
  emit('change')
}

/* Évaluation (projet de thèse et avis du jury) : saisir ou modifier, ou l'effacer (le candidat revient « décision à saisir ») ; plus possible après l'admission */
const evaluation = ref(false)
const aDecider = ref<PassageADecider | null>(null)
function modifier(c: Candidature) {
  aDecider.value = { id: c.id, nom: c.doctorant.nom_complet, date: c.seance.date, decision: c.decision, avis_projet: c.avis_projet, remarques_projet: c.remarques_projet, modalite_audition: c.modalite_audition, observation: c.observation }
  evaluation.value = true
}
const enregistrement = ref(false)
async function effacerDecision() {
  const c = aEffacer.value
  if (!c) return
  enregistrement.value = true
  try {
    await api(`/api/passages/${c.id}/decision`, { method: 'PUT', body: { decision: null, observation: null } })
    toast.success('Évaluation supprimée : à saisir de nouveau.')
    aEffacer.value = null
    apresChangement()
  }
  catch (e) {
    toast.error(messageErreur(e))
  }
  finally {
    enregistrement.value = false
  }
}
const aEffacer = ref<Candidature | null>(null)

const classeDecision = (decision: Candidature['decision']) => ({ admis: 'bg-leaf-50 text-leaf-600', ajourne: 'bg-sun-100 text-sun-700', non_admis: 'bg-red-50 text-destructive' } as Record<string, string>)[decision ?? ''] ?? 'bg-gray-100 text-slate-500'
const libelleAvis = (avis: string) => AVIS_EVALUATION.find(a => a.valeur === avis)?.libelle ?? avis
const classeEtat = (etat: Candidature['etat']) => ['informe', 'admis'].includes(etat) ? 'text-slate-600' : 'font-medium text-sun-800'
const iconeEtat = (etat: Candidature['etat']) => etat === 'admis' ? UserCheck : etat === 'informe' ? MailCheck : Clock
</script>

<template>
  <div>
    <section class="carte-app @container/liste overflow-hidden">
      <OngletsCompteurs v-model="suiviModele" :options="SUIVIS" :compteurs="data?.compteurs" libelle="Décisions des candidats" />

      <!-- Sélection, ou recherche -->
      <div v-if="selection.length" class="flex flex-wrap items-center gap-2 border-b border-gray-200 bg-brand-50/40 px-4 py-3 sm:px-5">
        <span class="me-1 text-sm font-semibold text-slate-700">
          <template v-if="toutesPages">Les {{ totalOnglet }} candidats de l'onglet</template>
          <template v-else>{{ selection.length }} sélectionnée{{ selection.length > 1 ? 's' : '' }}</template>
        </span>
        <Button v-if="peutToutPrendre && !toutesPages" size="sm" variant="link" class="px-0" @click="toutesPages = true">Sélectionner les {{ totalOnglet }} candidats</Button>
        <template v-if="toutesPages">
          <MenuExportFiches v-if="suivi !== 'a_evaluer'" public="candidats" :filtres="{ suivi, recherche: route.query.recherche as string | undefined }" :nombre="totalOnglet" lettres="tous" />
          <Button size="sm" variant="outline" as-child>
            <a :href="lienListe()" target="_blank" rel="noopener" title="N°, nom et prénom(s), par ordre alphabétique"><ListOrdered /> Liste ({{ totalOnglet }}, PDF)</a>
          </Button>
        </template>
        <template v-else>
        <Button v-if="lotFiches.length" size="sm" variant="outline" as-child>
          <a :href="lienFiches" target="_blank" rel="noopener"><Printer /> Fiches d'évaluation</a>
        </Button>
        <MenuExportFiches v-if="lotExport.length" public="candidats" :ids="lotExport" :nombre="lotExport.length" :lettres="lotLettres" />
        <Button size="sm" variant="outline" as-child>
          <a :href="lienListe(selection)" target="_blank" rel="noopener" title="N°, nom et prénom(s), par ordre alphabétique"><ListOrdered /> Liste (PDF)</a>
        </Button>
        <Button size="sm" variant="outline" @click="listeOuverte = true"><ListChecks /> Exporter une liste</Button>
        <Button v-if="lotAdmettre.length" size="sm" @click="confirmationLot = true"><UserCheck /> Admettre ({{ lotAdmettre.length }})</Button>
        <Button v-if="lotInformer.length" size="sm" variant="outline" :disabled="envoiLot !== null" @click="demanderInformation(lotInformer)">
          <Mail /> Informer ({{ lotInformer.length }})
        </Button>
        <Button v-if="lotRenvoyer.length" size="sm" variant="outline" :disabled="envoiLot !== null" @click="demanderRenvoi(lotRenvoyer)"><Send /> Renvoyer l'e-mail ({{ lotRenvoyer.length }})</Button>
        <Button v-if="lotSupprimable.length" size="sm" variant="outline" class="text-destructive hover:text-destructive" @click="suppression = true"><Trash2 /> Supprimer les dossiers ({{ lotSupprimable.length }})</Button>
        </template>
        <Button size="sm" variant="ghost" class="text-slate-500" @click="selection = []"><X /> Désélectionner</Button>
      </div>
      <div v-else class="flex flex-wrap items-center gap-2 border-b border-gray-200 px-4 py-3 sm:px-5">
        <div class="relative min-w-48 flex-1 xl:max-w-xs">
          <Search class="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" aria-hidden="true" />
          <Input v-model="recherche" type="search" placeholder="Nom ou numéro" class="pl-9" aria-label="Rechercher un candidat" />
        </div>
        <MenuExportFiches v-if="suivi !== 'a_evaluer' && lignes.length" public="candidats" :filtres="{ suivi, recherche: route.query.recherche as string | undefined }" :nombre="data?.meta.total" lettres="tous" />
        <Button v-if="lignes.length" variant="outline" as-child>
          <a :href="lienListe()" target="_blank" rel="noopener" title="N°, nom et prénom(s), par ordre alphabétique"><ListOrdered /> Liste des candidats (PDF)</a>
        </Button>
      </div>

      <!-- Tableau : une ligne par présentation, en fiche quand la place manque -->
      <div :class="status === 'pending' && data ? 'opacity-60' : ''">
        <template v-if="lignes.length">
          <div class="bandeau-app grid grid-cols-[auto_minmax(0,1fr)] items-center gap-x-3 px-4 sm:px-5 @4xl/liste:gap-x-5" :class="COLONNES">
            <Checkbox :model-value="etatEntete" aria-label="Tout sélectionner" @update:model-value="basculerTout" />
            <span>{{ data?.meta.total }} candidat{{ (data?.meta.total ?? 0) > 1 ? 's' : '' }}</span>
            <span class="hidden @4xl/liste:block">Présentation</span>
            <span class="hidden @4xl/liste:block">Décision du jury</span>
            <span class="hidden @4xl/liste:block">Suivi</span>
            <span class="hidden @4xl/liste:block" />
          </div>
          <ul>
            <li
              v-for="c in lignes"
              :key="c.id"
              class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-3 gap-y-1.5 border-gray-200 px-4 py-3.5 not-last:border-b sm:px-5 @4xl/liste:items-center @4xl/liste:gap-x-5"
              :class="[COLONNES, selection.includes(c.id) ? 'bg-brand-50/50' : '']"
            >
              <Checkbox class="mt-0.5 @4xl/liste:mt-0" :model-value="selection.includes(c.id)" :aria-label="`Sélectionner ${c.doctorant.nom_complet}`" @update:model-value="coche => basculer(c.id, coche)" />
              <div class="min-w-0">
                <NuxtLink :to="`/candidats/${c.doctorant.id}`" class="font-semibold text-slate-800 hover:text-brand-700 hover:underline">{{ c.doctorant.nom_complet }}</NuxtLink>
                <p class="text-xs text-slate-500">{{ [c.doctorant.equipe, c.doctorant.matricule, c.doctorant.reference_dossier && `dossier ${c.doctorant.reference_dossier}`].filter(Boolean).join(' · ') }}</p>
                <p v-if="c.doctorant.sujet_these" class="mt-0.5 line-clamp-2 text-xs text-slate-600" :title="c.doctorant.sujet_these">{{ c.doctorant.sujet_these }}</p>
              </div>
              <div class="col-start-2 min-w-0 text-sm @4xl/liste:col-start-auto">
                <NuxtLink :to="`/seances/${c.seance.id}`" class="text-slate-700 hover:text-brand-700 hover:underline">{{ formaterDate(c.seance.date) }}</NuxtLink>
                <p class="truncate text-xs text-slate-500" :title="c.seance.titre">{{ c.seance.titre }}</p>
                <p v-if="c.jury.length" class="line-clamp-2 text-xs text-slate-500" :title="c.jury.join(', ')">Jury : {{ c.jury.join(', ') }}</p>
              </div>
              <div class="col-start-2 min-w-0 @4xl/liste:col-start-auto">
                <template v-if="c.decision">
                  <p class="flex flex-wrap items-center gap-1.5 text-xs">
                    <span class="rounded px-2 py-0.5 font-semibold" :class="classeDecision(c.decision)">{{ c.decision_libelle }}</span>
                    <span v-if="c.avis_projet" class="rounded bg-gray-100 px-2 py-0.5 text-slate-600">Projet {{ libelleAvis(c.avis_projet).toLowerCase() }}</span>
                  </p>
                  <p v-if="c.observation" class="mt-1 line-clamp-2 text-xs text-slate-600" :title="c.observation">{{ c.observation }}</p>
                </template>
                <p v-else class="text-xs text-slate-400">Pas encore saisie</p>
              </div>
              <p class="col-start-2 flex items-start gap-1.5 text-xs @4xl/liste:col-start-auto" :class="classeEtat(c.etat)">
                <component :is="iconeEtat(c.etat)" class="mt-px size-3.5 flex-none" aria-hidden="true" />
                <span>
                  <template v-if="c.etat === 'admis' && c.admis_le">Admis le {{ formaterDate(c.admis_le) }}<span v-if="c.renvoi && c.decision_notifiee_le" class="block text-slate-500">E-mail du {{ formaterDate(c.decision_notifiee_le) }}</span></template>
                  <template v-else>{{ c.etat_libelle }}<template v-if="c.etat === 'informe' && c.decision_notifiee_le"> le {{ formaterDate(c.decision_notifiee_le) }}</template></template>
                </span>
              </p>
              <div class="col-start-2 flex flex-wrap items-center gap-1 @4xl/liste:col-start-auto @4xl/liste:justify-end">
                <Button variant="ghost" size="icon-sm" class="text-slate-500" as-child>
                  <NuxtLink :to="`/candidats/${c.doctorant.id}`" :aria-label="`Dossier de ${c.doctorant.nom_complet}`" title="Dossier"><FolderOpen /></NuxtLink>
                </Button>
                <MenuExportFiches v-if="c.decision" public="candidats" :ids="[c.id]" :personne="c.doctorant.nom_complet" :lettres="c.decision === 'admis' ? [c.id] : undefined" />
                <template v-if="c.etat !== 'admis' && c.decision">
                  <Button variant="ghost" size="icon-sm" class="text-slate-500 hover:text-destructive" :aria-label="`Supprimer la décision de ${c.doctorant.nom_complet}`" title="Supprimer l'évaluation" @click="aEffacer = c"><Trash2 /></Button>
                  <Button variant="outline" size="sm" :aria-label="`Modifier l'évaluation de ${c.doctorant.nom_complet}`" title="Modifier l'évaluation" @click="modifier(c)"><Pencil /> Modifier</Button>
                </template>
                <Button v-if="c.etat === 'decision_a_saisir'" size="sm" :aria-label="`Saisir l'évaluation de ${c.doctorant.nom_complet}`" @click="modifier(c)"><Plus /> Saisir l'évaluation</Button>
                <Button v-else-if="c.etat === 'a_admettre'" size="sm" :disabled="enCours !== null" @click="demanderAdmission(c)"><UserCheck /> Admettre</Button>
                <Button v-else-if="c.etat === 'a_informer'" size="sm" :disabled="enCours !== null" @click="demanderInformation([c])"><Mail /> Informer</Button>
                <Button v-else-if="c.renvoi" size="sm" variant="outline" :aria-label="`Renvoyer l'e-mail à ${c.doctorant.nom_complet}`" @click="demanderRenvoi([c])"><Send /> Renvoyer</Button>
              </div>
            </li>
          </ul>
        </template>

        <EtatVide v-else-if="data && route.query.recherche" :icone="Search" titre="Aucune candidature pour cette recherche" texte="Essayez un autre nom ou numéro." class="rounded-none border-none" />
        <EtatVide v-else-if="data" :icone="videActuel.icone" :titre="videActuel.vide" class="rounded-none border-none" />
        <div v-else class="divide-y divide-gray-200" aria-busy="true">
          <div v-for="n in 4" :key="n" class="flex items-center gap-3 px-4 py-4 sm:px-5">
            <div class="size-4 animate-pulse rounded bg-gray-200" />
            <div class="grid flex-1 gap-2">
              <div class="h-4 w-56 max-w-full animate-pulse rounded bg-gray-200" />
              <div class="h-3 w-72 max-w-full animate-pulse rounded bg-gray-100" />
            </div>
            <div class="hidden h-8 w-28 animate-pulse rounded bg-gray-100 sm:block" />
          </div>
        </div>
      </div>
    </section>

    <PaginationSimple v-if="data" :meta="data.meta" @page="p => filtrer({ page: p })" />

    <DialogueDecisionCandidat v-model:open="evaluation" :passage="aDecider" @enregistre="apresChangement" />

    <AlertDialog :open="aEffacer !== null" @update:open="o => { if (!o) aEffacer = null }">
      <AlertDialogContent>
        <AlertDialogHeader>
          <AlertDialogTitle>Supprimer l'évaluation de {{ aEffacer?.doctorant.nom_complet }} ?</AlertDialogTitle>
          <AlertDialogDescription>L'évaluation du projet, la décision « {{ aEffacer?.decision_libelle }} » et les remarques sont effacées ; le candidat revient « décision à saisir ». Le dossier et la présentation sont gardés.</AlertDialogDescription>
        </AlertDialogHeader>
        <AlertDialogFooter>
          <AlertDialogCancel :disabled="enregistrement">Annuler</AlertDialogCancel>
          <Button variant="destructive" :disabled="enregistrement" @click="effacerDecision"><Loader2 v-if="enregistrement" class="animate-spin" /><Trash2 v-else /> Supprimer</Button>
        </AlertDialogFooter>
      </AlertDialogContent>
    </AlertDialog>

    <DialogueSuppressionCandidats v-model:open="suppression" :candidats="lotSupprimable" @supprime="selection = []; apresChangement()" />

    <AlertDialog v-model:open="information">
      <AlertDialogContent>
        <AlertDialogHeader>
          <AlertDialogTitle>Informer {{ aInformer.length > 1 ? `${aInformer.length} candidats` : aInformer[0]?.doctorant.nom_complet }} ?</AlertDialogTitle>
          <AlertDialogDescription>Un e-mail part aussitôt avec la décision du jury, l'évaluation du projet et les remarques.</AlertDialogDescription>
        </AlertDialogHeader>
        <ul class="max-h-48 overflow-y-auto text-sm text-slate-600">
          <li v-for="c in aInformer" :key="c.id">{{ c.doctorant.nom_complet }} : <span class="font-medium">{{ c.decision_libelle?.toLowerCase() }}</span></li>
        </ul>
        <AlertDialogFooter>
          <AlertDialogCancel :disabled="envoiLot !== null || enCours !== null">Annuler</AlertDialogCancel>
          <Button :disabled="envoiLot !== null || enCours !== null" @click="confirmerInformation"><Loader2 v-if="envoiLot === 'informer' || enCours !== null" class="animate-spin" /><Mail v-else /> Informer</Button>
        </AlertDialogFooter>
      </AlertDialogContent>
    </AlertDialog>

    <DialogueListe v-model:open="listeOuverte" qui="candidats" choix-seul :cochees="cochees" />

    <AlertDialog v-model:open="renvoi">
      <AlertDialogContent>
        <AlertDialogHeader>
          <AlertDialogTitle>Renvoyer l'e-mail {{ aRenvoyer.length > 1 ? `à ${aRenvoyer.length} candidats` : `à ${aRenvoyer[0]?.doctorant.nom_complet}` }} ?</AlertDialogTitle>
          <AlertDialogDescription>Le même e-mail repart, à jour :</AlertDialogDescription>
        </AlertDialogHeader>
        <ul class="grid list-disc gap-1 ps-5 text-sm text-slate-600">
          <li v-if="aRenvoyer.some(c => c.renvoi === 'decision')">ajourné ou non admis : la décision du jury, l'évaluation du projet et les remarques ;</li>
          <li v-if="aRenvoyer.some(c => c.renvoi === 'admission')">admis : la lettre d'admission et la liste signée des candidats admis, avec un nouveau lien d'accès s'il ne s'est jamais connecté.</li>
        </ul>
        <ul v-if="aRenvoyer.length > 1" class="max-h-40 overflow-y-auto text-sm text-slate-600">
          <li v-for="c in aRenvoyer" :key="c.id">{{ c.doctorant.nom_complet }} <span class="text-xs text-slate-400">({{ c.renvoi === 'admission' ? 'admission' : c.decision_libelle?.toLowerCase() }})</span></li>
        </ul>
        <AlertDialogFooter>
          <AlertDialogCancel :disabled="envoiLot !== null">Annuler</AlertDialogCancel>
          <Button :disabled="envoiLot !== null" @click="renvoyer"><Loader2 v-if="envoiLot === 'renvoyer'" class="animate-spin" /><Send v-else /> Renvoyer</Button>
        </AlertDialogFooter>
      </AlertDialogContent>
    </AlertDialog>

    <AlertDialog v-model:open="confirmationLot">
      <AlertDialogContent>
        <AlertDialogHeader>
          <AlertDialogTitle>Admettre {{ lotAdmettre.length }} candidat{{ lotAdmettre.length > 1 ? 's' : '' }} ?</AlertDialogTitle>
          <AlertDialogDescription>Chacun reçoit son matricule, est inscrit en D1 avec ses droits, et reçoit par e-mail sa lettre d'admission, la liste signée des candidats admis et son accès à la plateforme.</AlertDialogDescription>
        </AlertDialogHeader>
        <ul class="max-h-48 overflow-y-auto text-sm text-slate-600">
          <li v-for="c in lotAdmettre" :key="c.id">{{ c.doctorant.nom_complet }}</li>
        </ul>
        <AvertissementDirecteurs v-if="confirmationLot" :candidats="lotAdmettre.map(c => c.doctorant.id)" />
        <EssaiAdmission v-if="confirmationLot && lotAdmettre[0]" :doctorant="lotAdmettre[0].doctorant.id" :nom="lotAdmettre[0].doctorant.nom_complet" :plusieurs="lotAdmettre.length > 1" :occupe="envoiLot !== null" />
        <AlertDialogFooter>
          <AlertDialogCancel :disabled="envoiLot !== null">Annuler</AlertDialogCancel>
          <Button :disabled="envoiLot !== null" @click="agirLot('admettre')"><Loader2 v-if="envoiLot === 'admettre'" class="animate-spin" /><UserCheck v-else /> Admettre</Button>
        </AlertDialogFooter>
      </AlertDialogContent>
    </AlertDialog>

    <AlertDialog v-model:open="confirmation">
      <AlertDialogContent>
        <AlertDialogHeader>
          <AlertDialogTitle>Admettre {{ aAdmettre?.doctorant.nom_complet }} ?</AlertDialogTitle>
          <AlertDialogDescription>En une seule fois :</AlertDialogDescription>
        </AlertDialogHeader>
        <ul class="grid list-disc gap-1 ps-5 text-sm text-slate-600">
          <li>il devient doctorant et reçoit son matricule ;</li>
          <li>il est inscrit en D1 pour l'année en cours, avec ses droits d'inscription ;</li>
          <li>la lettre d'admission et la fiche d'évaluation sont délivrées ;</li>
          <li>il reçoit un e-mail avec la lettre, la liste signée des candidats admis et son lien d'accès à la plateforme.</li>
        </ul>
        <AvertissementDirecteurs v-if="confirmation && aAdmettre" :candidats="[aAdmettre.doctorant.id]" />
        <EssaiAdmission v-if="confirmation && aAdmettre" :doctorant="aAdmettre.doctorant.id" :nom="aAdmettre.doctorant.nom_complet" :occupe="enCours !== null" />
        <AlertDialogFooter>
          <AlertDialogCancel :disabled="enCours !== null">Annuler</AlertDialogCancel>
          <Button :disabled="enCours !== null" @click="admettre"><Loader2 v-if="enCours !== null" class="animate-spin" /><UserCheck v-else /> Admettre</Button>
        </AlertDialogFooter>
      </AlertDialogContent>
    </AlertDialog>
  </div>
</template>
