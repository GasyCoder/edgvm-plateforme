<script setup lang="ts">
import { ArrowDown, ArrowUp, Check, GripVertical, Loader2 } from '@lucide/vue'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import type { IntervenantPassage, PassageSeance, RoleIntervenant, Seance } from '~/types'

/**
 * Ordre des modérateurs (ou du jury) d'un passage ou des passages cochés : glisser un nom, ou les flèches.
 * Chaque changement est enregistré aussitôt et le programme imprimé suit cet ordre.
 */
const props = defineProps<{ seance: Seance, passages: PassageSeance[], roles: RoleIntervenant[] }>()
const ouvert = defineModel<boolean>('open', { default: false })
const emit = defineEmits<{ enregistre: [seance: Seance] }>()

const api = useApi()
const liste = ref<{ intervenant: IntervenantPassage, nombre: number }[]>([])
const etat = ref<'' | 'envoi' | 'fait'>('')
const glisse = ref<number | null>(null)
const survol = ref<number | null>(null)
const libelle = computed(() => props.seance.est_soutenance ? 'du jury' : 'des modérateurs')

/* Rang moyen de chaque personne dans les passages choisis : l'ordre de départ le plus fidèle */
watch(ouvert, (estOuvert) => {
  if (!estOuvert) return
  const rangs = new Map<number, { intervenant: IntervenantPassage, total: number, nombre: number }>()
  props.passages.forEach(p => p.intervenants.filter(i => props.roles.includes(i.role)).forEach((i, rang) => {
    const actuel = rangs.get(i.id) ?? { intervenant: i, total: 0, nombre: 0 }
    rangs.set(i.id, { intervenant: i, total: actuel.total + rang, nombre: actuel.nombre + 1 })
  }))
  liste.value = [...rangs.values()].sort((a, b) => a.total / a.nombre - b.total / b.nombre).map(({ intervenant, nombre }) => ({ intervenant, nombre }))
  etat.value = ''
})

let minuterie: ReturnType<typeof setTimeout> | undefined
function deplacer(depuis: number, vers: number) {
  if (depuis === vers || vers < 0 || vers >= liste.value.length) return
  const copie = [...liste.value]
  const [element] = copie.splice(depuis, 1)
  copie.splice(vers, 0, element!)
  liste.value = copie
  clearTimeout(minuterie)
  minuterie = setTimeout(enregistrer, 400)
}

async function enregistrer() {
  etat.value = 'envoi'
  try {
    const reponse = await api<{ data: Seance }>(`/api/seances/${props.seance.id}/ordre-intervenants`, {
      method: 'POST',
      body: { passages: props.passages.map(p => p.id), membres: liste.value.map(l => l.intervenant.id) },
    })
    emit('enregistre', reponse.data)
    etat.value = 'fait'
  }
  catch (e) {
    etat.value = ''
    toast.error(messageErreur(e))
  }
}

function deposer(index: number) {
  if (glisse.value !== null) deplacer(glisse.value, index)
  glisse.value = null
  survol.value = null
}
</script>

<template>
  <Dialog v-model:open="ouvert">
    <DialogContent class="max-h-[92dvh] overflow-y-auto sm:max-w-lg">
      <DialogHeader>
        <DialogTitle>Ordre {{ libelle }}</DialogTitle>
        <DialogDescription>
          {{ passages.length > 1 ? `Sur les ${passages.length} passages cochés.` : `Passage de ${passages[0]?.doctorant.nom_complet ?? ''}.` }}
          Glissez un nom ou utilisez les flèches : le premier de la liste est imprimé en premier.
        </DialogDescription>
      </DialogHeader>

      <ol class="grid gap-1.5">
        <li
          v-for="({ intervenant, nombre }, index) in liste"
          :key="intervenant.id"
          draggable="true"
          class="flex items-center gap-2 rounded-md border bg-white px-2 py-1.5 text-sm transition-colors"
          :class="[survol === index && glisse !== index ? 'border-brand-600 bg-brand-50' : 'border-gray-200', glisse === index ? 'opacity-50' : '']"
          @dragstart="glisse = index"
          @dragover.prevent="survol = index"
          @dragleave="survol = survol === index ? null : survol"
          @drop.prevent="deposer(index)"
          @dragend="glisse = null; survol = null"
        >
          <GripVertical class="size-4 flex-none cursor-grab text-slate-400" aria-hidden="true" />
          <span class="w-5 flex-none text-center font-semibold tabular-nums text-slate-400">{{ index + 1 }}</span>
          <span class="min-w-0 flex-1">
            <span class="block truncate font-medium text-slate-700" :title="intervenant.nom_avec_titre">{{ intervenant.nom_avec_titre }}</span>
            <span v-if="passages.length > 1 && nombre < passages.length" class="block text-xs text-slate-400">Sur {{ nombre }} des {{ passages.length }} passages</span>
          </span>
          <Button variant="ghost" size="icon-sm" class="text-slate-500" :disabled="index === 0" :aria-label="`Monter ${intervenant.nom_avec_titre}`" @click="deplacer(index, index - 1)"><ArrowUp /></Button>
          <Button variant="ghost" size="icon-sm" class="text-slate-500" :disabled="index === liste.length - 1" :aria-label="`Descendre ${intervenant.nom_avec_titre}`" @click="deplacer(index, index + 1)"><ArrowDown /></Button>
        </li>
      </ol>

      <DialogFooter class="items-center gap-2 sm:justify-between">
        <p class="flex items-center gap-1.5 text-sm text-slate-500" aria-live="polite">
          <template v-if="etat === 'envoi'"><Loader2 class="size-4 animate-spin" /> Enregistrement...</template>
          <template v-else-if="etat === 'fait'"><Check class="size-4 text-brand-700" /> Enregistré, le programme suit cet ordre.</template>
        </p>
        <Button variant="outline" @click="ouvert = false">Fermer</Button>
      </DialogFooter>
    </DialogContent>
  </Dialog>
</template>
