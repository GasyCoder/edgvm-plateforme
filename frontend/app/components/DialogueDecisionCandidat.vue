<script setup lang="ts">
import { Loader2 } from '@lucide/vue'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Label } from '@/components/ui/label'
import { Textarea } from '@/components/ui/textarea'
import type { PassageADecider } from '~/types'

/**
 * Évaluation d'un candidat, comme sur la fiche d'évaluation : le projet de thèse (pertinence, originalité,
 * faisabilité) puis l'avis du jury (admis, ajourné, non admis). Plus modifiable après l'admission.
 */
const props = defineProps<{ passage: PassageADecider | null }>()
const open = defineModel<boolean>('open', { default: false })
const emit = defineEmits<{ enregistre: [] }>()

const AVIS = [
  { valeur: 'valide', libelle: 'Validé' },
  { valeur: 'non_valide', libelle: 'Non validé' },
  { valeur: 'valide_sous_reserve', libelle: 'Validé sous réserve' },
] as const
const DECISIONS = [
  { valeur: 'admis', libelle: 'Admis', aide: 'Inscrit en première année (D1) à l\'admission.' },
  { valeur: 'ajourne', libelle: 'Ajourné', aide: 'Il présente de nouveau son projet, corrigé, lors d\'une prochaine séance.' },
  { valeur: 'non_admis', libelle: 'Non admis', aide: 'La candidature est close.' },
] as const

const api = useApi()
const formulaire = reactive({ avis_projet: '', remarques_projet: '', decision: '', observation: '' })
const enregistrement = ref(false)
const aideDecision = computed(() => DECISIONS.find(d => d.valeur === formulaire.decision)?.aide)
watch(open, (ouvert) => {
  if (ouvert && props.passage) {
    Object.assign(formulaire, {
      avis_projet: props.passage.avis_projet ?? '',
      remarques_projet: props.passage.remarques_projet ?? '',
      decision: props.passage.decision ?? '',
      observation: props.passage.observation ?? '',
    })
  }
})

async function envoyer(corps: Record<string, string | null>, message: string) {
  if (!props.passage) return
  enregistrement.value = true
  try {
    await api(`/api/passages/${props.passage.id}/decision`, { method: 'PUT', body: corps })
    toast.success(message)
    open.value = false
    emit('enregistre')
  }
  catch (e) {
    toast.error(messageErreur(e))
  }
  finally {
    enregistrement.value = false
  }
}
const enregistrer = () => {
  if (!formulaire.avis_projet || !formulaire.decision) return
  envoyer({
    avis_projet: formulaire.avis_projet,
    remarques_projet: formulaire.remarques_projet.trim() || null,
    decision: formulaire.decision,
    observation: formulaire.observation.trim() || null,
  }, 'Évaluation enregistrée.')
}
const retirer = () => envoyer({ decision: null, observation: null }, 'Évaluation retirée : à saisir de nouveau.')
</script>

<template>
  <Dialog v-model:open="open">
    <DialogContent class="max-h-[92dvh] overflow-y-auto sm:max-w-xl">
      <DialogHeader>
        <DialogTitle>Évaluation du candidat</DialogTitle>
        <DialogDescription>
          {{ passage?.nom }}, présentation du {{ passage ? formaterDate(passage.date) : '' }}.<template v-if="passage?.decision"> Une décision modifiée est à annoncer de nouveau.</template>
        </DialogDescription>
      </DialogHeader>
      <form id="form-evaluation-candidat" class="grid gap-5" @submit.prevent="enregistrer">
        <fieldset class="grid gap-3 rounded-md border p-4">
          <legend class="px-1 text-sm font-semibold text-slate-800">Évaluation du projet de thèse</legend>
          <p class="text-sm text-slate-600">Pertinence, originalité et faisabilité du projet présenté</p>
          <div class="flex flex-wrap gap-2" role="radiogroup" aria-label="Évaluation du projet de thèse">
            <Button v-for="a in AVIS" :key="a.valeur" type="button" size="sm" :variant="formulaire.avis_projet === a.valeur ? 'default' : 'outline'" role="radio" :aria-checked="formulaire.avis_projet === a.valeur" @click="formulaire.avis_projet = a.valeur">{{ a.libelle }}</Button>
          </div>
          <div class="grid gap-2">
            <Label for="evaluation-remarques-projet">Remarques et recommandations</Label>
            <Textarea id="evaluation-remarques-projet" v-model="formulaire.remarques_projet" rows="2" maxlength="2000" placeholder="Facultatif" />
          </div>
        </fieldset>

        <fieldset class="grid gap-3 rounded-md border p-4">
          <legend class="px-1 text-sm font-semibold text-slate-800">Avis du jury sur le projet</legend>
          <div class="flex flex-wrap gap-2" role="radiogroup" aria-label="Avis du jury sur le projet">
            <Button v-for="d in DECISIONS" :key="d.valeur" type="button" size="sm" :variant="formulaire.decision === d.valeur ? 'default' : 'outline'" role="radio" :aria-checked="formulaire.decision === d.valeur" @click="formulaire.decision = d.valeur">{{ d.libelle }}</Button>
          </div>
          <p v-if="aideDecision" class="text-xs text-slate-500">{{ aideDecision }}</p>
          <div class="grid gap-2">
            <Label for="evaluation-observation">Remarques et recommandations générales</Label>
            <Textarea id="evaluation-observation" v-model="formulaire.observation" rows="2" maxlength="2000" placeholder="Facultatif" />
          </div>
        </fieldset>
      </form>
      <DialogFooter class="gap-2 sm:justify-between">
        <Button v-if="passage?.decision" type="button" variant="ghost" class="text-slate-500 hover:text-destructive" :disabled="enregistrement" @click="retirer">Retirer l'évaluation</Button>
        <span v-else />
        <div class="flex flex-col-reverse gap-2 sm:flex-row">
          <Button variant="outline" :disabled="enregistrement" @click="open = false">Annuler</Button>
          <Button type="submit" form="form-evaluation-candidat" :disabled="enregistrement || !formulaire.avis_projet || !formulaire.decision" :title="!formulaire.avis_projet || !formulaire.decision ? 'Choisissez l\'évaluation du projet et l\'avis du jury' : undefined">
            <Loader2 v-if="enregistrement" class="animate-spin" /> Enregistrer
          </Button>
        </div>
      </DialogFooter>
    </DialogContent>
  </Dialog>
</template>
