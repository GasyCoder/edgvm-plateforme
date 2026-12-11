<script setup lang="ts">
import { Loader2 } from '@lucide/vue'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Label } from '@/components/ui/label'
import { Textarea } from '@/components/ui/textarea'
import type { PassageADecider } from '~/types'

/**
 * Évaluation d'un candidat : décision du jury (admis, ajourné, non admis) et observation,
 * pour sa présentation du projet de thèse. Plus modifiable après l'admission.
 */
const props = defineProps<{ passage: PassageADecider | null }>()
const open = defineModel<boolean>('open', { default: false })
const emit = defineEmits<{ enregistre: [] }>()

const DECISIONS = [
  { valeur: 'admis', libelle: 'Admis' },
  { valeur: 'ajourne', libelle: 'Ajourné' },
  { valeur: 'non_admis', libelle: 'Non admis' },
] as const

const api = useApi()
const formulaire = reactive({ decision: '' as string, observation: '' })
const enregistrement = ref(false)
watch(open, (ouvert) => {
  if (ouvert && props.passage) Object.assign(formulaire, { decision: props.passage.decision ?? '', observation: props.passage.observation ?? '' })
})

async function enregistrer() {
  if (!props.passage || !formulaire.decision) return
  enregistrement.value = true
  try {
    await api(`/api/passages/${props.passage.id}/decision`, { method: 'PUT', body: { decision: formulaire.decision, observation: formulaire.observation.trim() || null } })
    toast.success('Décision enregistrée.')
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
</script>

<template>
  <Dialog v-model:open="open">
    <DialogContent class="sm:max-w-lg">
      <DialogHeader>
        <DialogTitle>Décision du jury</DialogTitle>
        <DialogDescription>
          {{ passage?.nom }}, présentation du {{ passage ? formaterDate(passage.date) : '' }}.<template v-if="passage?.decision"> Une décision modifiée est à annoncer de nouveau.</template>
        </DialogDescription>
      </DialogHeader>
      <form id="form-decision-candidat" class="grid gap-4" @submit.prevent="enregistrer">
        <div class="grid gap-2">
          <Label>Décision</Label>
          <div class="flex flex-wrap gap-2" role="radiogroup" aria-label="Décision">
            <Button v-for="d in DECISIONS" :key="d.valeur" type="button" size="sm" :variant="formulaire.decision === d.valeur ? 'default' : 'outline'" role="radio" :aria-checked="formulaire.decision === d.valeur" @click="formulaire.decision = d.valeur">{{ d.libelle }}</Button>
          </div>
        </div>
        <div class="grid gap-2">
          <Label for="decision-candidat-observation">Observation du jury</Label>
          <Textarea id="decision-candidat-observation" v-model="formulaire.observation" rows="3" maxlength="2000" placeholder="Facultatif" />
        </div>
      </form>
      <DialogFooter>
        <Button variant="outline" :disabled="enregistrement" @click="open = false">Annuler</Button>
        <Button type="submit" form="form-decision-candidat" :disabled="enregistrement || !formulaire.decision"><Loader2 v-if="enregistrement" class="animate-spin" /> Enregistrer</Button>
      </DialogFooter>
    </DialogContent>
  </Dialog>
</template>
