<script setup lang="ts">
import { Loader2, Paperclip, PencilLine, Send } from '@lucide/vue'
import { toast } from 'vue-sonner'
import { AlertDialog, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from '@/components/ui/alert-dialog'
import { Button } from '@/components/ui/button'
import type { DeclarationVersement } from '~/types'

/** Versements envoyés à la scolarité : en cours de vérification (annulables) ou refusés (à corriger). */
defineProps<{ declarations: DeclarationVersement[] }>()
const emit = defineEmits<{ change: [], corriger: [declaration: DeclarationVersement] }>()
const api = useApi()

const aAnnuler = ref<DeclarationVersement | null>(null)
const occupe = ref(false)
async function annuler() {
  if (!aAnnuler.value) return
  occupe.value = true
  try {
    await api(`/api/declarations-versements/${aAnnuler.value.id}/annuler`, { method: 'POST' })
    toast.success('Envoi annulé.')
  }
  catch (e) {
    toast.error(erreursDeValidation(e).declaration ?? messageErreur(e))
  }
  finally {
    aAnnuler.value = null
    occupe.value = false
    emit('change')
  }
}
</script>

<template>
  <section aria-labelledby="titre-envoyes">
    <h2 id="titre-envoyes" class="titre-section"><Send aria-hidden="true" />Envoyés à la scolarité</h2>
    <ul class="carte-app divide-y divide-gray-200 overflow-hidden">
      <li v-for="d in declarations" :key="d.id" class="bord-gauche px-4 py-3.5" :class="d.statut === 'refusee' ? 'etat-alerte' : 'etat-attention'">
        <div class="flex flex-wrap items-start justify-between gap-x-3 gap-y-1.5">
          <div class="min-w-0">
            <p class="text-base font-semibold tabular-nums text-slate-800">{{ formaterMontant(d.montant) }}</p>
            <p class="mt-0.5 text-[0.9rem] leading-snug text-slate-800">{{ d.objet }}</p>
          </div>
          <span class="flex-none rounded-full px-2.5 py-0.5 text-xs font-medium" :class="classeStatutVersement(d.statut)">{{ d.statut_libelle }}</span>
        </div>
        <p class="mt-1 text-[0.85rem] leading-snug text-slate-600">{{ [d.numero_recu ? `Reçu n° ${d.numero_recu}` : d.mode_libelle, `réf. ${d.reference}`, `versé le ${formaterDate(d.date_versement)}`].join(', ') }}</p>
        <p v-if="d.motif_refus" class="mt-1 text-[0.85rem] font-medium leading-snug text-destructive">Motif : {{ d.motif_refus }}</p>
        <div class="mt-2 flex flex-wrap items-center gap-2">
          <Button v-if="d.statut === 'refusee'" size="sm" @click="emit('corriger', d)"><PencilLine /> Corriger et renvoyer</Button>
          <Button variant="outline" size="sm" as-child><a :href="d.justificatif.url" target="_blank" rel="noopener"><Paperclip /> Voir le reçu</a></Button>
          <Button v-if="d.statut === 'en_attente'" variant="ghost" size="sm" class="text-destructive hover:bg-red-50 hover:text-destructive" @click="aAnnuler = d">Annuler l'envoi</Button>
        </div>
      </li>
    </ul>

    <AlertDialog :open="!!aAnnuler" @update:open="o => { if (!o && !occupe) aAnnuler = null }">
      <AlertDialogContent>
        <AlertDialogHeader>
          <AlertDialogTitle>Annuler cet envoi ?</AlertDialogTitle>
          <AlertDialogDescription>Le versement de {{ formaterMontant(aAnnuler?.montant) }} ne sera pas vérifié. Vous pourrez renvoyer votre reçu plus tard.</AlertDialogDescription>
        </AlertDialogHeader>
        <AlertDialogFooter>
          <AlertDialogCancel>Garder l'envoi</AlertDialogCancel>
          <Button variant="destructive" :disabled="occupe" @click="annuler"><Loader2 v-if="occupe" class="animate-spin" /> Annuler l'envoi</Button>
        </AlertDialogFooter>
      </AlertDialogContent>
    </AlertDialog>
  </section>
</template>
