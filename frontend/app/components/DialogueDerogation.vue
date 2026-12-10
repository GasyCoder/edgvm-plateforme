<script setup lang="ts">
import { FileUp, Loader2 } from '@lucide/vue'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Label } from '@/components/ui/label'
import { Textarea } from '@/components/ui/textarea'
import type { Inscription } from '~/types'

/**
 * Bascule en dérogation d'un ou plusieurs doctorants (inscription D3 de l'année en cours) :
 * raison et période communes, une demande par doctorant. Les frais déjà dus ne changent pas.
 */
const props = defineProps<{
  doctorants: Array<{ id: string, nom_complet: string, inscription: Inscription }>
  /** Doctorants sélectionnés mais pas concernés (pas en D3, déjà en dérogation, non inscrits) */
  ignores?: number
}>()
const emit = defineEmits<{ basculee: [] }>()
const ouvert = defineModel<boolean>('open', { default: false })

const DUREES = [3, 6, 9, 12]
const api = useApi()
const motif = ref('')
const duree = ref<number | null>(null)
const fichiers = ref<Record<string, File>>({})
const erreurs = ref<Record<string, string>>({})
const occupe = ref(false)

watch(ouvert, (valeur) => {
  if (!valeur) return
  motif.value = ''
  duree.value = null
  fichiers.value = {}
  erreurs.value = {}
})

const manquantes = computed(() => props.doctorants.filter(d => !fichiers.value[d.id]).length)

function choisirFichier(index: number, id: string, evenement: Event) {
  const champ = evenement.target as HTMLInputElement
  const fichier = champ.files?.[0]
  champ.value = ''
  if (!fichier) return
  fichiers.value = { ...fichiers.value, [id]: fichier }
  delete erreurs.value[`lignes.${index}.demande`]
}

function ouvrirChoix(id: string) {
  document.getElementById(`demande-${id}`)?.click()
}

async function basculer() {
  const donnees = new FormData()
  donnees.append('motif', motif.value)
  if (duree.value) donnees.append('duree_mois', String(duree.value))
  props.doctorants.forEach((d, index) => {
    donnees.append(`lignes[${index}][inscription]`, String(d.inscription.id))
    const fichier = fichiers.value[d.id]
    if (fichier) donnees.append(`lignes[${index}][demande]`, fichier)
  })

  occupe.value = true
  erreurs.value = {}
  try {
    const reponse = await api<{ message: string }>('/api/inscriptions/derogations', { method: 'POST', body: donnees })
    toast.success(reponse.message, { description: 'Décision à enregistrer sur chaque fiche.' })
    emit('basculee')
    ouvert.value = false
  }
  catch (e) {
    erreurs.value = erreursDeValidation(e)
    if (!Object.keys(erreurs.value).length) toast.error(messageErreur(e))
  }
  finally {
    occupe.value = false
  }
}
</script>

<template>
  <Dialog v-model:open="ouvert">
    <DialogContent class="max-h-[96dvh] gap-4 overflow-y-auto sm:max-w-lg">
      <DialogHeader>
        <DialogTitle>Passer en dérogation</DialogTitle>
        <DialogDescription>
          <template v-if="doctorants.length === 1">{{ doctorants[0]?.nom_complet }}, D3 {{ doctorants[0]?.inscription.annee?.libelle }}.</template>
          <template v-else>{{ doctorants.length }} doctorants en D3.</template>
          Les frais déjà dus ne changent pas.
        </DialogDescription>
      </DialogHeader>

      <p v-if="ignores" class="rounded-md bg-gray-50 px-3 py-2 text-sm text-slate-600">
        {{ ignores }} doctorant{{ ignores > 1 ? 's' : '' }} de la sélection ignoré{{ ignores > 1 ? 's' : '' }} : pas en D3 cette année, ou déjà en dérogation.
      </p>

      <form id="form-derogation" class="grid gap-4" @submit.prevent="basculer">
        <div class="grid gap-1.5">
          <Label for="motif-derogation">Raison</Label>
          <Textarea id="motif-derogation" v-model="motif" rows="3" maxlength="2000" placeholder="Ex. : retard des analyses de laboratoire" :aria-invalid="!!erreurs.motif" />
          <p v-if="erreurs.motif" class="text-sm text-destructive">{{ erreurs.motif }}</p>
        </div>

        <fieldset class="grid gap-1.5">
          <legend class="mb-1.5 text-sm font-medium">Période</legend>
          <div class="grid grid-cols-4 gap-2">
            <Button
              v-for="mois in DUREES"
              :key="mois"
              type="button"
              size="sm"
              :variant="duree === mois ? 'default' : 'outline'"
              :aria-pressed="duree === mois"
              @click="duree = mois; delete erreurs.duree_mois"
            >
              {{ mois }} mois
            </Button>
          </div>
          <p v-if="erreurs.duree_mois" class="text-sm text-destructive">{{ erreurs.duree_mois }}</p>
        </fieldset>

        <div class="grid gap-1.5">
          <div class="flex items-baseline justify-between gap-3">
            <span class="text-sm font-medium">{{ doctorants.length > 1 ? 'Demande de chaque doctorant' : 'Demande du doctorant' }}</span>
            <span class="text-xs text-muted-foreground">PDF, JPG ou PNG, 10 Mo au plus</span>
          </div>
          <ul class="max-h-72 divide-y overflow-y-auto rounded-md border border-gray-300">
            <li v-for="(d, index) in doctorants" :key="d.id" class="grid gap-1 px-3 py-2">
              <div class="flex items-center gap-3">
                <span class="min-w-0 flex-1 truncate text-sm font-medium text-slate-700">{{ d.nom_complet }}</span>
                <input :id="`demande-${d.id}`" type="file" accept=".pdf,.jpg,.jpeg,.png" class="sr-only" @change="choisirFichier(index, d.id, $event)">
                <Button type="button" variant="outline" size="sm" class="flex-none" :aria-label="`Joindre la demande de ${d.nom_complet}`" @click="ouvrirChoix(d.id)">
                  <FileUp /> {{ fichiers[d.id] ? 'Changer' : 'Joindre' }}
                </Button>
              </div>
              <span v-if="fichiers[d.id]" class="truncate text-xs text-slate-500">{{ fichiers[d.id]?.name }}</span>
              <p v-if="erreurs[`lignes.${index}.inscription`]" class="text-xs text-destructive">{{ erreurs[`lignes.${index}.inscription`] }}</p>
              <p v-if="erreurs[`lignes.${index}.demande`]" class="text-xs text-destructive">{{ erreurs[`lignes.${index}.demande`] }}</p>
            </li>
          </ul>
          <p v-if="erreurs.lignes" class="text-sm text-destructive">{{ erreurs.lignes }}</p>
          <p v-else-if="doctorants.length > 1 && manquantes" class="text-xs text-muted-foreground">{{ manquantes }} demande{{ manquantes > 1 ? 's' : '' }} à joindre.</p>
        </div>
      </form>

      <DialogFooter>
        <Button variant="outline" @click="ouvert = false">Annuler</Button>
        <Button type="submit" form="form-derogation" :disabled="occupe || !doctorants.length"><Loader2 v-if="occupe" class="animate-spin" /> Passer en dérogation</Button>
      </DialogFooter>
    </DialogContent>
  </Dialog>
</template>
