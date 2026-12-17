<script setup lang="ts">
import { Dialog, DialogContent } from '@/components/ui/dialog'
import type { PassageADecider } from '~/types'

/**
 * Fenêtre d'évaluation d'un candidat ; le formulaire (`FormulaireDecisionCandidat`, enregistrement automatique)
 * est remonté à chaque ouverture. Un clic à côté ou Échap ferme comme « Terminer » : la saisie n'est jamais perdue.
 */
defineProps<{ passage: PassageADecider | null }>()
const open = defineModel<boolean>('open', { default: false })
const emit = defineEmits<{ enregistre: [] }>()

const formulaire = ref<{ fermer: () => void } | null>(null)
const changer = (voulu: boolean) => {
  if (voulu) open.value = true
  else if (formulaire.value) formulaire.value.fermer()
  else open.value = false
}
</script>

<template>
  <Dialog :open="open" @update:open="changer">
    <DialogContent class="flex! max-h-[96dvh]! flex-col gap-0! overflow-hidden! p-0! max-sm:max-w-[calc(100%-1rem)]! sm:max-w-2xl lg:max-w-[min(64rem,calc(100%-2rem))]">
      <FormulaireDecisionCandidat v-if="passage" ref="formulaire" :passage="passage" @enregistre="emit('enregistre')" @ferme="open = false" />
    </DialogContent>
  </Dialog>
</template>
