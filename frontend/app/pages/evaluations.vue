<script setup lang="ts">
import { Award, BellRing, ClipboardList, FileText, FolderOpen, GraduationCap, MailCheck, Search, Send, UserRound, X } from '@lucide/vue'
import { useDebounceFn } from '@vueuse/core'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { Input } from '@/components/ui/input'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import type { Evaluation, Pagine } from '~/types'

/*
 * Trois publics bien séparés :
 * - Doctorants : résultats des PV d'évaluation (cloche et e-mail, fiche d'évaluation et lettre d'admission signées, directeur en copie), suites prévues par la fiche ;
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
const { data, status, refresh } = useDonnees('evaluations', () => api<Pagine<Evaluation> & { compteurs: Record<string, number> }>('/api/evaluations', {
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

/* Sur mobile, l'onglet actif reste visible dans la barre qui défile */
const barreOnglets = ref<HTMLElement | null>(null)
function montrerOngletActif() {
  barreOnglets.value?.querySelector<HTMLElement>('[aria-selected="true"]')?.scrollIntoView({ block: 'nearest', inline: 'nearest' })
}
onMounted(montrerOngletActif)
watch([() => filtres.value.onglet, () => data.value?.compteurs], () => nextTick(montrerOngletActif))

/* Changer d'onglet repart d'une liste sans filtre (les candidatures ont les leurs) */
function choisirOnglet(onglet: string) {
  recherche.value = ''
  router.replace({ query: onglet === 'a_notifier' ? {} : { onglet } })
}

/* Public affiché : doctorants (PV) ou candidats (décisions du jury), chacun avec ses onglets */
const PUBLICS = [
  { valeur: 'doctorants', libelle: 'Doctorants', icone: GraduationCap, aide: 'Résultats des PV d\'évaluation à envoyer, suites prévues par les fiches.' },
  { valeur: 'candidats', libelle: 'Candidats', icone: UserRound, aide: 'Décisions du jury sur les projets de thèse : évaluer, admettre ou informer.' },
  { valeur: 'soutenances', libelle: 'Soutenances', icone: Award, aide: 'Thèses soutenues : mention, remarques et PV signé du jury.' },
] as const
const publicActif = computed(() => pourCandidatures.value ? 'candidats' : pourSoutenances.value ? 'soutenances' : 'doctorants')
const aTraiter = computed(() => ({ doctorants: data.value?.compteurs.a_notifier, candidats: data.value?.compteurs.candidatures, soutenances: data.value?.compteurs.soutenances }))
function choisirPublic(valeur: 'doctorants' | 'candidats' | 'soutenances') {
  if (valeur === publicActif.value) return
  choisirOnglet(valeur === 'candidats' ? 'candidatures' : valeur === 'soutenances' ? 'soutenances' : 'a_notifier')
}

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

/* Sélection déjà envoyée (et pas modifiée depuis) : le bouton dit « Renvoyer » */
const dejaEnvoyes = computed(() => lignes.value.filter(e => selection.value.includes(e.id)).every(e => e.notifie_le && !e.a_renvoyer))

const envoi = ref(false)
const aEnvoyer = ref<number[]>([])
function notifier(ids: number[]) {
  aEnvoyer.value = ids
  envoi.value = true
}
function apresEnvoi() {
  selection.value = []
  refresh()
  rafraichirPastille()
}

const admisTexte = (e: Evaluation) => e.admis === null ? null : e.admis ? 'Admis' : 'Non admis'
</script>

<template>
  <div>
    <EnTetePage icone="evaluations" titre="Évaluations" description="Résultats des doctorants, décisions sur les candidats et soutenances de thèse.">
      <template #actions>
        <Button v-if="selection.length && !horsPv" @click="notifier(selection)"><Send /> {{ dejaEnvoyes ? 'Renvoyer' : 'Notifier' }} la sélection ({{ selection.length }})</Button>
      </template>
    </EnTetePage>

    <!-- Public : doctorants, candidats ou soutenances -->
    <div class="mb-4">
      <div class="grid grid-cols-3 gap-1 rounded-lg border border-gray-300 bg-white p-1 sm:inline-grid sm:min-w-[32rem]" role="group" aria-label="Public">
        <button
          v-for="p in PUBLICS"
          :key="p.valeur"
          type="button"
          class="flex items-center justify-center gap-2 rounded-md px-1.5 py-2 text-[0.8rem] font-semibold transition-colors max-sm:flex-col max-sm:gap-1 sm:px-4 sm:text-sm"
          :class="publicActif === p.valeur ? 'bg-brand-800 text-white' : 'text-slate-600 hover:bg-gray-100 hover:text-slate-900'"
          :aria-pressed="publicActif === p.valeur"
          @click="choisirPublic(p.valeur)"
        >
          <component :is="p.icone" class="size-4" />
          {{ p.libelle }}
          <span v-if="aTraiter[p.valeur]" class="rounded-full px-1.5 text-xs tabular-nums" :class="publicActif === p.valeur ? 'bg-white/20 text-white' : 'bg-sun-100 text-sun-800'" :title="`${aTraiter[p.valeur]} à traiter`">{{ aTraiter[p.valeur] }}</span>
        </button>
      </div>
      <p class="mt-2 text-sm text-slate-500">{{ PUBLICS.find(p => p.valeur === publicActif)?.aide }}</p>
    </div>

    <CandidaturesEvaluations v-if="pourCandidatures" @change="apresEnvoi" />
    <SoutenancesEvaluations v-else-if="pourSoutenances" @change="apresEnvoi" />

    <template v-else>
    <!-- Onglets des doctorants -->
    <div ref="barreOnglets" class="mb-4 flex gap-1 overflow-x-auto overflow-y-hidden border-b border-gray-300 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden" role="tablist" aria-label="Résultats des doctorants">
      <button
        v-for="o in ONGLETS"
        :key="o.valeur"
        type="button"
        role="tab"
        class="flex flex-none items-center gap-2 border-b-2 px-3 py-2.5 text-sm font-medium transition-colors"
        :class="filtres.onglet === o.valeur ? 'border-brand-700 text-brand-800' : 'border-transparent text-slate-500 hover:text-slate-800'"
        :aria-selected="filtres.onglet === o.valeur"
        @click="choisirOnglet(o.valeur)"
      >
        <component :is="o.icone" class="size-[1.15rem] flex-none" :stroke-width="1.9" aria-hidden="true" />
        {{ o.libelle }}
        <span v-if="data?.compteurs" class="rounded-full px-1.5 text-xs tabular-nums" :class="filtres.onglet === o.valeur ? 'bg-brand-100 text-brand-800' : 'bg-gray-100 text-slate-500'">{{ data.compteurs[o.valeur] }}</span>
      </button>
    </div>

    <div class="-mx-3 border-y border-gray-300 bg-white sm:mx-0 sm:rounded-md sm:border-x">
      <!-- Filtres -->
      <div class="flex flex-col gap-3 border-b p-4 sm:p-5 xl:flex-row xl:items-center">
        <div class="relative flex-1 xl:max-w-xs">
          <Search class="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" />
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
              <SelectItem value="tous">Admis ou non</SelectItem>
              <SelectItem value="oui">Admis</SelectItem>
              <SelectItem value="non">Non admis</SelectItem>
              <SelectItem value="aucun">Non renseigné</SelectItem>
            </SelectContent>
          </Select>
          <Button v-if="filtresActifs" variant="ghost" class="text-slate-500" @click="effacer"><X /> Effacer</Button>
        </div>
      </div>

      <!-- Liste -->
      <div :class="status === 'pending' && data ? 'opacity-60' : ''">
        <div v-if="lignes.length" class="flex items-center gap-3 border-b bg-gray-50 px-4 py-2 text-xs text-slate-500 sm:px-6">
          <Checkbox :model-value="toutCoche" aria-label="Tout sélectionner" @update:model-value="cocherTout" />
          <span>{{ data?.meta.total }} évaluation{{ (data?.meta.total ?? 0) > 1 ? 's' : '' }}</span>
        </div>

        <ul v-if="lignes.length" class="divide-y">
          <li v-for="e in lignes" :key="e.id" class="flex gap-3 px-4 py-4 sm:px-6" :class="selection.includes(e.id) ? 'bg-brand-50/50' : ''">
            <Checkbox class="mt-1" :model-value="selection.includes(e.id)" :aria-label="`Sélectionner ${e.doctorant.nom_complet}`" @update:model-value="v => cocher(e.id, v)" />
            <div class="grid min-w-0 flex-1 gap-x-6 gap-y-2 lg:grid-cols-[1fr_auto]">
              <div class="min-w-0">
                <p class="flex flex-wrap items-baseline gap-x-2">
                  <NuxtLink :to="`/doctorants/${e.doctorant.id}`" class="font-semibold text-slate-800 hover:text-brand-700 hover:underline">{{ e.doctorant.nom_complet }}</NuxtLink>
                  <span class="text-xs text-slate-500">{{ [e.niveau, e.doctorant.equipe, e.doctorant.matricule].filter(Boolean).join(' · ') }}</span>
                </p>
                <p class="mt-1 text-sm text-slate-600">
                  {{ formaterDate(e.evalue_le) }}<template v-if="e.seance">, {{ e.seance }}</template>
                </p>
                <div class="mt-2 flex flex-wrap items-center gap-2 text-xs">
                  <span class="rounded px-2 py-0.5 font-semibold" :class="classeAvis(e.avis_comite)">{{ e.avis_comite_libelle }}</span>
                  <span v-if="admisTexte(e)" class="rounded px-2 py-0.5 font-semibold" :class="e.admis ? 'bg-brand-50 text-brand-800' : 'bg-gray-100 text-slate-600'">{{ admisTexte(e) }}</span>
                  <span v-if="e.inscription_suivante" class="text-slate-600">Inscrit en {{ e.inscription_suivante.niveau }} pour {{ e.inscription_suivante.annee }} ({{ e.inscription_suivante.statut_libelle.toLowerCase() }})</span>
                  <span v-if="e.credits_accordes !== null" class="text-slate-500">{{ e.credits_accordes }} crédits</span>
                </div>
                <ul v-if="e.rappels.length && filtres.onglet === 'suites'" class="mt-2 space-y-0.5 text-xs">
                  <li v-for="(r, i) in e.rappels" :key="i" :class="r.en_retard ? 'text-destructive' : 'text-sun-800'">{{ r.message }}<template v-if="r.en_retard"> Délai dépassé.</template></li>
                </ul>
              </div>

              <div class="flex flex-wrap items-center gap-x-4 gap-y-2 lg:flex-col lg:items-end lg:justify-between">
                <p class="text-xs" :class="e.a_renvoyer ? 'font-medium text-sun-800' : 'text-slate-500'">
                  <template v-if="e.a_renvoyer">Modifié depuis l'envoi du {{ formaterDate(e.notifie_le) }}</template>
                  <template v-else-if="e.notifie_le">Notifié le {{ formaterDate(e.notifie_le) }}<template v-if="e.directeur_en_copie">, directeur en copie</template></template>
                  <template v-else>Pas encore notifié</template>
                </p>
                <div class="flex items-center gap-1">
                  <Button variant="ghost" size="icon-sm" class="text-slate-500" as-child>
                    <a :href="`/telechargements/proces-verbaux/${e.id}.pdf`" target="_blank" rel="noopener" :aria-label="`PV de ${e.doctorant.nom_complet}`" title="Voir le PV"><FileText /></a>
                  </Button>
                  <Button variant="ghost" size="icon-sm" class="text-slate-500" as-child>
                    <NuxtLink :to="`/doctorants/${e.doctorant.id}`" :aria-label="`Dossier de ${e.doctorant.nom_complet}`" title="Dossier"><FolderOpen /></NuxtLink>
                  </Button>
                  <Button size="sm" :variant="e.notifie_le && !e.a_renvoyer ? 'outline' : 'default'" @click="notifier([e.id])">
                    <Send /> {{ e.notifie_le && !e.a_renvoyer ? 'Renvoyer' : 'Notifier' }}
                  </Button>
                </div>
              </div>
            </div>
          </li>
        </ul>

        <p v-else-if="data" class="px-4 py-12 text-center text-sm text-slate-400">
          {{ filtresActifs ? 'Aucune évaluation pour ces filtres.' : filtres.onglet === 'a_notifier' ? 'Tous les résultats ont été envoyés.' : filtres.onglet === 'suites' ? 'Aucune suite en attente.' : 'Aucun résultat envoyé pour le moment.' }}
        </p>
        <div v-else class="divide-y">
          <div v-for="n in 5" :key="n" class="flex gap-3 px-4 py-4 sm:px-6">
            <div class="size-4 animate-pulse rounded bg-gray-200" />
            <div class="grid flex-1 gap-2">
              <div class="h-4 w-56 animate-pulse rounded bg-gray-200" />
              <div class="h-3 w-40 animate-pulse rounded bg-gray-100" />
            </div>
          </div>
        </div>
      </div>
    </div>

    <PaginationSimple v-if="data" :meta="data.meta" @page="p => filtrer({ page: p })" />
    </template>

    <DialogueNotifierEvaluations v-model:open="envoi" :ids="aEnvoyer" @envoye="apresEnvoi" />
  </div>
</template>
