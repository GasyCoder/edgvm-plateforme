<script setup lang="ts">
import { Coffee, Loader2 } from '@lucide/vue'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import type { PassageSeance, Seance } from '~/types'

/**
 * Pause après un passage (« Pause café », « Déjeuner ») : les passages suivants se décalent, et les séances qui suivent
 * celle-ci aussi. Rien ne change si quelqu'un se retrouve pris ailleurs.
 */
const props = defineProps<{ seance: Seance, passage: PassageSeance | null }>()
const ouvert = defineModel<boolean>('open', { default: false })
const emit = defineEmits<{ enregistre: [seance: Seance] }>()

const DUREES = [10, 15, 20, 30, 45, 60, 90, 120]
const NOMS = ['Pause café', 'Déjeuner', 'Pause']

const api = useApi()
const duree = ref<number | ''>(30)
const nom = ref('')
const envoi = ref(false)
const conflits = ref<string[]>([])
const erreur = ref('')

const minutes = (heure: string) => {
  const [h, m] = heure.split(':').map(Number)
  return h! * 60 + m!
}
const heure = (total: number) => `${String(Math.floor(total / 60) % 24).padStart(2, '0')}:${String(total % 60).padStart(2, '0')}`
const passages = computed(() => props.seance.passages ?? [])
const suivants = computed(() => props.passage ? passages.value.filter(p => minutes(p.heure_debut) >= minutes(props.passage!.heure_fin) && p.id !== props.passage!.id) : [])
const suivant = computed(() => suivants.value[0] ?? null)
/* Pause déjà là après ce passage, en plus de l'écart habituel */
const actuelle = computed(() => props.passage && suivant.value ? Math.max(0, minutes(suivant.value.heure_debut) - minutes(props.passage.heure_fin) - props.seance.pause) : 0)
const decalage = computed(() => (Number(duree.value) || 0) - actuelle.value)

watch(ouvert, (estOuvert) => {
  if (!estOuvert || !props.passage) return
  duree.value = actuelle.value || 30
  nom.value = props.seance.pauses?.[props.passage.heure_fin] ?? ''
  conflits.value = []
  erreur.value = ''
})

async function enregistrer(valeur: number) {
  if (!props.passage) return
  envoi.value = true
  conflits.value = []
  erreur.value = ''
  try {
    const reponse = await api<{ data: Seance, message: string }>(`/api/passages/${props.passage.id}/pause`, { method: 'PUT', body: { duree: valeur, libelle: nom.value || null } })
    toast.success(reponse.message)
    ouvert.value = false
    emit('enregistre', reponse.data)
  }
  catch (e) {
    conflits.value = (e as { data?: { conflits?: string[] } }).data?.conflits ?? []
    erreur.value = erreursDeValidation(e).duree ?? ''
    if (!conflits.value.length && !erreur.value) toast.error(messageErreur(e))
  }
  finally {
    envoi.value = false
  }
}
</script>

<template>
  <Dialog v-model:open="ouvert">
    <DialogContent class="max-h-[92dvh] overflow-y-auto sm:max-w-xl">
      <DialogHeader>
        <DialogTitle>{{ actuelle ? 'Modifier la pause' : 'Ajouter une pause' }}</DialogTitle>
        <DialogDescription v-if="passage">Après le passage de {{ passage.doctorant.nom_complet }}, qui finit à {{ passage.heure_fin }}. Tout ce qui suit se décale.</DialogDescription>
      </DialogHeader>

      <div class="grid gap-4">
        <fieldset class="grid gap-2">
          <legend class="mb-1 text-sm font-semibold text-slate-800">Durée</legend>
          <div class="flex flex-wrap gap-1.5">
            <button
              v-for="d in DUREES"
              :key="d"
              type="button"
              class="rounded-md border px-3 py-1.5 text-sm font-medium tabular-nums transition-colors"
              :class="duree === d ? 'border-brand-600 bg-brand-50 text-brand-800' : 'border-gray-200 text-slate-600 hover:bg-gray-50'"
              :aria-pressed="duree === d"
              @click="duree = d"
            >
              {{ d < 60 ? `${d} min` : d % 60 ? `${Math.floor(d / 60)} h ${d % 60}` : `${d / 60} h` }}
            </button>
            <label class="inline-flex items-center gap-1.5 text-sm text-slate-500">
              <Input v-model.number="duree" type="number" min="1" max="240" class="h-9 w-20" aria-label="Durée en minutes" /> min
            </label>
          </div>
          <p v-if="erreur" class="text-sm text-destructive">{{ erreur }}</p>
        </fieldset>

        <fieldset class="grid gap-2">
          <legend class="mb-1 text-sm font-semibold text-slate-800">Nom, imprimé sur le programme</legend>
          <div class="flex flex-wrap gap-1.5">
            <button
              v-for="n in NOMS"
              :key="n"
              type="button"
              class="rounded-md border px-3 py-1.5 text-sm font-medium transition-colors"
              :class="nom === n ? 'border-brand-600 bg-brand-50 text-brand-800' : 'border-gray-200 text-slate-600 hover:bg-gray-50'"
              :aria-pressed="nom === n"
              @click="nom = n"
            >
              {{ n }}
            </button>
          </div>
          <Input v-model="nom" maxlength="60" placeholder="Autre nom (facultatif)" aria-label="Nom de la pause" />
        </fieldset>

        <div v-if="passage && suivant && duree" class="rounded-md border border-gray-200 bg-gray-50 px-3 py-2 text-sm text-slate-700">
          <p class="flex items-center gap-1.5 font-semibold"><Coffee class="size-4 text-slate-500" aria-hidden="true" />{{ nom || 'Pause' }} de {{ passage.heure_fin }} à {{ heure(minutes(passage.heure_fin) + seance.pause + Number(duree)) }}</p>
          <p v-if="decalage">
            {{ suivant.doctorant.nom_complet }} passera à {{ heure(minutes(suivant.heure_debut) + decalage) }} au lieu de {{ suivant.heure_debut }}<template v-if="suivants.length > 1"> ; les {{ suivants.length - 1 }} passages suivants se décalent de {{ Math.abs(decalage) }} min {{ decalage > 0 ? 'plus tard' : 'plus tôt' }}</template>.
          </p>
          <p v-if="decalage && seance.suivante" class="text-slate-500">« {{ seance.suivante.titre }} » se décale aussi.</p>
          <p v-if="passages.some(p => p.convoque_le)" class="text-xs text-slate-500">Aucun e-mail ne part maintenant : les convoqués dont l'heure change seront marqués « À reconvoquer ».</p>
        </div>

        <div v-if="conflits.length" role="alert" class="max-h-40 overflow-y-auto rounded-md border border-destructive/40 bg-red-50 px-3 py-2 text-sm text-destructive">
          <p class="font-semibold">Rien n'a été changé :</p>
          <p v-for="c in conflits" :key="c">{{ c }}</p>
        </div>
      </div>

      <DialogFooter class="gap-2 sm:justify-between">
        <Button v-if="actuelle" variant="ghost" class="text-destructive" :disabled="envoi" @click="enregistrer(0)">Retirer la pause</Button>
        <span v-else />
        <div class="flex flex-col-reverse gap-2 sm:flex-row">
          <Button variant="outline" @click="ouvert = false">Annuler</Button>
          <Button :disabled="envoi || !duree" @click="enregistrer(Number(duree))"><Loader2 v-if="envoi" class="animate-spin" /><Coffee v-else /> {{ actuelle ? 'Enregistrer' : 'Ajouter la pause' }}</Button>
        </div>
      </DialogFooter>
    </DialogContent>
  </Dialog>
</template>
