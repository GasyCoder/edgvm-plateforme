<script setup lang="ts">
import { Loader2 } from '@lucide/vue'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'

/** Même équipe, fonction ou grade pour plusieurs membres d'équipe : ce qui n'est pas choisi ne change pas. */
const props = defineProps<{ ids: number[] }>()
const ouvert = defineModel<boolean>('open', { default: false })
const emit = defineEmits<{ enregistre: [] }>()

const api = useApi()
const { equipes } = useReferentiels()
const INCHANGE = 'inchange'
const AUCUNE = 'aucune'
const formulaire = reactive({ equipe: INCHANGE, fonction: INCHANGE, titre: '' })
const erreurs = ref<Record<string, string>>({})
const envoi = ref(false)
watch(ouvert, (estOuvert) => {
  if (!estOuvert) return
  Object.assign(formulaire, { equipe: INCHANGE, fonction: INCHANGE, titre: '' })
  erreurs.value = {}
})

const modifications = computed(() => ({
  ...(formulaire.equipe !== INCHANGE ? { equipe_accueil_id: formulaire.equipe === AUCUNE ? null : Number(formulaire.equipe) } : {}),
  ...(formulaire.fonction !== INCHANGE ? { fonction: formulaire.fonction } : {}),
  ...(formulaire.titre.trim() ? { titre: formulaire.titre.trim() } : {}),
}))
const rien = computed(() => !Object.keys(modifications.value).length)

async function enregistrer() {
  if (rien.value) return
  envoi.value = true
  erreurs.value = {}
  try {
    const { message } = await api<{ message: string }>('/api/membres-equipe/modifier-lot', { method: 'POST', body: { ids: props.ids, ...modifications.value } })
    toast.success(message)
    ouvert.value = false
    emit('enregistre')
  }
  catch (e) {
    erreurs.value = erreursDeValidation(e)
    if (!['equipe_accueil_id', 'fonction', 'titre'].some(champ => erreurs.value[champ])) toast.error(messageErreur(e))
  }
  finally {
    envoi.value = false
  }
}
</script>

<template>
  <Dialog v-model:open="ouvert">
    <DialogContent class="max-h-[90dvh] overflow-y-auto sm:max-w-md">
      <DialogHeader>
        <DialogTitle>Modifier {{ ids.length }} personne{{ ids.length > 1 ? 's' : '' }}</DialogTitle>
        <DialogDescription>Seul ce que vous choisissez ici change, pour toute la sélection.</DialogDescription>
      </DialogHeader>
      <form id="form-membres-lot" class="grid gap-5" novalidate @submit.prevent="enregistrer">
        <ChampFormulaire libelle="Équipe d'accueil" pour="lot-equipe" :erreur="erreurs.equipe_accueil_id">
          <Select v-model="formulaire.equipe">
            <SelectTrigger id="lot-equipe" class="w-full"><SelectValue /></SelectTrigger>
            <SelectContent>
              <SelectItem :value="INCHANGE">Ne pas changer</SelectItem>
              <SelectItem v-for="e in equipes" :key="e.id" :value="String(e.id)">{{ e.sigle }}</SelectItem>
              <SelectItem :value="AUCUNE">Aucune (personne extérieure)</SelectItem>
            </SelectContent>
          </Select>
        </ChampFormulaire>
        <ChampFormulaire libelle="Fonction" pour="lot-fonction" :erreur="erreurs.fonction" aide="Le responsable d'une équipe se choisit sur sa propre fiche.">
          <Select v-model="formulaire.fonction">
            <SelectTrigger id="lot-fonction" class="w-full"><SelectValue /></SelectTrigger>
            <SelectContent>
              <SelectItem :value="INCHANGE">Ne pas changer</SelectItem>
              <SelectItem value="encadrant">Encadrant</SelectItem>
              <SelectItem value="membre">Membre</SelectItem>
            </SelectContent>
          </Select>
        </ChampFormulaire>
        <ChampFormulaire libelle="Grade" pour="lot-titre" :erreur="erreurs.titre">
          <Input id="lot-titre" v-model="formulaire.titre" placeholder="Ne pas changer" list="titres-lot" maxlength="120" />
          <datalist id="titres-lot">
            <option value="Pr" /><option value="Dr" /><option value="Dr HDR" /><option value="Professeur Titulaire" /><option value="Maître de conférences" />
          </datalist>
        </ChampFormulaire>
      </form>
      <DialogFooter>
        <Button variant="outline" @click="ouvert = false">Annuler</Button>
        <Button type="submit" form="form-membres-lot" :disabled="envoi || rien"><Loader2 v-if="envoi" class="animate-spin" /> Enregistrer</Button>
      </DialogFooter>
    </DialogContent>
  </Dialog>
</template>
