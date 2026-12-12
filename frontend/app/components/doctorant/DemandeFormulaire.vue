<script setup lang="ts">
import { Download, FileDown, Loader2, Minus, Plus, Stamp } from '@lucide/vue'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Textarea } from '@/components/ui/textarea'
import type { DocumentDemandable } from '~/types'

/**
 * Demander un document : version électronique ou original papier avec cachet.
 * Un document déjà délivré se télécharge tout de suite ; seul son original papier se demande.
 */
const emit = defineEmits<{ envoyee: [] }>()
const api = useApi()

const AUTRE = 'autre'
const ouvert = ref(false)
const occupe = ref(false)
const catalogue = ref<DocumentDemandable[]>([])
const choix = ref<string>('')
const formulaire = reactive({ libelle_libre: '', format: 'pdf' as 'pdf' | 'papier', exemplaires: 1, message: '' })
const erreurs = ref<Record<string, string>>({})

const modele = computed(() => catalogue.value.find(m => String(m.id) === choix.value) ?? null)
const estAutre = computed(() => choix.value === AUTRE)
/* Déjà délivré : la version électronique est disponible tout de suite ; seul l'original papier se demande */
const dejaDisponible = computed(() => modele.value?.acte ?? null)
watch([choix, dejaDisponible], () => {
  if (estAutre.value || dejaDisponible.value) formulaire.format = 'papier'
})

async function ouvrir() {
  Object.assign(formulaire, { libelle_libre: '', format: 'pdf', exemplaires: 1, message: '' })
  choix.value = ''
  erreurs.value = {}
  ouvert.value = true
  try {
    catalogue.value = (await api<{ data: DocumentDemandable[] }>('/api/demandes-documents/catalogue')).data
  }
  catch (e) {
    toast.error(messageErreur(e))
  }
}

async function envoyer() {
  occupe.value = true
  erreurs.value = {}
  try {
    await api('/api/demandes-documents', {
      method: 'POST',
      body: {
        modele_acte_id: estAutre.value ? null : Number(choix.value) || null,
        libelle_libre: estAutre.value ? formulaire.libelle_libre : null,
        format: formulaire.format,
        exemplaires: formulaire.format === 'papier' ? formulaire.exemplaires : 1,
        message: formulaire.message.trim() || null,
      },
    })
    toast.success('Demande envoyée à la scolarité.', { description: 'Vous serez prévenu dans la cloche et par e-mail.' })
    ouvert.value = false
    emit('envoyee')
  }
  catch (e) {
    erreurs.value = erreursDeValidation(e)
    if (!Object.keys(erreurs.value).length) toast.error(messageErreur(e))
  }
  finally {
    occupe.value = false
  }
}

const VERSIONS = [
  { valeur: 'pdf', icone: FileDown, titre: 'PDF', detail: 'Avec QR code, même valeur que l\'original' },
  { valeur: 'papier', icone: Stamp, titre: 'Original papier', detail: 'Avec cachet, à retirer à la scolarité' },
] as const
const indisponible = (version: 'pdf' | 'papier') => version === 'pdf' && (estAutre.value || !!dejaDisponible.value)
const MAXIMUM = 5
const compter = (pas: number) => { formulaire.exemplaires = Math.min(MAXIMUM, Math.max(1, formulaire.exemplaires + pas)) }

defineExpose({ ouvrir })
</script>

<template>
  <Dialog v-model:open="ouvert">
    <DialogContent class="gap-0 sm:max-w-lg">
      <DialogHeader class="border-b border-gray-200 pb-4 text-start">
        <DialogTitle>Demander un document</DialogTitle>
        <DialogDescription>Vous serez prévenu dans la cloche et par e-mail.</DialogDescription>
      </DialogHeader>

      <form id="form-demande-document" class="divide-y divide-gray-200" @submit.prevent="envoyer">
        <div class="grid gap-3 py-4">
          <div class="grid gap-1.5">
            <span id="choix-document" class="text-sm font-medium text-slate-700">Document</span>
            <Select v-model="choix">
              <SelectTrigger class="w-full" aria-labelledby="choix-document"><SelectValue placeholder="Choisissez un document" /></SelectTrigger>
              <SelectContent>
                <SelectItem v-for="m in catalogue" :key="m.id" :value="String(m.id)">{{ m.nom }}</SelectItem>
                <SelectItem :value="AUTRE">Autre document</SelectItem>
              </SelectContent>
            </Select>
            <p v-if="erreurs.modele_acte_id" class="text-sm text-destructive">{{ erreurs.modele_acte_id }}</p>
          </div>

          <label v-if="estAutre" class="grid gap-1.5 text-sm font-medium text-slate-700">
            Lequel ?
            <Input v-model="formulaire.libelle_libre" maxlength="190" placeholder="Ex. : relevé des crédits" />
            <span v-if="erreurs.libelle_libre" class="font-normal text-destructive">{{ erreurs.libelle_libre }}</span>
          </label>

          <div v-if="dejaDisponible" class="carte-app bord-gauche etat-positif flex items-center justify-between gap-3 py-2.5 pe-2.5 ps-4 text-sm">
            <span class="min-w-0"><span class="block font-medium text-slate-800">PDF déjà disponible</span><span class="block text-xs tabular-nums text-slate-500">N° {{ dejaDisponible.numero }}</span></span>
            <Button variant="outline" size="sm" as-child><a :href="dejaDisponible.pdf_url" target="_blank" rel="noopener"><Download /> Télécharger</a></Button>
          </div>
        </div>

        <fieldset class="py-4">
          <legend class="float-start mb-2 w-full text-sm font-medium text-slate-700">Version</legend>
          <div class="clear-both grid gap-2.5 sm:grid-cols-2">
            <label
              v-for="v in VERSIONS"
              :key="v.valeur"
              class="flex items-start gap-3 rounded-xl border p-3 transition-colors has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-brand-500"
              :class="[
                formulaire.format === v.valeur ? 'border-brand-700 bg-brand-50' : 'border-gray-300',
                indisponible(v.valeur) ? 'opacity-50' : 'cursor-pointer hover:border-brand-400',
              ]"
            >
              <input v-model="formulaire.format" type="radio" name="version" :value="v.valeur" :disabled="indisponible(v.valeur)" class="sr-only">
              <component :is="v.icone" class="mt-0.5 size-5 flex-none" :class="formulaire.format === v.valeur ? 'text-brand-700' : 'text-slate-400'" :stroke-width="1.9" aria-hidden="true" />
              <span class="min-w-0"><span class="block text-sm font-medium text-slate-800">{{ v.titre }}</span><span class="block text-xs leading-snug text-slate-500">{{ v.detail }}</span></span>
            </label>
          </div>
          <p v-if="erreurs.format" class="mt-2 text-sm text-destructive">{{ erreurs.format }}</p>

          <div v-if="formulaire.format === 'papier'" class="mt-4 flex items-center justify-between gap-3">
            <span id="nombre-exemplaires" class="text-sm font-medium text-slate-700">Nombre d'exemplaires</span>
            <div role="group" aria-labelledby="nombre-exemplaires" class="flex items-center divide-x divide-gray-300 overflow-hidden rounded-full border border-gray-300">
              <button type="button" class="flex size-10 items-center justify-center text-slate-600 hover:bg-gray-50 disabled:opacity-35" aria-label="Un exemplaire de moins" :disabled="formulaire.exemplaires <= 1" @click="compter(-1)"><Minus class="size-4" /></button>
              <output class="w-11 text-center text-sm font-semibold tabular-nums text-slate-800" aria-live="polite">{{ formulaire.exemplaires }}</output>
              <button type="button" class="flex size-10 items-center justify-center text-slate-600 hover:bg-gray-50 disabled:opacity-35" aria-label="Un exemplaire de plus" :disabled="formulaire.exemplaires >= MAXIMUM" @click="compter(1)"><Plus class="size-4" /></button>
            </div>
          </div>
          <p v-if="erreurs.exemplaires" class="mt-2 text-sm text-destructive">{{ erreurs.exemplaires }}</p>
        </fieldset>

        <label class="grid gap-1.5 py-4 text-sm font-medium text-slate-700">
          Message (facultatif)
          <Textarea v-model="formulaire.message" rows="2" maxlength="500" placeholder="Ex. : pour un dossier de bourse" class="font-normal" />
          <span v-if="erreurs.message" class="font-normal text-destructive">{{ erreurs.message }}</span>
        </label>
      </form>

      <DialogFooter class="border-t border-gray-200 pt-4">
        <Button variant="outline" @click="ouvert = false">Annuler</Button>
        <Button type="submit" form="form-demande-document" :disabled="occupe || !choix || (estAutre && !formulaire.libelle_libre.trim())"><Loader2 v-if="occupe" class="animate-spin" /> Envoyer la demande</Button>
      </DialogFooter>
    </DialogContent>
  </Dialog>
</template>
