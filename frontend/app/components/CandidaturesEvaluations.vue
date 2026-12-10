<script setup lang="ts">
import { FolderOpen, Gavel, Loader2, Mail, Search, UserCheck } from '@lucide/vue'
import { useDebounceFn } from '@vueuse/core'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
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
    clearNuxtData(cle => cle.startsWith('doctorant') || cle.startsWith('candidats'))
    refresh()
    emit('change')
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

const classeDecision = (decision: Candidature['decision']) => ({ admis: 'bg-leaf-50 text-leaf-600', ajourne: 'bg-sun-100 text-sun-700', non_admis: 'bg-red-50 text-destructive' } as Record<string, string>)[decision ?? ''] ?? 'bg-gray-100 text-slate-500'
const classeEtat = (etat: Candidature['etat']) => ['informe', 'admis'].includes(etat) ? 'text-slate-500' : 'font-medium text-sun-800'
</script>

<template>
  <div>
    <div class="-mx-3 border-y border-gray-300 bg-white sm:mx-0 sm:rounded-md sm:border-x">
      <div class="flex flex-col gap-3 border-b p-4 sm:flex-row sm:items-center sm:p-5">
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
        <ul v-if="lignes.length" class="divide-y">
          <li v-for="c in lignes" :key="c.id" class="grid gap-x-6 gap-y-2 px-4 py-4 sm:px-6 lg:grid-cols-[1fr_auto]">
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

            <div class="flex flex-wrap items-center gap-x-4 gap-y-2 lg:flex-col lg:items-end lg:justify-between">
              <p class="text-xs" :class="classeEtat(c.etat)">
                {{ c.etat_libelle }}<template v-if="c.etat === 'informe' && c.decision_notifiee_le"> le {{ formaterDate(c.decision_notifiee_le) }}</template>
              </p>
              <div class="flex items-center gap-1">
                <Button variant="ghost" size="icon-sm" class="text-slate-500" as-child>
                  <NuxtLink :to="`/doctorants/${c.doctorant.id}`" :aria-label="`Dossier de ${c.doctorant.nom_complet}`" title="Dossier"><FolderOpen /></NuxtLink>
                </Button>
                <Button v-if="c.etat === 'decision_a_saisir'" size="sm" variant="outline" as-child>
                  <NuxtLink :to="`/seances/${c.seance.id}`"><Gavel /> Saisir la décision</NuxtLink>
                </Button>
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
