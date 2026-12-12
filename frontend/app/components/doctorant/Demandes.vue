<script setup lang="ts">
import { Download, Loader2 } from '@lucide/vue'
import { toast } from 'vue-sonner'
import { AlertDialog, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from '@/components/ui/alert-dialog'
import { Button } from '@/components/ui/button'
import type { DemandeDocument, StatutDemande } from '~/types'
import type { Teinte } from '~/components/app/Pastille.vue'

/** Suivi des demandes de documents : celles en cours avec leurs étapes, puis les demandes terminées. */
const props = defineProps<{ demandes: DemandeDocument[] }>()
const emit = defineEmits<{ change: [] }>()
const api = useApi()

const TEINTES: Record<StatutDemande, Teinte> = { en_attente: 'attention', prete: 'positif', delivree: 'positif', remise: 'neutre', refusee: 'alerte', annulee: 'neutre' }
const enCours = computed(() => props.demandes.filter(d => d.statut === 'en_attente' || d.statut === 'prete'))
const terminees = computed(() => props.demandes.filter(d => d.statut !== 'en_attente' && d.statut !== 'prete'))

/* Les demandes terminées s'accumulent : les trois dernières suffisent, le reste à la demande */
const toutes = ref(false)
const termineesVisibles = computed(() => toutes.value ? terminees.value : terminees.value.slice(0, 3))

const version = (d: DemandeDocument) => d.format === 'papier' ? (d.exemplaires > 1 ? `Original papier, ${d.exemplaires} exemplaires` : 'Original papier') : 'PDF'
const etapes = (d: DemandeDocument) => d.format === 'papier'
  ? [{ libelle: 'Envoyée', faite: true }, { libelle: 'Prête', faite: d.statut === 'prete' }, { libelle: 'Retirée', faite: false }]
  : [{ libelle: 'Envoyée', faite: true }, { libelle: 'Délivrée', faite: false }]

const aAnnuler = ref<DemandeDocument | null>(null)
const occupe = ref(false)
async function annuler() {
  if (!aAnnuler.value) return
  occupe.value = true
  try {
    await api(`/api/demandes-documents/${aAnnuler.value.id}/annuler`, { method: 'POST' })
    toast.success('Demande annulée.')
    aAnnuler.value = null
    emit('change')
  }
  catch (e) {
    toast.error(messageErreur(e))
  }
  finally {
    occupe.value = false
  }
}
</script>

<template>
  <div>
    <div v-if="!demandes.length" class="carte-app px-5 py-8 text-center">
      <p class="text-[0.95rem] font-medium text-slate-800">Aucune demande</p>
      <p class="mt-0.5 text-sm text-slate-500">Il vous manque une attestation ? Demandez-la à la scolarité.</p>
    </div>

    <div v-else class="carte-app overflow-hidden">
      <template v-if="enCours.length">
        <h3 class="bandeau-app">En cours</h3>
        <ul class="divide-y divide-gray-200">
          <li v-for="d in enCours" :key="d.id" class="bord-gauche px-4 py-3.5" :class="`etat-${TEINTES[d.statut]}`">
            <div class="flex items-start justify-between gap-3">
              <div class="min-w-0">
                <p class="text-[0.95rem] font-medium leading-snug text-slate-800">{{ d.document }}</p>
                <p class="mt-0.5 text-[0.8rem] text-slate-500">{{ version(d) }}, {{ formaterDate(d.demandee_le) }}</p>
              </div>
              <button v-if="d.statut === 'en_attente'" type="button" class="-me-2 -mt-1 flex-none rounded-full px-2.5 py-1.5 text-[0.8rem] font-medium text-destructive outline-none hover:bg-red-50 focus-visible:ring-2 focus-visible:ring-destructive" :aria-label="`Annuler la demande : ${d.document}`" @click="aAnnuler = d">Annuler</button>
            </div>
            <ol class="mt-3 flex gap-1.5" :aria-label="`Avancement : ${d.statut_libelle}`">
              <li v-for="e in etapes(d)" :key="e.libelle" class="flex-1 border-t-[3px] pt-1 text-xs" :class="e.faite ? 'border-brand-600 font-medium text-brand-800' : 'border-gray-200 text-slate-500'">{{ e.libelle }}</li>
            </ol>
            <p v-if="d.statut === 'prete'" class="mt-2 text-[0.8rem] font-medium text-brand-800">À retirer à la scolarité.</p>
          </li>
        </ul>
      </template>

      <template v-if="terminees.length">
        <h3 class="bandeau-app" :class="enCours.length ? 'border-t border-gray-200' : ''">Terminées</h3>
        <ul class="divide-y divide-gray-200">
          <li v-for="d in termineesVisibles" :key="d.id" class="flex items-center gap-3 px-4 py-3" :class="TEINTES[d.statut] === 'neutre' ? '' : `bord-gauche etat-${TEINTES[d.statut]}`">
            <div class="min-w-0 flex-1">
              <p class="text-[0.95rem] font-medium leading-snug text-slate-800">{{ d.document }}</p>
              <p class="mt-0.5 text-[0.8rem] text-slate-500">{{ version(d) }}, {{ formaterDate(d.demandee_le) }}</p>
              <p v-if="d.statut === 'refusee' && d.motif_refus" class="mt-0.5 text-[0.8rem] text-destructive">Motif : {{ d.motif_refus }}</p>
            </div>
            <span class="flex-none rounded-full px-2.5 py-0.5 text-xs font-medium" :class="classeStatutDemande(d.statut)">{{ d.statut_libelle }}</span>
            <a v-if="d.acte" :href="d.acte.pdf_url" download class="bouton-rond -me-1.5" :aria-label="`Télécharger ${d.document}`" title="Télécharger"><Download class="size-[1.15rem]" aria-hidden="true" /></a>
          </li>
        </ul>
        <button v-if="terminees.length > 3" type="button" class="w-full border-t border-gray-200 py-3 text-sm font-medium text-brand-800 outline-none hover:bg-gray-50 focus-visible:bg-brand-50" @click="toutes = !toutes">{{ toutes ? 'Voir moins' : `Voir les ${terminees.length} demandes terminées` }}</button>
      </template>
    </div>

    <AlertDialog :open="!!aAnnuler" @update:open="o => { if (!o) aAnnuler = null }">
      <AlertDialogContent>
        <AlertDialogHeader>
          <AlertDialogTitle>Annuler cette demande ?</AlertDialogTitle>
          <AlertDialogDescription>« {{ aAnnuler?.document }} » ne sera pas préparé. Vous pourrez refaire une demande plus tard.</AlertDialogDescription>
        </AlertDialogHeader>
        <AlertDialogFooter>
          <AlertDialogCancel>Garder la demande</AlertDialogCancel>
          <Button variant="destructive" :disabled="occupe" @click="annuler"><Loader2 v-if="occupe" class="animate-spin" /> Annuler la demande</Button>
        </AlertDialogFooter>
      </AlertDialogContent>
    </AlertDialog>
  </div>
</template>
