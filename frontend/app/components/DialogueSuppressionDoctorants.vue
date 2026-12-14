<script setup lang="ts">
import { Loader2, Trash2 } from '@lucide/vue'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { AlertDialog, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from '@/components/ui/alert-dialog'

/**
 * Suppression définitive du dossier d'un ou plusieurs doctorants. L'API garde ceux qui ont un paiement, un acte,
 * un PV, un reçu à vérifier ou une soutenance évaluée, et dit lesquels.
 */
const props = defineProps<{ doctorants: { id: string, nom_complet: string }[] }>()
const ouvert = defineModel<boolean>('open', { default: false })
const emit = defineEmits<{ supprime: [nombre: number] }>()

const api = useApi()
const envoi = ref(false)
/* Refus de l'API (paiement, acte...) : il reste à l'écran, avec ce qu'il faut faire à la place */
const refus = ref('')
watch(ouvert, (visible) => { if (visible) refus.value = '' })

async function supprimer() {
  envoi.value = true
  refus.value = ''
  try {
    const ids = props.doctorants.map(d => d.id)
    const reponse = await api<{ message: string, supprimes?: number, gardes?: string[] }>(
      ids.length === 1 ? `/api/doctorants/${ids[0]}` : '/api/doctorants/supprimer',
      ids.length === 1 ? { method: 'DELETE' } : { method: 'POST', body: { ids } },
    )
    if (reponse.gardes?.length) toast.warning(reponse.message, { duration: 12_000 })
    else toast.success(reponse.message)
    ouvert.value = false
    emit('supprime', reponse.supprimes ?? 1)
  }
  catch (e) {
    refus.value = messageErreur(e)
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
          {{ doctorants.length === 1 ? `Supprimer le dossier de ${doctorants[0]?.nom_complet} ?` : `Supprimer ${doctorants.length} dossiers de doctorant ?` }}
        </AlertDialogTitle>
        <AlertDialogDescription>
          Définitif : le dossier, le compte, les inscriptions, les frais, les pièces jointes et les passages dans les séances sont effacés. Un dossier avec un paiement, un acte ou un PV est gardé.
        </AlertDialogDescription>
      </AlertDialogHeader>
      <ul v-if="doctorants.length > 1" class="max-h-48 overflow-y-auto text-sm text-slate-600">
        <li v-for="d in doctorants" :key="d.id">{{ d.nom_complet }}</li>
      </ul>
      <p v-if="refus" role="alert" class="rounded-md border border-destructive/30 bg-destructive/5 px-3 py-2 text-sm text-destructive">{{ refus }}</p>
      <AlertDialogFooter>
        <AlertDialogCancel :disabled="envoi">{{ refus ? 'Fermer' : 'Annuler' }}</AlertDialogCancel>
        <Button v-if="!refus" variant="destructive" :disabled="envoi" @click="supprimer"><Loader2 v-if="envoi" class="animate-spin" /><Trash2 v-else /> Supprimer</Button>
      </AlertDialogFooter>
    </AlertDialogContent>
  </AlertDialog>
</template>
