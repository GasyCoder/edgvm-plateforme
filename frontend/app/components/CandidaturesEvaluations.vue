<script setup lang="ts">
import { FolderOpen, Gavel, Loader2, Mail, Pencil, Printer, Search, Trash2, UserCheck, X } from '@lucide/vue'
import { useDebounceFn } from '@vueuse/core'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Textarea } from '@/components/ui/textarea'
import { AlertDialog, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from '@/components/ui/alert-dialog'
import type { Candidature, Pagine } from '~/types'

/**
 * Candidats passés devant le jury d'une présentation de projet : décision à saisir (sur la séance),
 * à appliquer (admission) ou à annoncer (ajourné, non admis), puis candidatures suivies.
 */
const emit = defineEmits<{ change: [] }>()

const route = useRoute()
const router = useRouter()
const api = useApi()

const suivi = computed(() => route.query.suivi === 'suivies' ? 'suivies' : 'a_suivre')
const { data, status, refresh } = useAsyncData('evaluations-candidatures', () => api<Pagine<Candidature> & { compteurs: { a_suivre: number, suivies: number } }>('/api/evaluations/candidatures', {
  query: {
    suivi: suivi.value,
    recherche: (route.query.recherche as string) || undefined,
    page: Number(route.query.page) || 1,
  },
}), { lazy: true, watch: [() => route.query] })
const lignes = computed(() => data.value?.data ?? [])

function filtrer(valeurs: Record<string, string | number | undefined>) {
  const fusion: Record<string, unknown> = { ...route.query, page: undefined, ...valeurs }
  router.replace({ query: Object.fromEntries(Object.entries(fusion).filter(([, v]) => v !== undefined && v !== '').map(([k, v]) => [k, String(v)])) })
}
const recherche = ref((route.query.recherche as string) || '')
watch(recherche, useDebounceFn((terme: string) => filtrer({ recherche: terme.trim() || undefined }), 350))

const SUIVIS = [
  { valeur: 'a_suivre', libelle: 'À suivre' },
  { valeur: 'suivies', libelle: 'Suivies' },
] as const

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
const informer = (c: Candidature) => agir(c, `/api/passages/${c.id}/informer`)

/* Sélection multiple : admettre les admis, informer les ajournés et non admis, imprimer les fiches */
const selection = ref<number[]>([])
watch(() => route.query, () => { selection.value = [] })
const choisies = computed(() => lignes.value.filter(c => selection.value.includes(c.id)))
const etatEntete = computed<boolean | 'indeterminate'>(() => lignes.value.length > 0 && lignes.value.every(c => selection.value.includes(c.id)) ? true : selection.value.length ? 'indeterminate' : false)
const basculerTout = (coche: boolean | 'indeterminate') => { selection.value = coche === true ? lignes.value.map(c => c.id) : [] }
const basculer = (id: number, coche: boolean | 'indeterminate') => { selection.value = coche === true ? [...selection.value, id] : selection.value.filter(s => s !== id) }
const lotAdmettre = computed(() => choisies.value.filter(c => c.etat === 'a_admettre'))
const lotInformer = computed(() => choisies.value.filter(c => c.etat === 'a_informer'))
const lotFiches = computed(() => [...new Set(choisies.value.filter(c => c.etat !== 'admis').map(c => c.doctorant.id))])
const lienFiches = computed(() => `/telechargements/fiches-candidature.pdf?${lotFiches.value.map(id => `ids[]=${encodeURIComponent(id)}`).join('&')}`)
const confirmationLot = ref(false)
/* Dossiers de candidats jamais admis, supprimables */
const lotSupprimable = computed(() => [...new Map(choisies.value.filter(c => c.etat !== 'admis').map(c => [c.doctorant.id, { id: c.doctorant.id, nom_complet: c.doctorant.nom_complet }])).values()])
const suppression = ref(false)
const envoiLot = ref<'admettre' | 'informer' | null>(null)
async function agirLot(action: 'admettre' | 'informer') {
  envoiLot.value = action
  try {
    const cibles = action === 'admettre' ? lotAdmettre.value : lotInformer.value
    const reponse = await api<{ message: string, refus?: { raison: string }[] }>(`/api/candidats/${action}`, { method: 'POST', body: { ids: [...new Set(cibles.map(c => c.doctorant.id))] } })
    toast.success(reponse.message)
    if (reponse.refus?.length) toast.warning(reponse.refus.map(r => r.raison).join(' '))
    confirmationLot.value = false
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

/* Décision du jury : saisir ou modifier, ou l'effacer (le candidat revient « décision à saisir ») ; plus possible après l'admission */
const DECISIONS = [
  { valeur: 'admis', libelle: 'Admis' },
  { valeur: 'ajourne', libelle: 'Ajourné' },
  { valeur: 'non_admis', libelle: 'Non admis' },
] as const
const edition = ref<Candidature | null>(null)
const formulaire = reactive({ decision: '' as string, observation: '' })
const enregistrement = ref(false)
function modifier(c: Candidature) {
  edition.value = c
  Object.assign(formulaire, { decision: c.decision ?? '', observation: c.observation ?? '' })
}
async function enregistrerDecision(decision: string | null, observation: string | null) {
  const c = edition.value ?? aEffacer.value
  if (!c) return
  enregistrement.value = true
  try {
    await api(`/api/passages/${c.id}/decision`, { method: 'PUT', body: { decision, observation } })
    toast.success(decision ? 'Décision enregistrée.' : 'Décision supprimée : à saisir de nouveau.')
    edition.value = null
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
const classeEtat = (etat: Candidature['etat']) => ['informe', 'admis'].includes(etat) ? 'text-slate-500' : 'font-medium text-sun-800'
</script>

<template>
  <div>
    <div class="-mx-3 border-y border-gray-300 bg-white sm:mx-0 sm:rounded-md sm:border-x">
      <div v-if="selection.length" class="flex flex-wrap items-center gap-3 border-b p-4 sm:p-5">
        <span class="text-sm font-semibold text-slate-700">{{ selection.length }} sélectionnée{{ selection.length > 1 ? 's' : '' }}</span>
        <Button v-if="lotFiches.length" size="sm" variant="outline" as-child>
          <a :href="lienFiches" target="_blank" rel="noopener"><Printer /> Fiches d'évaluation</a>
        </Button>
        <Button v-if="lotAdmettre.length" size="sm" @click="confirmationLot = true"><UserCheck /> Admettre ({{ lotAdmettre.length }})</Button>
        <Button v-if="lotInformer.length" size="sm" variant="outline" :disabled="envoiLot !== null" @click="agirLot('informer')">
          <Loader2 v-if="envoiLot === 'informer'" class="animate-spin" /><Mail v-else /> Informer ({{ lotInformer.length }})
        </Button>
        <Button v-if="lotSupprimable.length" size="sm" variant="outline" class="text-destructive hover:text-destructive" @click="suppression = true"><Trash2 /> Supprimer les dossiers ({{ lotSupprimable.length }})</Button>
        <Button size="sm" variant="ghost" @click="selection = []"><X /> Désélectionner</Button>
      </div>
      <div v-else class="flex flex-col gap-3 border-b p-4 sm:flex-row sm:items-center sm:p-5">
        <div class="flex gap-1 rounded-md bg-gray-100 p-1" role="group" aria-label="Suivi des candidatures">
          <button
            v-for="s in SUIVIS"
            :key="s.valeur"
            type="button"
            class="flex items-center gap-2 rounded px-3 py-1.5 text-sm font-medium"
            :class="suivi === s.valeur ? 'bg-white text-brand-800 shadow-sm' : 'text-slate-500 hover:text-slate-800'"
            :aria-pressed="suivi === s.valeur"
            @click="filtrer({ suivi: s.valeur === 'a_suivre' ? undefined : s.valeur })"
          >
            {{ s.libelle }}
            <span v-if="data" class="text-xs tabular-nums text-slate-400">{{ data.compteurs[s.valeur] }}</span>
          </button>
        </div>
        <div class="relative flex-1 sm:ms-auto sm:max-w-xs">
          <Search class="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" />
          <Input v-model="recherche" type="search" placeholder="Nom ou numéro" class="pl-9" aria-label="Rechercher un candidat" />
        </div>
      </div>

      <div :class="status === 'pending' && data ? 'opacity-60' : ''">
        <label v-if="lignes.length" class="flex items-center gap-3 border-b bg-gray-50/60 px-4 py-2 text-xs text-slate-500 sm:px-6">
          <Checkbox :model-value="etatEntete" aria-label="Tout sélectionner" @update:model-value="basculerTout" /> Tout sélectionner
        </label>
        <ul v-if="lignes.length" class="divide-y">
          <li v-for="c in lignes" :key="c.id" class="grid grid-cols-[auto_1fr] gap-x-3 gap-y-2 px-4 py-4 sm:px-6 lg:grid-cols-[auto_1fr_auto] lg:gap-x-6" :class="selection.includes(c.id) ? 'bg-brand-50/50' : ''">
            <Checkbox class="mt-1" :model-value="selection.includes(c.id)" :aria-label="`Sélectionner ${c.doctorant.nom_complet}`" @update:model-value="coche => basculer(c.id, coche)" />
            <div class="min-w-0">
              <p class="flex flex-wrap items-baseline gap-x-2">
                <NuxtLink :to="`/doctorants/${c.doctorant.id}`" class="font-semibold text-slate-800 hover:text-brand-700 hover:underline">{{ c.doctorant.nom_complet }}</NuxtLink>
                <span class="text-xs text-slate-500">{{ [c.doctorant.equipe, c.doctorant.matricule].filter(Boolean).join(' · ') }}</span>
              </p>
              <p v-if="c.doctorant.sujet_these" class="mt-0.5 line-clamp-2 text-sm text-slate-600">{{ c.doctorant.sujet_these }}</p>
              <p class="mt-1 text-sm text-slate-500">
                <NuxtLink :to="`/seances/${c.seance.id}`" class="hover:text-brand-700 hover:underline">{{ formaterDate(c.seance.date) }}, {{ c.seance.titre }}</NuxtLink>
                <template v-if="c.jury.length"> · Jury : {{ c.jury.join(', ') }}</template>
              </p>
              <div v-if="c.decision" class="mt-2 flex flex-wrap items-baseline gap-2 text-xs">
                <span class="rounded px-2 py-0.5 font-semibold" :class="classeDecision(c.decision)">{{ c.decision_libelle }}</span>
                <span v-if="c.observation" class="text-slate-600">{{ c.observation }}</span>
              </div>
            </div>

            <div class="col-start-2 flex flex-wrap items-center gap-x-4 gap-y-2 lg:col-start-3 lg:flex-col lg:items-end lg:justify-between">
              <p class="text-xs" :class="classeEtat(c.etat)">
                {{ c.etat_libelle }}<template v-if="c.etat === 'informe' && c.decision_notifiee_le"> le {{ formaterDate(c.decision_notifiee_le) }}</template>
              </p>
              <div class="flex items-center gap-1">
                <Button variant="ghost" size="icon-sm" class="text-slate-500" as-child>
                  <NuxtLink :to="`/doctorants/${c.doctorant.id}`" :aria-label="`Dossier de ${c.doctorant.nom_complet}`" title="Dossier"><FolderOpen /></NuxtLink>
                </Button>
                <template v-if="c.etat !== 'admis' && c.decision">
                  <Button variant="ghost" size="icon-sm" class="text-slate-500" :aria-label="`Modifier la décision de ${c.doctorant.nom_complet}`" title="Modifier la décision" @click="modifier(c)"><Pencil /></Button>
                  <Button variant="ghost" size="icon-sm" class="text-slate-500 hover:text-destructive" :aria-label="`Supprimer la décision de ${c.doctorant.nom_complet}`" title="Supprimer la décision" @click="aEffacer = c"><Trash2 /></Button>
                </template>
                <Button v-if="c.etat === 'decision_a_saisir'" size="sm" variant="outline" @click="modifier(c)"><Gavel /> Saisir la décision</Button>
                <Button v-else-if="c.etat === 'a_admettre'" size="sm" :disabled="enCours !== null" @click="demanderAdmission(c)"><UserCheck /> Admettre</Button>
                <Button v-else-if="c.etat === 'a_informer'" size="sm" :disabled="enCours !== null" @click="informer(c)">
                  <Loader2 v-if="enCours === c.id" class="animate-spin" /><Mail v-else /> Informer
                </Button>
              </div>
            </div>
          </li>
        </ul>

        <p v-else-if="data" class="px-4 py-12 text-center text-sm text-slate-400">
          {{ route.query.recherche ? 'Aucune candidature pour cette recherche.' : suivi === 'a_suivre' ? 'Toutes les décisions du jury ont été suivies.' : 'Aucune candidature suivie pour le moment.' }}
        </p>
        <div v-else class="divide-y">
          <div v-for="n in 4" :key="n" class="grid gap-2 px-4 py-4 sm:px-6">
            <div class="h-4 w-56 animate-pulse rounded bg-gray-200" />
            <div class="h-3 w-72 animate-pulse rounded bg-gray-100" />
            <div class="h-3 w-40 animate-pulse rounded bg-gray-100" />
          </div>
        </div>
      </div>
    </div>

    <PaginationSimple v-if="data" :meta="data.meta" @page="p => filtrer({ page: p })" />

    <Dialog :open="edition !== null" @update:open="o => { if (!o) edition = null }">
      <DialogContent class="sm:max-w-lg">
        <DialogHeader>
          <DialogTitle>Décision du jury</DialogTitle>
          <DialogDescription>{{ edition?.doctorant.nom_complet }}, {{ edition ? formaterDate(edition.seance.date) : '' }}. Une décision modifiée est à annoncer de nouveau.</DialogDescription>
        </DialogHeader>
        <form id="form-decision" class="grid gap-4" @submit.prevent="enregistrerDecision(formulaire.decision || null, formulaire.observation.trim() || null)">
          <div class="grid gap-2">
            <Label>Décision</Label>
            <div class="flex flex-wrap gap-2" role="radiogroup" aria-label="Décision">
              <Button v-for="d in DECISIONS" :key="d.valeur" type="button" size="sm" :variant="formulaire.decision === d.valeur ? 'default' : 'outline'" role="radio" :aria-checked="formulaire.decision === d.valeur" @click="formulaire.decision = d.valeur">{{ d.libelle }}</Button>
            </div>
          </div>
          <div class="grid gap-2">
            <Label for="decision-observation">Observation du jury</Label>
            <Textarea id="decision-observation" v-model="formulaire.observation" rows="3" maxlength="2000" placeholder="Facultatif" />
          </div>
        </form>
        <DialogFooter>
          <Button variant="outline" :disabled="enregistrement" @click="edition = null">Annuler</Button>
          <Button type="submit" form="form-decision" :disabled="enregistrement || !formulaire.decision"><Loader2 v-if="enregistrement" class="animate-spin" /> Enregistrer</Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>

    <AlertDialog :open="aEffacer !== null" @update:open="o => { if (!o) aEffacer = null }">
      <AlertDialogContent>
        <AlertDialogHeader>
          <AlertDialogTitle>Supprimer la décision de {{ aEffacer?.doctorant.nom_complet }} ?</AlertDialogTitle>
          <AlertDialogDescription>La décision « {{ aEffacer?.decision_libelle }} » et l'observation sont effacées ; le candidat revient « décision à saisir ». Le dossier et la présentation sont gardés.</AlertDialogDescription>
        </AlertDialogHeader>
        <AlertDialogFooter>
          <AlertDialogCancel :disabled="enregistrement">Annuler</AlertDialogCancel>
          <Button variant="destructive" :disabled="enregistrement" @click="enregistrerDecision(null, null)"><Loader2 v-if="enregistrement" class="animate-spin" /><Trash2 v-else /> Supprimer</Button>
        </AlertDialogFooter>
      </AlertDialogContent>
    </AlertDialog>

    <DialogueSuppressionCandidats v-model:open="suppression" :candidats="lotSupprimable" @supprime="selection = []; apresChangement()" />

    <AlertDialog v-model:open="confirmationLot">
      <AlertDialogContent>
        <AlertDialogHeader>
          <AlertDialogTitle>Admettre {{ lotAdmettre.length }} candidat{{ lotAdmettre.length > 1 ? 's' : '' }} ?</AlertDialogTitle>
          <AlertDialogDescription>Chacun reçoit son matricule, est inscrit en D1 avec ses droits, reçoit son attestation d'admission, sa fiche d'évaluation et son accès à la plateforme.</AlertDialogDescription>
        </AlertDialogHeader>
        <ul class="max-h-48 overflow-y-auto text-sm text-slate-600">
          <li v-for="c in lotAdmettre" :key="c.id">{{ c.doctorant.nom_complet }}</li>
        </ul>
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
          <li>l'attestation d'admission et la fiche d'évaluation sont délivrées ;</li>
          <li>il reçoit un e-mail avec ces documents et son lien d'accès à la plateforme.</li>
        </ul>
        <AlertDialogFooter>
          <AlertDialogCancel :disabled="enCours !== null">Annuler</AlertDialogCancel>
          <Button :disabled="enCours !== null" @click="admettre"><Loader2 v-if="enCours !== null" class="animate-spin" /><UserCheck v-else /> Admettre</Button>
        </AlertDialogFooter>
      </AlertDialogContent>
    </AlertDialog>
  </div>
</template>
