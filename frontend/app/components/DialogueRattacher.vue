<script setup lang="ts">
import { Link2, Loader2, Search, TriangleAlert } from '@lucide/vue'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import type { Anomalie, Doctorant, Pagine } from '~/types'

/**
 * Rattache une ligne de fichier introuvable à un dossier existant : les informations de la ligne
 * (matricule, lieu de naissance, thèse, encadrants) complètent le dossier choisi.
 */
const props = defineProps<{ anomalie: Anomalie }>()
const emit = defineEmits<{ close: [], rattache: [] }>()

const api = useApi()
const recherche = ref(String(props.anomalie.details.valeurs?.nom ?? props.anomalie.details.libelle ?? ''))
const resultats = ref<Doctorant[]>([])
const chargement = ref(false)
const choisi = ref<string>('')
const erreur = ref('')
const envoi = ref(false)

let minuteur: ReturnType<typeof setTimeout> | undefined
async function chercher() {
  chargement.value = true
  try {
    const reponse = await api<Pagine<Doctorant>>('/api/doctorants', { query: { recherche: recherche.value, par_page: 10 } })
    resultats.value = reponse.data
  }
  catch (e) {
    erreur.value = messageErreur(e)
  }
  finally {
    chargement.value = false
  }
}
watch(recherche, () => {
  clearTimeout(minuteur)
  minuteur = setTimeout(chercher, 300)
})
onMounted(chercher)
onBeforeUnmount(() => clearTimeout(minuteur))

const valeurs = computed(() => Object.entries(props.anomalie.details.valeurs ?? {}).filter(([, v]) => v))

async function rattacher() {
  envoi.value = true
  erreur.value = ''
  try {
    await api(`/api/anomalies/${props.anomalie.id}/choisir`, { method: 'POST', body: { valeur: choisi.value } })
    toast.success('Ligne rattachée au dossier.')
    emit('rattache')
    emit('close')
  }
  catch (e) {
    erreur.value = erreursDeValidation(e).valeur ?? messageErreur(e)
  }
  finally {
    envoi.value = false
  }
}
</script>

<template>
  <Dialog :open="true" @update:open="ouvert => { if (!ouvert) emit('close') }">
    <DialogContent class="max-h-[92dvh] overflow-y-auto sm:max-w-2xl">
      <DialogHeader>
        <DialogTitle>Rattacher à un dossier</DialogTitle>
        <DialogDescription>
          Ligne {{ anomalie.details.ligne }} de {{ anomalie.details.fichier_nom }}. Choisissez le dossier de cette personne : ses informations le compléteront.
        </DialogDescription>
      </DialogHeader>

      <dl v-if="valeurs.length" class="grid gap-x-4 gap-y-1 rounded-md bg-gray-50 p-3 text-sm sm:grid-cols-[10rem_1fr]">
        <template v-for="[champ, valeur] in valeurs" :key="champ">
          <dt class="text-slate-400">{{ libelleChamp(champ) }}</dt>
          <dd class="break-words text-slate-700">{{ valeur }}</dd>
        </template>
      </dl>

      <div class="relative">
        <Search class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" />
        <Input v-model="recherche" placeholder="Nom, matricule ou e-mail" class="pl-9" aria-label="Rechercher un dossier" />
      </div>

      <div class="max-h-72 overflow-y-auto rounded-md border">
        <div v-if="chargement && !resultats.length" class="flex justify-center py-6"><Loader2 class="size-5 animate-spin text-slate-400" /></div>
        <p v-else-if="!resultats.length" class="px-4 py-6 text-center text-sm text-slate-400">Aucun dossier trouvé.</p>
        <label
          v-for="d in resultats" :key="d.id"
          class="flex cursor-pointer items-start gap-3 border-b px-4 py-2.5 text-sm last:border-b-0 hover:bg-gray-50"
          :class="choisi === d.id ? 'bg-brand-50' : ''"
        >
          <input v-model="choisi" type="radio" name="dossier" :value="d.id" class="mt-1 accent-brand-600">
          <span class="min-w-0">
            <span class="block font-medium text-slate-700">{{ d.nom_complet }}</span>
            <span class="block truncate text-xs text-slate-400">{{ d.matricule }}<template v-if="d.email"> · {{ d.email }}</template></span>
          </span>
        </label>
      </div>

      <p v-if="erreur" class="flex gap-2 rounded-md bg-red-50 p-3 text-sm text-destructive"><TriangleAlert class="size-4 flex-none" />{{ erreur }}</p>

      <DialogFooter>
        <Button variant="outline" @click="emit('close')">Annuler</Button>
        <Button :disabled="envoi || !choisi" @click="rattacher">
          <Loader2 v-if="envoi" class="animate-spin" /><Link2 v-else /> Rattacher
        </Button>
      </DialogFooter>
    </DialogContent>
  </Dialog>
</template>
