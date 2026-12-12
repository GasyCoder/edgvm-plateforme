<script setup lang="ts">
import { Ban, Check, CircleX, Clock, Download, FilePlus2, Loader2, PackageCheck } from '@lucide/vue'
import type { Component } from 'vue'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Textarea } from '@/components/ui/textarea'
import type { DemandeDocument, DocumentDemandable, StatutDemande } from '~/types'
import type { Teinte } from '~/components/app/Pastille.vue'

/**
 * Espace du doctorant : demander un document (version électronique ou original papier avec cachet) et suivre ses demandes.
 * Un document déjà délivré se télécharge tout de suite, sans demande.
 */
const api = useApi()
const { data: demandes, refresh } = useAsyncData('mes-demandes', () => api<{ data: DemandeDocument[] }>('/api/demandes-documents').then(r => r.data), { lazy: true, default: () => [] as DemandeDocument[] })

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
    refresh()
  }
  catch (e) {
    erreurs.value = erreursDeValidation(e)
    if (!Object.keys(erreurs.value).length) toast.error(messageErreur(e))
  }
  finally {
    occupe.value = false
  }
}

async function annuler(demande: DemandeDocument) {
  try {
    await api(`/api/demandes-documents/${demande.id}/annuler`, { method: 'POST' })
    toast.success('Demande annulée.')
    refresh()
  }
  catch (e) {
    toast.error(messageErreur(e))
  }
}

const ICONES: Record<StatutDemande, Component> = { en_attente: Clock, prete: PackageCheck, delivree: Check, remise: Check, refusee: CircleX, annulee: Ban }
const TEINTES: Record<StatutDemande, Teinte> = { en_attente: 'attention', prete: 'positif', delivree: 'positif', remise: 'neutre', refusee: 'alerte', annulee: 'neutre' }
</script>

<template>
  <div class="grid gap-6">
    <AppGroupe>
      <AppLigne bouton :icone="FilePlus2" titre="Demander un document" detail="Attestation en PDF, ou original papier avec cachet" @click="ouvrir" />
    </AppGroupe>

    <AppGroupe v-if="demandes.length" titre="Mes demandes">
      <div v-for="d in demandes" :key="d.id">
        <AppLigne :href="d.acte?.pdf_url" :icone="ICONES[d.statut]" :teinte="TEINTES[d.statut]">
          <span class="block text-[0.95rem] font-semibold leading-snug text-slate-800">{{ d.document }}</span>
          <span class="mt-0.5 block text-[0.8rem] leading-snug text-slate-500">{{ d.format_libelle }}{{ d.format === 'papier' && d.exemplaires > 1 ? `, ${d.exemplaires} exemplaires` : '' }}, {{ formaterDate(d.demandee_le) }}</span>
          <span class="mt-1.5 flex flex-wrap items-center gap-2">
            <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold" :class="classeStatutDemande(d.statut)">{{ d.statut_libelle }}</span>
            <button v-if="d.statut === 'en_attente'" type="button" class="-my-2 px-2 py-2 text-[0.8rem] font-semibold text-destructive" :aria-label="`Annuler la demande : ${d.document}`" @click="annuler(d)">Annuler</button>
          </span>
          <span v-if="d.statut === 'refusee' && d.motif_refus" class="mt-1 block text-[0.8rem] text-destructive">Motif : {{ d.motif_refus }}</span>
          <span v-if="d.statut === 'prete'" class="mt-1 block text-[0.8rem] text-brand-700">À retirer à la scolarité.</span>
        </AppLigne>
      </div>
    </AppGroupe>

    <Dialog v-model:open="ouvert">
      <DialogContent class="gap-4 sm:max-w-lg">
        <DialogHeader>
          <DialogTitle>Demander un document</DialogTitle>
          <DialogDescription>La scolarité prépare votre document ; vous êtes prévenu dans la cloche et par e-mail.</DialogDescription>
        </DialogHeader>
        <form id="form-demande-document" class="grid gap-4" @submit.prevent="envoyer">
          <div class="grid gap-1.5">
            <span id="choix-document" class="text-sm font-medium">Document</span>
            <Select v-model="choix">
              <SelectTrigger class="w-full" aria-labelledby="choix-document"><SelectValue placeholder="Choisissez un document" /></SelectTrigger>
              <SelectContent>
                <SelectItem v-for="m in catalogue" :key="m.id" :value="String(m.id)">{{ m.nom }}</SelectItem>
                <SelectItem :value="AUTRE">Autre document</SelectItem>
              </SelectContent>
            </Select>
            <p v-if="erreurs.modele_acte_id" class="text-sm text-destructive">{{ erreurs.modele_acte_id }}</p>
          </div>

          <div v-if="dejaDisponible" class="flex flex-wrap items-center justify-between gap-2 rounded-md bg-brand-50 px-3 py-2 text-sm text-brand-800">
            <span>Version électronique déjà disponible (N° {{ dejaDisponible.numero }}).</span>
            <a :href="dejaDisponible.pdf_url" target="_blank" rel="noopener" class="inline-flex items-center gap-1 font-medium underline-offset-2 hover:underline"><Download class="size-4" /> Télécharger</a>
          </div>

          <label v-if="estAutre" class="grid gap-1.5 text-sm font-medium">
            Lequel ?
            <Input v-model="formulaire.libelle_libre" maxlength="190" placeholder="Ex. : relevé des crédits" />
            <span v-if="erreurs.libelle_libre" class="font-normal text-destructive">{{ erreurs.libelle_libre }}</span>
          </label>

          <fieldset class="grid gap-2">
            <legend class="mb-1 text-sm font-medium">Version</legend>
            <label class="flex items-start gap-2 text-sm" :class="estAutre || dejaDisponible ? 'opacity-50' : ''">
              <input v-model="formulaire.format" type="radio" value="pdf" :disabled="estAutre || !!dejaDisponible" class="mt-0.5 accent-brand-700">
              <span><span class="font-medium">Version électronique (PDF)</span><span class="block text-xs text-slate-500">Avec QR code de vérification, même valeur que l'original.</span></span>
            </label>
            <label class="flex items-start gap-2 text-sm">
              <input v-model="formulaire.format" type="radio" value="papier" class="mt-0.5 accent-brand-700">
              <span><span class="font-medium">Original papier avec cachet</span><span class="block text-xs text-slate-500">À retirer à la scolarité quand il est prêt.</span></span>
            </label>
            <p v-if="erreurs.format" class="text-sm text-destructive">{{ erreurs.format }}</p>
          </fieldset>

          <label v-if="formulaire.format === 'papier'" class="grid max-w-40 gap-1.5 text-sm font-medium">
            Exemplaires
            <Input v-model.number="formulaire.exemplaires" type="number" min="1" max="5" inputmode="numeric" />
            <span v-if="erreurs.exemplaires" class="font-normal text-destructive">{{ erreurs.exemplaires }}</span>
          </label>

          <label class="grid gap-1.5 text-sm font-medium">
            Message (facultatif)
            <Textarea v-model="formulaire.message" rows="2" maxlength="500" placeholder="Ex. : pour un dossier de bourse" class="font-normal" />
          </label>
        </form>
        <DialogFooter>
          <Button variant="outline" @click="ouvert = false">Annuler</Button>
          <Button type="submit" form="form-demande-document" :disabled="occupe || !choix"><Loader2 v-if="occupe" class="animate-spin" /> Envoyer la demande</Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  </div>
</template>
