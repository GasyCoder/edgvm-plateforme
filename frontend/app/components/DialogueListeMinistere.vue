<script setup lang="ts">
import { Download } from '@lucide/vue'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Label } from '@/components/ui/label'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'

/**
 * Liste du Ministère d'une année : classeur au format du canevas, une feuille par niveau et par équipe d'accueil.
 */
const ouvert = defineModel<boolean>('open', { default: false })
const { annees, anneeCourante } = useReferentiels()
const anneeChoisie = ref('')

watch(ouvert, (estOuvert) => {
  if (estOuvert) anneeChoisie.value = anneeCourante.value ? String(anneeCourante.value.id) : String(annees.value[0]?.id ?? '')
})

function telecharger() {
  if (!anneeChoisie.value) return
  window.location.href = `/telechargements/liste-ministere.xlsx?annee=${anneeChoisie.value}`
  toast.success('Liste du Ministère en cours de téléchargement.')
  ouvert.value = false
}
</script>

<template>
  <Dialog v-model:open="ouvert">
    <DialogContent class="sm:max-w-md">
      <DialogHeader>
        <DialogTitle>Liste du Ministère</DialogTitle>
        <DialogDescription>
          Classeur Excel au format du canevas : une feuille par niveau et par équipe d'accueil, avec l'en-tête du Ministère (Paramètres > Application).
        </DialogDescription>
      </DialogHeader>
      <div class="grid gap-2">
        <Label for="ministere-annee">Année universitaire</Label>
        <Select v-model="anneeChoisie">
          <SelectTrigger id="ministere-annee" class="w-full"><SelectValue placeholder="Choisir une année" /></SelectTrigger>
          <SelectContent>
            <SelectItem v-for="a in annees" :key="a.id" :value="String(a.id)">{{ a.libelle }}{{ a.est_courante ? ' (en cours)' : '' }}</SelectItem>
          </SelectContent>
        </Select>
      </div>
      <DialogFooter>
        <Button variant="outline" @click="ouvert = false">Annuler</Button>
        <Button :disabled="!anneeChoisie" @click="telecharger"><Download /> Télécharger</Button>
      </DialogFooter>
    </DialogContent>
  </Dialog>
</template>
