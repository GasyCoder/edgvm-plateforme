<script setup lang="ts">
import { Loader2, Send } from '@lucide/vue'
import { AlertDialog, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from '@/components/ui/alert-dialog'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import type { Seance } from '~/types'

/**
 * Envoyer les convocations d'une séance : les doctorants, chacun avec son programme personnel et le programme complet en PDF. Les modérateurs (ou le jury) seulement
 * si la case est cochée ; ceux qui n'ont pas d'e-mail sont nommés et ne bloquent rien.
 * `choisis` : passages cochés ou celui d'une ligne ; vide, l'envoi porte sur toute la séance.
 */
export type ModeConvocation = 'intelligent' | 'tous' | 'passages'
const props = defineProps<{ seance: Seance, choisis: number[], occupe: boolean }>()
const ouvert = defineModel<boolean>('open', { default: false })
const emit = defineEmits<{ envoyer: [mode: ModeConvocation, passages: number[], intervenants: boolean] }>()

const passages = computed(() => props.seance.passages ?? [])
const jamais = computed(() => passages.value.filter(p => p.convocation === 'jamais').length)
const modifies = computed(() => passages.value.filter(p => p.convocation === 'modifiee').length)
const aEnvoyer = computed(() => jamais.value + modifies.value)

const mode = ref<ModeConvocation>('intelligent')
const concernes = computed(() => mode.value === 'passages'
  ? passages.value.filter(p => props.choisis.includes(p.id))
  : mode.value === 'intelligent' ? passages.value.filter(p => p.convocation !== 'a_jour') : passages.value)

const qui = computed(() => !props.seance.pour_candidats ? 'doctorant' : passages.value.some(p => p.cas_special) ? 'participant' : 'candidat')
const sansEmail = computed(() => concernes.value.filter(p => !p.doctorant.email).map(p => p.doctorant.nom_complet))

/* Modérateurs ou jury des passages concernés */
const intervenants = computed(() => [...new Map(concernes.value.flatMap(p => p.intervenants).map(i => [i.id, i])).values()])
const joignables = computed(() => intervenants.value.filter(i => i.email).length)
const injoignables = computed(() => intervenants.value.length - joignables.value)
const prevenir = ref(false)
const nomIntervenants = computed(() => props.seance.est_soutenance ? 'le jury' : 'les modérateurs')

watch(ouvert, (vrai) => {
  if (!vrai) return
  mode.value = props.choisis.length ? 'passages' : aEnvoyer.value ? 'intelligent' : 'tous'
  /* Un jury de soutenance se convoque ; ailleurs, seuls les doctorants sont prévenus, sauf demande */
  prevenir.value = props.seance.est_soutenance && joignables.value > 0
})

function envoyer() {
  ouvert.value = false
  emit('envoyer', mode.value, mode.value === 'passages' ? props.choisis : [], prevenir.value && joignables.value > 0)
}
</script>

<template>
  <AlertDialog v-model:open="ouvert">
    <AlertDialogContent class="sm:max-w-lg">
      <AlertDialogHeader>
        <AlertDialogTitle>{{ mode === 'passages' && concernes.length === 1 ? `Convoquer ${concernes[0]!.doctorant.nom_complet}` : 'Envoyer les convocations' }}</AlertDialogTitle>
        <AlertDialogDescription>
          Chaque {{ qui }} reçoit un e-mail avec son horaire, et le retrouve dans la plateforme.
        </AlertDialogDescription>
      </AlertDialogHeader>

      <fieldset v-if="!choisis.length" class="grid gap-2">
        <legend class="sr-only">À qui envoyer</legend>
        <label class="flex cursor-pointer gap-3 rounded-md border p-3 text-sm has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-brand-500" :class="[mode === 'intelligent' ? 'border-brand-500 bg-brand-50' : 'border-gray-300', !aEnvoyer ? 'cursor-not-allowed opacity-60' : '']">
          <input v-model="mode" type="radio" value="intelligent" class="mt-1 accent-brand-700" :disabled="!aEnvoyer">
          <span>
            <span class="block font-semibold text-slate-700">Seulement ce qui reste à envoyer <span class="font-normal text-slate-400">(conseillé)</span></span>
            <span class="text-slate-500">
              <template v-if="aEnvoyer">{{ [jamais ? `${jamais} jamais convoqué(s)` : '', modifies ? `${modifies} modifié(s) depuis l'envoi` : ''].filter(Boolean).join(', ') }}. Les autres ne reçoivent rien en double.</template>
              <template v-else>Tout le monde a déjà une convocation à jour.</template>
            </span>
          </span>
        </label>
        <label class="flex cursor-pointer gap-3 rounded-md border p-3 text-sm has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-brand-500" :class="mode === 'tous' ? 'border-brand-500 bg-brand-50' : 'border-gray-300'">
          <input v-model="mode" type="radio" value="tous" class="mt-1 accent-brand-700">
          <span>
            <span class="block font-semibold text-slate-700">Tous les {{ qui }}s ({{ passages.length }})</span>
            <span class="text-slate-500">Pour un rappel la veille, par exemple.</span>
          </span>
        </label>
      </fieldset>

      <p class="flex items-center gap-2.5 rounded-md bg-gray-50 px-3 py-2.5 text-sm text-slate-700">
        <AppFichier nom="programme.pdf" class="h-8 w-6 flex-none" /> Chacun reçoit deux PDF : son propre programme et le programme complet de la séance.
      </p>

      <div v-if="intervenants.length" class="text-sm">
        <label class="flex gap-3" :class="joignables ? 'cursor-pointer' : 'cursor-not-allowed opacity-60'">
          <Checkbox v-model="prevenir" class="mt-0.5" :disabled="!joignables" />
          <span>
            <span class="block font-medium text-slate-700">Prévenir aussi {{ nomIntervenants }} <span class="font-normal text-slate-400">(facultatif)</span></span>
            <span class="text-slate-500">
              <template v-if="joignables">{{ joignables }} avec une adresse e-mail<template v-if="injoignables">, {{ injoignables }} sans</template>. Chacun reçoit la liste de ses passages.</template>
              <template v-else>Aucune adresse e-mail enregistrée : les {{ qui }}s sont convoqués quand même.</template>
            </span>
          </span>
        </label>
      </div>

      <p v-if="sansEmail.length" class="text-sm text-sun-700">Compte désactivé, pas d'e-mail : {{ sansEmail.slice(0, 4).join(', ') }}{{ sansEmail.length > 4 ? ` et ${sansEmail.length - 4} autre(s)` : '' }}.</p>

      <AlertDialogFooter>
        <AlertDialogCancel>Annuler</AlertDialogCancel>
        <Button :disabled="occupe || !concernes.length" @click="envoyer">
          <Loader2 v-if="occupe" class="animate-spin" /><Send v-else />
          {{ concernes.length > 1 ? `Envoyer (${concernes.length})` : 'Envoyer' }}
        </Button>
      </AlertDialogFooter>
    </AlertDialogContent>
  </AlertDialog>
</template>
