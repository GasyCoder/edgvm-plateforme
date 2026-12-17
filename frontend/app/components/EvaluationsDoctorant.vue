<script setup lang="ts">
import { AlertTriangle, ChevronDown, ClipboardCheck, Clock, ExternalLink, Pencil } from '@lucide/vue'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import type { Doctorant, ProcesVerbal } from '~/types'

/**
 * PV d'évaluation du doctorant (séminaires, états d'avancement), du plus récent au plus ancien.
 * Les rappels du PV le plus récent (corrections, nouvelle présentation, dérogation) s'affichent en tête.
 */
const props = defineProps<{ doctorant: Doctorant }>()

const api = useApi()
const { estSuperAdmin, estDoctorant } = useAuth()
/** Un PV « Admis : Oui » peut créer l'inscription de l'année suivante : la fiche se recharge aussi. */
const emit = defineEmits<{ enregistre: [] }>()
const { data: proces, status, refresh } = useDonnees(
  () => `proces-verbaux-${props.doctorant.id}`,
  () => api<{ data: ProcesVerbal[] }>(`/api/doctorants/${props.doctorant.id}/proces-verbaux`).then(r => r.data),
  { default: () => [] as ProcesVerbal[] },
)
const rappels = computed(() => proces.value[0]?.rappels ?? [])
const deplie = ref<number | null>(null)
const basculer = (id: number) => { deplie.value = deplie.value === id ? null : id }

/* Saisie par la scolarité : nouveau PV (séance passée du doctorant ou hors séance), ou modification */
const saisie = ref(false)
const pvModifie = ref<ProcesVerbal | null>(null)
function saisir(pv: ProcesVerbal | null = null) {
  pvModifie.value = pv
  saisie.value = true
}
</script>

<template>
  <Card>
    <CardHeader class="flex flex-row items-start justify-between gap-3">
      <div class="grid gap-1.5">
        <CardTitle class="flex items-center gap-2"><ClipboardCheck class="size-[1.1rem] flex-none text-brand-600" aria-hidden="true" /> Évaluations <span v-if="proces.length" class="font-normal text-slate-400">({{ proces.length }})</span></CardTitle>
        <CardDescription v-if="!estDoctorant">PV des séminaires et états d'avancement.</CardDescription>
      </div>
      <Button v-if="estSuperAdmin" variant="outline" size="sm" @click="saisir()"><ClipboardCheck /> Saisir un PV</Button>
    </CardHeader>
    <CardContent class="grid gap-4">
      <div v-if="status === 'pending' && !proces.length" class="grid gap-3" aria-busy="true">
        <div v-for="n in 2" :key="n" class="h-12 animate-pulse rounded-md bg-gray-100" />
      </div>

      <template v-else>
        <ul v-if="rappels.length" class="grid gap-2" aria-label="Rappels">
          <li v-for="rappel in rappels" :key="rappel.type" class="flex items-start gap-2 rounded-md px-3 py-2 text-sm" :class="rappel.en_retard ? 'bg-red-50 text-destructive' : 'bg-sun-50 text-sun-700'">
            <AlertTriangle class="mt-0.5 size-4 flex-none" aria-hidden="true" />
            <span>{{ rappel.message }}<template v-if="rappel.en_retard"> Délai dépassé.</template></span>
          </li>
        </ul>

        <p v-if="!proces.length && estDoctorant" class="text-[0.9rem] leading-relaxed text-slate-600">Aucune évaluation pour le moment. Le procès-verbal s'affichera ici après votre séminaire ou votre état d'avancement.</p>
        <p v-else-if="!proces.length" class="text-sm text-slate-400">Aucune évaluation enregistrée pour le moment.</p>
        <ul v-else class="divide-y divide-gray-200">
          <li v-for="pv in proces" :key="pv.id" class="py-3">
            <div v-if="pv.en_attente" class="flex items-center gap-3">
              <div class="min-w-0 flex-1">
                <p class="line-clamp-2 text-sm font-semibold text-slate-700">{{ pv.seance?.intitule ?? 'Évaluation hors séance' }}</p>
                <p class="text-xs text-slate-500">{{ formaterDate(pv.evalue_le) }}. Vous serez prévenu dès que l'École publie le résultat.</p>
              </div>
              <span class="inline-flex flex-none items-center gap-1 rounded bg-sun-100 px-2 py-0.5 text-xs font-semibold text-sun-700"><Clock class="size-3.5" aria-hidden="true" /> En attente</span>
            </div>
            <button v-else type="button" class="flex w-full items-center gap-3 text-start" :aria-expanded="deplie === pv.id" @click="basculer(pv.id)">
              <div class="min-w-0 flex-1">
                <p class="line-clamp-2 text-sm font-semibold text-slate-700">{{ pv.seance?.intitule ?? 'Évaluation hors séance' }}</p>
                <p class="text-xs text-slate-400">{{ formaterDate(pv.evalue_le) }}<template v-if="pv.niveau"> · {{ pv.est_derogation ? 'Dérogation' : pv.niveau }}</template></p>
              </div>
              <span class="flex-none rounded px-2 py-0.5 text-xs font-semibold" :class="classeAvis(pv.avis_comite)">{{ pv.avis_comite_libelle }}</span>
              <ChevronDown class="size-4 flex-none text-slate-400 transition-transform" :class="deplie === pv.id ? 'rotate-180' : ''" aria-hidden="true" />
            </button>

            <dl v-if="deplie === pv.id && !pv.en_attente" class="mt-3 grid gap-3 rounded-md bg-gray-50 p-3 text-sm">
              <div>
                <dt class="text-xs text-slate-400">{{ pv.libelles.critere_rapport }}</dt>
                <dd class="text-slate-700">
                  {{ pv.avis_rapport_libelle ?? 'Non renseigné' }}<template v-if="pv.credits_accordes !== null">, {{ pv.credits_accordes }} crédits sur 150</template><template v-if="pv.articles_publies !== null">, {{ pv.articles_publies }} article(s) publié(s)</template>
                  <span v-if="pv.remarques_rapport" class="block whitespace-pre-line text-slate-500">{{ pv.remarques_rapport }}</span>
                </dd>
              </div>
              <div>
                <dt class="text-xs text-slate-400">{{ pv.libelles.tableau_document }}</dt>
                <dd class="text-slate-700">
                  {{ pv.avis_document_libelle ?? 'Non renseigné' }}<template v-if="pv.formations_suivies !== null">, {{ pv.formations_suivies }} formation(s) suivie(s)</template>
                  <span v-if="pv.remarques_ecole" class="block whitespace-pre-line text-slate-500">École doctorale : {{ pv.remarques_ecole }}</span>
                </dd>
              </div>
              <div v-if="pv.remarques_generales || pv.observation_comite">
                <dt class="text-xs text-slate-400">Remarques du comité de suivi</dt>
                <dd class="whitespace-pre-line text-slate-700">{{ [pv.remarques_generales, pv.observation_comite].filter(Boolean).join('\n') }}</dd>
              </div>
              <div v-if="pv.decision_conseil">
                <dt class="text-xs text-slate-400">Décision du Conseil de l'École Doctorale</dt>
                <dd class="font-medium" :class="pv.admis ? 'text-brand-700' : 'text-slate-700'">{{ pv.decision_conseil }}</dd>
              </div>
              <div v-if="pv.derogation_a_deposer">
                <dt class="sr-only">Dérogation</dt>
                <dd class="font-medium text-sun-700">Demande de dérogation à déposer</dd>
              </div>
              <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs">
                <a v-if="pv.fiche_signee" :href="pv.fiche_signee.url" target="_blank" rel="noopener" class="inline-flex items-center gap-1 font-medium text-brand-700 hover:underline"><ExternalLink class="size-3.5" /> Fiche signée</a>
                <button v-if="estSuperAdmin" type="button" class="inline-flex items-center gap-1 font-medium text-brand-700 hover:underline" @click="saisir(pv)"><Pencil class="size-3.5" /> Modifier</button>
                <NuxtLink v-if="estSuperAdmin && pv.seance" :to="`/seances/${pv.seance.id}`" class="font-medium text-brand-700 hover:underline">Voir la séance</NuxtLink>
                <span v-if="pv.saisi_par" class="text-slate-400">Saisi par {{ pv.saisi_par }}</span>
              </div>
            </dl>
          </li>
        </ul>
      </template>
    </CardContent>
    <DialogueProcesVerbal v-if="estSuperAdmin" v-model:open="saisie" :doctorant="{ id: doctorant.id, nom_complet: doctorant.nom_complet }" :proces-verbal="pvModifie" @enregistre="() => { refresh(); emit('enregistre') }" />
  </Card>
</template>
