<script setup lang="ts">
import { toast } from 'vue-sonner'
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import type { PassageSeance, ProcesVerbal, VersionFicheEvaluation } from '~/types'
import type { PropositionPv, SeancePv } from '~/components/FormulaireProcesVerbal.vue'

/**
 * Saisie du PV d'évaluation : lit ce qu'il faut, puis ouvre le formulaire (`FormulaireProcesVerbal`, enregistrement automatique).
 * Trois entrées : un passage de la page séance ; le dossier du doctorant pour un nouveau PV (rattaché à l'une
 * de ses séances passées, ou hors séance) ; le dossier ou la page Évaluations pour modifier un PV existant.
 */
const props = defineProps<{
  passage?: PassageSeance | null
  doctorant?: { id: string, nom_complet: string } | null
  procesVerbal?: ProcesVerbal | null
}>()
const emit = defineEmits<{ enregistre: [] }>()
const ouvert = defineModel<boolean>('open', { default: false })

const api = useApi()
/* Un PV enregistré ou modifié change le nombre de résultats à envoyer (pastille du menu) */
const { rafraichir: rafraichirEvaluations } = useEvaluations()
const depart = ref<{ pv: ProcesVerbal | null, proposition: PropositionPv | null, seances: SeancePv[] } | null>(null)
const formulaire = ref<{ fermer: () => void } | null>(null)
const nomDoctorant = computed(() => props.passage?.doctorant.nom_complet ?? props.doctorant?.nom_complet ?? '')

watch(ouvert, async (estOuvert) => {
  depart.value = null
  if (!estOuvert) return
  if (props.procesVerbal) {
    depart.value = { pv: props.procesVerbal, proposition: null, seances: [] }
    return
  }
  try {
    if (props.passage) {
      const reponse = await api<{ data: ProcesVerbal | null, proposition: PropositionPv | null }>(`/api/passages/${props.passage.id}/proces-verbal`)
      depart.value = { pv: reponse.data, proposition: reponse.proposition, seances: [] }
    }
    else if (props.doctorant) {
      const reponse = await api<{ proposition: { version: VersionFicheEvaluation, niveau: string | null, evalue_le: string }, passages: SeancePv[] }>(`/api/doctorants/${props.doctorant.id}/proces-verbaux/nouveau`)
      depart.value = { pv: null, proposition: reponse.proposition, seances: reponse.passages }
    }
  }
  catch (e) {
    toast.error(messageErreur(e))
    ouvert.value = false
  }
})

const fermer = () => formulaire.value ? formulaire.value.fermer() : (ouvert.value = false)
function enregistre() {
  emit('enregistre')
  rafraichirEvaluations()
}
</script>

<template>
  <Dialog :open="ouvert" @update:open="voulu => voulu ? (ouvert = true) : fermer()">
    <DialogContent class="flex! max-h-[96dvh]! flex-col gap-0! overflow-hidden! p-0! max-sm:max-w-[calc(100%-1rem)]! sm:max-w-2xl lg:h-[min(96dvh,52rem)] lg:max-w-[min(80rem,calc(100%-2rem))]">
      <FormulaireProcesVerbal
        v-if="depart"
        ref="formulaire"
        :nom="nomDoctorant"
        :depart="depart"
        :passage-id="passage?.id ?? null"
        :doctorant-id="doctorant?.id ?? null"
        @enregistre="enregistre"
        @ferme="ouvert = false"
      />
      <template v-else>
        <DialogHeader class="flex-none border-b border-gray-200 bg-gray-50 px-5 py-4 pe-12 text-start sm:px-6">
          <DialogTitle class="leading-snug">PV d'évaluation de {{ nomDoctorant }}</DialogTitle>
          <DialogDescription>Ouverture de la fiche...</DialogDescription>
        </DialogHeader>
        <div class="grid min-h-0 flex-1 gap-6 overflow-hidden px-5 py-5 sm:px-6 lg:grid-cols-2" aria-busy="true">
          <div v-for="n in 4" :key="n" class="min-h-36 animate-pulse rounded-lg bg-gray-100" />
        </div>
      </template>
    </DialogContent>
  </Dialog>
</template>
