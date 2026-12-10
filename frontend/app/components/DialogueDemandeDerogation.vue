<script setup lang="ts">
import { FileUp, Loader2 } from '@lucide/vue'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import type { Inscription } from '~/types'

/**
 * Lettre de demande et période d'une dérogation déjà enregistrée (jointe plus tard, ou remplacée).
 * L'ancienne lettre reste dans les pièces jointes du doctorant.
 */
const props = defineProps<{ inscription: Inscription | null }>()
const emit = defineEmits<{ enregistre: [] }>()
const ouvert = defineModel<boolean>('open', { default: false })

const DUREES = [3, 6, 9, 12]
const api = useApi()
const duree = ref<number | null>(null)
const fichier = ref<File | null>(null)
const champFichier = ref<HTMLInputElement | null>(null)
const erreurs = ref<Record<string, string>>({})
const occupe = ref(false)

watch(ouvert, (valeur) => {
  if (!valeur) return
  duree.value = props.inscription?.duree_derogation_mois ?? null
  fichier.value = null
  erreurs.value = {}
})

function choisirFichier(evenement: Event) {
  const champ = evenement.target as HTMLInputElement
  fichier.value = champ.files?.[0] ?? null
  champ.value = ''
  delete erreurs.value.demande
}

async function enregistrer() {
  if (!props.inscription) return
  const donnees = new FormData()
  if (fichier.value) donnees.append('demande', fichier.value)
  if (duree.value) donnees.append('duree_mois', String(duree.value))

  occupe.value = true
  erreurs.value = {}
  try {
    await api(`/api/inscriptions/${props.inscription.id}/demande-derogation`, { method: 'POST', body: donnees })
    toast.success(fichier.value ? 'Lettre de demande jointe.' : 'Période enregistrée.')
    emit('enregistre')
    ouvert.value = false
  }
  catch (e) {
    erreurs.value = erreursDeValidation(e)
    if (erreurs.value.inscription) toast.error(erreurs.value.inscription)
    else if (!Object.keys(erreurs.value).length) toast.error(messageErreur(e))
  }
  finally {
    occupe.value = false
  }
}
</script>

<template>
  <Dialog v-model:open="ouvert">
    <DialogContent class="gap-4 sm:max-w-md">
      <DialogHeader>
        <DialogTitle>Demande de dérogation</DialogTitle>
        <DialogDescription>
          {{ inscription?.annee?.libelle }}.
          <template v-if="inscription?.demande_derogation">Une nouvelle lettre remplace l'actuelle, qui reste dans les pièces jointes.</template>
          <template v-else>Joignez la lettre du doctorant et indiquez la période.</template>
        </DialogDescription>
      </DialogHeader>

      <form id="form-demande-derogation" class="grid gap-4" @submit.prevent="enregistrer">
        <div class="grid gap-1.5">
          <span class="text-sm font-medium">Lettre de demande</span>
          <div class="flex flex-wrap items-center gap-3">
            <input ref="champFichier" type="file" accept=".pdf,.jpg,.jpeg,.png" class="sr-only" @change="choisirFichier">
            <Button type="button" variant="outline" size="sm" @click="champFichier?.click()">
              <FileUp /> {{ fichier ? 'Changer' : inscription?.demande_derogation ? 'Remplacer la lettre' : 'Joindre la lettre' }}
            </Button>
            <span v-if="fichier" class="min-w-0 flex-1 truncate text-sm text-slate-600">{{ fichier.name }}</span>
            <span v-else class="text-xs text-muted-foreground">PDF, JPG ou PNG, 10 Mo au plus.</span>
          </div>
          <p v-if="erreurs.demande" class="text-sm text-destructive">{{ erreurs.demande }}</p>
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
              @click="duree = mois; delete erreurs.duree_mois; delete erreurs.demande"
            >
              {{ mois }} mois
            </Button>
          </div>
          <p v-if="erreurs.duree_mois" class="text-sm text-destructive">{{ erreurs.duree_mois }}</p>
        </fieldset>
      </form>

      <DialogFooter>
        <Button variant="outline" @click="ouvert = false">Annuler</Button>
        <Button type="submit" form="form-demande-derogation" :disabled="occupe"><Loader2 v-if="occupe" class="animate-spin" /> Enregistrer</Button>
      </DialogFooter>
    </DialogContent>
  </Dialog>
</template>
