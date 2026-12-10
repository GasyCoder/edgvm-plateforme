<script setup lang="ts">
import { Loader2, Trash2 } from '@lucide/vue'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { AlertDialog, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from '@/components/ui/alert-dialog'

/**
 * Suppression définitive du dossier d'un ou plusieurs candidats jamais admis :
 * compte, présentations, pièces jointes. Les doctorants ne sont jamais supprimés (refus de l'API).
 */
const props = defineProps<{ candidats: { id: string, nom_complet: string }[] }>()
const ouvert = defineModel<boolean>('open', { default: false })
const emit = defineEmits<{ supprime: [] }>()

const api = useApi()
const { rafraichir: rafraichirEvaluations } = useEvaluations()
const envoi = ref(false)

async function supprimer() {
  envoi.value = true
  try {
    const reponse = props.candidats.length === 1
      ? await api<{ message: string }>(`/api/candidats/${props.candidats[0]!.id}`, { method: 'DELETE' })
      : await api<{ message: string }>('/api/candidats/supprimer', { method: 'POST', body: { ids: props.candidats.map(c => c.id) } })
    toast.success(reponse.message)
    ouvert.value = false
    clearNuxtData(cle => cle.startsWith('doctorant') || cle.startsWith('candidats') || cle.startsWith('evaluations'))
    rafraichirEvaluations()
    emit('supprime')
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
        <AlertDialogTitle>
          {{ candidats.length === 1 ? `Supprimer le dossier de ${candidats[0]?.nom_complet} ?` : `Supprimer ${candidats.length} dossiers de candidat ?` }}
        </AlertDialogTitle>
        <AlertDialogDescription>
          Définitif : le dossier, le compte, les présentations et les pièces jointes sont effacés. Un candidat déjà admis n'est jamais supprimé.
        </AlertDialogDescription>
      </AlertDialogHeader>
      <ul v-if="candidats.length > 1" class="max-h-48 overflow-y-auto text-sm text-slate-600">
        <li v-for="c in candidats" :key="c.id">{{ c.nom_complet }}</li>
      </ul>
      <AlertDialogFooter>
        <AlertDialogCancel :disabled="envoi">Annuler</AlertDialogCancel>
        <Button variant="destructive" :disabled="envoi" @click="supprimer"><Loader2 v-if="envoi" class="animate-spin" /><Trash2 v-else /> Supprimer</Button>
      </AlertDialogFooter>
    </AlertDialogContent>
  </AlertDialog>
</template>
