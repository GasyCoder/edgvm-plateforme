<script setup lang="ts">
import { CloudCheck, Loader2, TriangleAlert, Undo2 } from '@lucide/vue'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Textarea } from '@/components/ui/textarea'
import type { AvisProjet, PassageADecider } from '~/types'

/**
 * Évaluation d'un candidat, comme sur la fiche d'évaluation : le projet de thèse (pertinence, originalité,
 * faisabilité) puis l'avis du jury (admis, ajourné, non admis). Enregistrement automatique (demandé par l'utilisateur) :
 * une case au clic, un texte en quittant le champ ou après une pause. Rien ne part vers le candidat :
 * l'annonce et l'admission restent des actions confirmées à part.
 */
const props = defineProps<{ passage: PassageADecider }>()
const emit = defineEmits<{ enregistre: [], ferme: [] }>()

const DECISIONS = [
  { valeur: 'admis', libelle: 'Admis', teinte: 'positif', aide: 'Inscrit en première année (D1) à l\'admission.' },
  { valeur: 'ajourne', libelle: 'Ajourné', teinte: 'attention', aide: 'Il présente de nouveau son projet, corrigé, lors d\'une prochaine séance.' },
  { valeur: 'non_admis', libelle: 'Non admis', teinte: 'negatif', aide: 'La candidature est close.' },
] as const
type Decision = typeof DECISIONS[number]['valeur']

const api = useApi()
const formulaire = reactive({
  avis_projet: (props.passage.avis_projet as AvisProjet | null) ?? null,
  remarques_projet: props.passage.remarques_projet ?? '',
  modalite_audition: props.passage.modalite_audition,
  decision: (props.passage.decision as Decision | null) ?? null,
  observation: props.passage.observation ?? '',
})
const ouverture = { ...formulaire }
const aideDecision = computed(() => DECISIONS.find(d => d.valeur === formulaire.decision)?.aide)

const decisionEnregistree = ref<string | null>(props.passage.decision)
async function envoyer(champs: Record<string, unknown>) {
  const reponse = await api<{ decision: string | null }>(`/api/passages/${props.passage.id}/decision`, { method: 'PATCH', body: champs, keepalive: true })
  decisionEnregistree.value = reponse.decision
}
const auto = useEnregistrementAuto({ actif: () => true, valeurs: () => ({ ...formulaire }), envoyer })
watch(() => [formulaire.avis_projet, formulaire.decision, formulaire.modalite_audition], () => { auto.enregistrer() })
const aCorriger = computed(() => Object.keys(auto.erreurs.value).length)

const occupe = ref(false)
const retire = ref(false)
const confirmation = ref(false)
/** Fermeture : termine l'enregistrement ; une saisie qui n'a pas pu partir se confirme. */
async function terminer() {
  if (occupe.value) return
  occupe.value = true
  try {
    await auto.enregistrer()
    if (aCorriger.value || auto.nonEnregistre.value) {
      confirmation.value = true
      return
    }
    if (auto.dejaEnregistre.value) toast.success('Évaluation enregistrée.')
    emit('ferme')
  }
  finally {
    occupe.value = false
  }
}
defineExpose({ fermer: terminer })

onBeforeUnmount(() => {
  if (auto.dejaEnregistre.value || retire.value) emit('enregistre')
})

function retablir() {
  Object.assign(formulaire, ouverture)
  auto.enregistrer()
}
async function retirer() {
  occupe.value = true
  try {
    await api(`/api/passages/${props.passage.id}/decision`, { method: 'PUT', body: { decision: null, observation: null } })
    retire.value = true
    toast.success('Évaluation retirée : à saisir de nouveau.')
    emit('ferme')
  }
  catch (e) {
    toast.error(messageErreur(e))
  }
  finally {
    occupe.value = false
  }
}

const section = 'flex flex-col gap-4 px-5 py-5 sm:px-6'
const titre = 'flex items-center gap-2.5 text-base font-semibold leading-snug text-slate-900'
const numero = 'flex size-6 flex-none items-center justify-center rounded-full bg-brand-100 text-xs font-bold tabular-nums text-brand-800'
const zoneTexte = 'min-h-28 bg-white px-3.5 py-2 text-base leading-relaxed md:text-[0.95rem] lg:resize-none'
</script>

<template>
  <DialogHeader class="flex-none gap-1 border-b border-gray-200 bg-gray-50 px-5 py-4 pe-12 text-start sm:px-6">
    <DialogTitle class="leading-snug">Évaluation de {{ passage.nom }}</DialogTitle>
    <DialogDescription class="leading-snug">
      Présentation du projet de thèse du {{ formaterDate(passage.date) }}<template v-if="passage.decision">. <span class="font-medium text-sun-700">Une décision modifiée est à annoncer de nouveau.</span></template>
    </DialogDescription>
  </DialogHeader>

  <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain max-lg:[scrollbar-width:none]">
    <form id="form-evaluation-candidat" class="grid lg:grid-cols-2 lg:divide-x lg:divide-gray-200" novalidate @submit.prevent="terminer" @focusout="auto.enregistrer()">
      <section :class="section" aria-labelledby="candidat-titre-1">
        <h3 id="candidat-titre-1" :class="titre"><span :class="numero" aria-hidden="true">1</span>Évaluation du projet de thèse</h3>
        <ChoixUnique v-model="formulaire.modalite_audition" nom="modalite-audition" libelle="L'audition s'est déroulée en" :options="MODALITES_AUDITION" requis :erreur="auto.erreurs.value.modalite_audition" />
        <ChoixAvis v-model="formulaire.avis_projet" nom="avis-projet" libelle="Pertinence, originalité et faisabilité du projet présenté" :erreur="auto.erreurs.value.avis_projet" />
        <ChampFormulaire libelle="Remarques et recommandations" pour="evaluation-remarques-projet" :erreur="auto.erreurs.value.remarques_projet" class="gap-1.5!">
          <Textarea id="evaluation-remarques-projet" v-model="formulaire.remarques_projet" rows="5" maxlength="2000" placeholder="Facultatif" :class="zoneTexte" />
        </ChampFormulaire>
      </section>

      <section :class="section" class="max-lg:border-t max-lg:border-gray-200" aria-labelledby="candidat-titre-2">
        <h3 id="candidat-titre-2" :class="titre"><span :class="numero" aria-hidden="true">2</span>Avis du jury sur le projet</h3>
        <div class="grid gap-2">
          <ChoixUnique v-model="formulaire.decision" nom="decision" libelle="Décision" :options="[...DECISIONS]" :erreur="auto.erreurs.value.decision" />
          <p v-if="aideDecision" class="text-sm text-slate-600">{{ aideDecision }}</p>
        </div>
        <ChampFormulaire libelle="Remarques et recommandations générales" pour="evaluation-observation" :erreur="auto.erreurs.value.observation" class="gap-1.5!">
          <Textarea id="evaluation-observation" v-model="formulaire.observation" rows="5" maxlength="2000" placeholder="Facultatif" :class="zoneTexte" />
        </ChampFormulaire>
      </section>
    </form>
  </div>

  <DialogFooter class="flex-none flex-row flex-wrap items-center justify-end gap-2 border-t border-gray-200 px-5 pb-[calc(0.75rem+var(--bas-securise,0px))] pt-3 sm:px-6">
    <template v-if="confirmation">
      <p class="me-auto text-sm font-medium text-slate-800 max-sm:w-full" role="alert">{{ aCorriger ? 'Un champ à corriger n\'est pas enregistré.' : `Les dernières modifications ne sont pas enregistrées. ${auto.echec.value}` }}</p>
      <Button type="button" variant="outline" class="h-10 max-sm:flex-1" @click="confirmation = false">Continuer la saisie</Button>
      <Button type="button" variant="outline" class="h-10 text-destructive hover:text-destructive max-sm:flex-1" @click="emit('ferme')">Fermer sans enregistrer</Button>
    </template>
    <template v-else>
      <div class="me-auto flex min-w-0 items-center gap-1.5 text-sm max-sm:w-full" role="status">
        <template v-if="auto.enCours.value"><Loader2 class="size-4 flex-none animate-spin text-slate-400" /><span class="text-slate-500">Enregistrement...</span></template>
        <span v-else-if="aCorriger" class="flex items-center gap-1.5 font-semibold text-destructive"><TriangleAlert class="size-4 flex-none" />Un champ à corriger</span>
        <button v-else-if="auto.echec.value && auto.nonEnregistre.value" type="button" class="flex items-center gap-1.5 font-semibold text-destructive" :title="auto.echec.value" @click="auto.enregistrer()"><TriangleAlert class="size-4 flex-none" />Pas enregistré, réessayer</button>
        <span v-else-if="auto.nonEnregistre.value" class="text-slate-500">Saisie en cours</span>
        <template v-else><CloudCheck class="size-4 flex-none text-brand-600" /><span class="text-slate-600">{{ auto.dejaEnregistre.value ? 'Tout est enregistré' : 'Enregistrement automatique' }}</span></template>
      </div>
      <Button v-if="auto.different.value" type="button" variant="ghost" class="h-10 text-slate-500" :disabled="occupe" @click="retablir"><Undo2 /> Annuler mes modifications</Button>
      <Button v-else-if="decisionEnregistree" type="button" variant="ghost" class="h-10 text-slate-500 hover:text-destructive" :disabled="occupe" @click="retirer">Retirer l'évaluation</Button>
      <Button type="submit" form="form-evaluation-candidat" class="h-10 px-6 max-sm:flex-1" :disabled="occupe"><Loader2 v-if="occupe" class="animate-spin" /> Terminer</Button>
    </template>
  </DialogFooter>
</template>
