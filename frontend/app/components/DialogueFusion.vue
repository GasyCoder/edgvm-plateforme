<script setup lang="ts">
import { Combine, Loader2, TriangleAlert } from '@lucide/vue'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import type { Anomalie, ComparaisonFusion } from '~/types'

/**
 * Fusion simple d'un doublon : on choisit le dossier gardé (celui qui a des paiements ou des actes, s'il y en a un),
 * puis, pour chaque champ qui diffère, la valeur à garder. L'autre dossier et son compte sont supprimés.
 */
const props = defineProps<{ anomalie: Anomalie }>()
const emit = defineEmits<{ close: [], fusionne: [] }>()

const api = useApi()
const route = useRoute()
const { rafraichir } = useAnomalies()
const comparaison = ref<ComparaisonFusion | null>(null)
const erreur = ref('')
const envoi = ref(false)
const garder = ref('')
/* champ => côté retenu (« a » ou « b ») */
const choix = reactive<Record<string, 'a' | 'b'>>({})

onMounted(async () => {
  try {
    const reponse = await api<{ data: ComparaisonFusion }>(`/api/anomalies/${props.anomalie.id}/fusion`)
    comparaison.value = reponse.data
    garder.value = reponse.data.gardable[0] ?? ''
  }
  catch (e) {
    erreur.value = messageErreur(e)
  }
})

const cote = computed(() => comparaison.value && garder.value === comparaison.value.b.uuid ? 'b' : 'a')
/* Par défaut, chaque champ prend la valeur du dossier gardé ; une valeur vide de ce côté prend l'autre. */
watch([comparaison, cote], () => {
  for (const ligne of comparaison.value?.champs ?? []) {
    const garde = cote.value
    const autre = garde === 'a' ? 'b' : 'a'
    choix[ligne.champ] = ligne[garde] === null && ligne[autre] !== null ? autre : garde
  }
}, { immediate: true })

const absorbe = computed(() => comparaison.value ? (cote.value === 'a' ? comparaison.value.b : comparaison.value.a) : null)
const absorbeConnecte = computed(() => !!absorbe.value && !!comparaison.value?.connexion[absorbe.value.uuid])

async function fusionner() {
  if (!comparaison.value) return
  envoi.value = true
  erreur.value = ''
  try {
    await api(`/api/anomalies/${props.anomalie.id}/fusionner`, {
      method: 'POST',
      body: {
        garder: garder.value,
        choix: Object.fromEntries(Object.entries(choix).map(([champ, c]) => [champ, c === cote.value ? 'garde' : 'absorbe'])),
      },
    })
    toast.success('Dossiers fusionnés.')
    /* La fiche ouverte était celle du dossier absorbé : on passe au dossier gardé. */
    if (absorbe.value && route.path.startsWith(`/doctorants/${absorbe.value.uuid}`)) {
      emit('close')
      rafraichir()
      await navigateTo(`/doctorants/${garder.value}`, { replace: true })
      return
    }
    emit('fusionne')
    emit('close')
  }
  catch (e) {
    erreur.value = erreursDeValidation(e).garder ?? messageErreur(e)
  }
  finally {
    envoi.value = false
  }
}
</script>

<template>
  <Dialog :open="true" @update:open="ouvert => { if (!ouvert) emit('close') }">
    <DialogContent class="max-h-[92dvh] overflow-y-auto sm:max-w-5xl">
      <DialogHeader>
        <DialogTitle>Comparer et fusionner</DialogTitle>
        <DialogDescription>
          Choisissez le dossier à garder, puis la bonne valeur pour chaque information qui diffère. Inscriptions, passages, PV et pièces jointes passent au dossier gardé.
        </DialogDescription>
      </DialogHeader>

      <div v-if="!comparaison && !erreur" class="flex justify-center py-10"><Loader2 class="size-6 animate-spin text-slate-400" /></div>

      <template v-else-if="comparaison">
        <p v-if="comparaison.refus" class="flex gap-2 rounded-md border border-red-200 bg-red-50 p-3 text-sm text-destructive">
          <TriangleAlert class="size-4 flex-none" />{{ comparaison.refus }}
        </p>

        <div class="divide-y rounded-md border text-sm">
          <div class="grid gap-2 bg-gray-50 px-4 py-3 sm:grid-cols-[10rem_1fr_1fr] sm:gap-4">
            <p class="text-slate-400">Dossier</p>
            <label
              v-for="d in [comparaison.a, comparaison.b]" :key="d.uuid"
              class="flex items-start gap-2" :class="comparaison.gardable.includes(d.uuid) ? 'cursor-pointer' : 'cursor-not-allowed opacity-60'"
            >
              <input
                v-model="garder" type="radio" name="garder" :value="d.uuid" class="mt-1 accent-brand-600"
                :disabled="!comparaison.gardable.includes(d.uuid) || !!comparaison.refus"
              >
              <span class="min-w-0">
                <span class="block font-semibold text-slate-700">{{ d.libelle }}</span>
                <span class="block text-xs text-slate-400">
                  {{ d.matricule }} · {{ garder === d.uuid ? 'dossier gardé' : comparaison.gardable.includes(d.uuid) ? 'sera absorbé' : 'a des paiements ou des actes : à garder' }}
                </span>
              </span>
            </label>
          </div>
          <div v-for="ligne in comparaison.champs" :key="ligne.champ" class="grid gap-2 px-4 py-2.5 sm:grid-cols-[10rem_1fr_1fr] sm:gap-4">
            <p class="text-slate-500">{{ ligne.libelle }}</p>
            <label v-for="c in (['a', 'b'] as const)" :key="c" class="flex cursor-pointer items-start gap-2">
              <input v-model="choix[ligne.champ]" type="radio" :name="`champ-${ligne.champ}`" :value="c" class="mt-1 accent-brand-600" :disabled="!!comparaison.refus">
              <span class="min-w-0 break-words" :class="ligne[c] === null ? 'italic text-slate-400' : 'text-slate-700'">{{ ligne[c] ?? 'vide' }}</span>
            </label>
          </div>
          <p v-if="!comparaison.champs.length" class="px-4 py-4 text-center text-slate-400">Les deux dossiers ont les mêmes informations.</p>
        </div>

        <p v-if="absorbeConnecte && !comparaison.refus" class="flex gap-2 rounded-md border border-sun-300 bg-sun-50 p-3 text-sm text-sun-700">
          <TriangleAlert class="size-4 flex-none" />
          Le compte de {{ absorbe?.libelle }} s'est déjà connecté : il sera supprimé. La personne se connectera avec l'e-mail retenu ci-dessus.
        </p>
      </template>

      <p v-if="erreur" class="flex gap-2 rounded-md bg-red-50 p-3 text-sm text-destructive"><TriangleAlert class="size-4 flex-none" />{{ erreur }}</p>

      <DialogFooter>
        <Button variant="outline" @click="emit('close')">Annuler</Button>
        <Button v-if="comparaison && !comparaison.refus" :disabled="envoi || !garder" @click="fusionner">
          <Loader2 v-if="envoi" class="animate-spin" /><Combine v-else /> Fusionner
        </Button>
      </DialogFooter>
    </DialogContent>
  </Dialog>
</template>
