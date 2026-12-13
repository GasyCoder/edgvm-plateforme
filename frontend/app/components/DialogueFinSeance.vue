<script setup lang="ts">
import { Ban, Loader2, Trash2 } from '@lucide/vue'
import { toast } from 'vue-sonner'
import { AlertDialog, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from '@/components/ui/alert-dialog'
import { Button } from '@/components/ui/button'
import type { Seance } from '~/types'

/** Supprimer une séance ; si ses convocations sont parties, elle s'annule (les personnes ont été prévenues). Depuis la liste et depuis la fiche. */
const props = defineProps<{ seance: Seance }>()
const ouvert = defineModel<boolean>('open', { default: false })
const emit = defineEmits<{ supprimee: [], annulee: [seance: Seance] }>()

const api = useApi()
const envoi = ref(false)
const convoquee = computed(() => !!props.seance.convocations_envoyees_le)
const nombre = computed(() => props.seance.passages_count ?? props.seance.passages?.length ?? 0)

async function confirmer() {
  envoi.value = true
  try {
    if (convoquee.value) {
      const { data } = await api<{ data: Seance }>(`/api/seances/${props.seance.id}/annuler`, { method: 'POST' })
      toast.success('Séance annulée.')
      ouvert.value = false
      emit('annulee', data)
    }
    else {
      await api(`/api/seances/${props.seance.id}`, { method: 'DELETE' })
      toast.success('Séance supprimée.')
      ouvert.value = false
      emit('supprimee')
    }
  }
  catch (e) {
    toast.error(messageErreur(e))
  }
  finally {
    envoi.value = false
  }
}
</script>

<template>
  <AlertDialog v-model:open="ouvert">
    <AlertDialogContent>
      <AlertDialogHeader>
        <AlertDialogTitle>{{ convoquee ? 'Annuler la séance ?' : 'Supprimer la séance ?' }}</AlertDialogTitle>
        <AlertDialogDescription>
          <span class="mb-2 block font-medium text-slate-800">{{ seance.titre }}, {{ formaterJour(seance.date).toLowerCase() }} à {{ seance.heure_debut }}</span>
          <template v-if="convoquee">Les convocations sont déjà parties : la séance reste visible comme annulée, et les modérateurs et le jury redeviennent disponibles sur ces créneaux. Prévenez les personnes concernées.</template>
          <template v-else>La séance{{ nombre ? ` et ${nombre > 1 ? `ses ${nombre} passages seront supprimés` : 'son passage seront supprimés'}` : ' sera supprimée' }} définitivement. Personne n'a encore été convoqué.</template>
        </AlertDialogDescription>
      </AlertDialogHeader>
      <AlertDialogFooter>
        <AlertDialogCancel :disabled="envoi">Retour</AlertDialogCancel>
        <Button variant="destructive" :disabled="envoi" @click="confirmer">
          <Loader2 v-if="envoi" class="animate-spin" /><Ban v-else-if="convoquee" /><Trash2 v-else />
          {{ convoquee ? 'Annuler la séance' : 'Supprimer' }}
        </Button>
      </AlertDialogFooter>
    </AlertDialogContent>
  </AlertDialog>
</template>
