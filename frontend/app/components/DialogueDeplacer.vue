<script setup lang="ts">
import { CalendarClock, Loader2 } from '@lucide/vue'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import type { PassageSeance, Seance } from '~/types'

/**
 * Place un ou plusieurs doctorants à une autre heure ou un autre jour. Les suivants prennent les places libérées ;
 * les pauses restent à leur heure. Rien n'est changé si quelqu'un est déjà pris.
 */
interface Destination { id: number, titre: string, date: string, heure_debut: string, passages: { id: number, heure_debut: string, nom_complet: string }[] }

const props = defineProps<{ seance: Seance, choisis: PassageSeance[] }>()
const ouvert = defineModel<boolean>('open', { default: false })
const emit = defineEmits<{ deplace: [seance: Seance] }>()

const api = useApi()
const autres = ref<Destination[]>([])
const chargement = ref(false)
const envoi = ref(false)
const conflits = ref<string[]>([])
const ou = ref('ici')
const place = ref('fin')
const moderateurs = ref<'creneau' | 'passage'>('creneau')

const jour = (date: string) => new Date(`${date}T00:00:00`).toLocaleDateString('fr-FR', { weekday: 'long', day: 'numeric', month: 'long' })
const passages = computed(() => props.seance.passages ?? [])
const ids = computed(() => props.choisis.map(p => p.id))
const destination = computed(() => autres.value.find(a => String(a.id) === ou.value) ?? null)

/* Places possibles, chacune à l'heure où l'on passera vraiment ; la place actuelle n'est pas proposée */
const places = computed<{ valeur: string, libelle: string }[]>(() => {
  if (destination.value) {
    const { passages: prevus, heure_debut } = destination.value
    return [
      ...prevus.map(p => ({ valeur: String(p.id), libelle: `${p.heure_debut}, avant ${p.nom_complet}` })),
      { valeur: 'fin', libelle: prevus.length ? `À la fin, après ${prevus.at(-1)!.nom_complet}` : `${heure_debut}, au début de la séance` },
    ]
  }
  const restants = passages.value.filter(p => !ids.value.includes(p.id))
  const actuelle = passages.value.findIndex(p => ids.value.includes(p.id))
  const groupes = passages.value.slice(actuelle, actuelle + ids.value.length).every(p => ids.value.includes(p.id))
  return [...restants.map(p => ({ valeur: String(p.id), suite: `avant ${p.doctorant.nom_complet}` })), { valeur: 'fin', suite: 'à la fin' }]
    .map((option, rang) => ({ valeur: option.valeur, libelle: `${passages.value[rang]?.heure_debut}, ${option.suite}`, rang }))
    .filter(option => !(groupes && option.rang === actuelle))
})
const convoques = computed(() => passages.value.some(p => p.convoque_le))

watch(ou, () => {
  place.value = places.value.some(p => p.valeur === 'fin') ? 'fin' : places.value[0]?.valeur ?? 'fin'
  conflits.value = []
})
watch([place, moderateurs], () => { conflits.value = [] })
watch(ouvert, async (vrai) => {
  if (!vrai) return
  ou.value = 'ici'
  moderateurs.value = 'creneau'
  conflits.value = []
  autres.value = []
  place.value = places.value.at(-1)?.valeur ?? 'fin'
  chargement.value = true
  try {
    autres.value = (await api<{ data: Destination[] }>(`/api/seances/${props.seance.id}/destinations`)).data
    /* Le plus souvent, on change de jour */
    if (autres.value.length) ou.value = String(autres.value[0]!.id)
  }
  catch (e) {
    toast.error(messageErreur(e))
  }
  finally {
    chargement.value = false
  }
})

async function deplacer() {
  envoi.value = true
  conflits.value = []
  try {
    const reponse = await api<{ data: Seance, message: string }>(`/api/seances/${props.seance.id}/deplacer`, {
      method: 'POST',
      body: { passages: ids.value, seance: destination.value?.id ?? null, avant: place.value === 'fin' ? null : Number(place.value), moderateurs: moderateurs.value },
    })
    toast.success(reponse.message)
    ouvert.value = false
    emit('deplace', reponse.data)
  }
  catch (e) {
    conflits.value = (e as { data?: { conflits?: string[] } }).data?.conflits ?? []
    if (!conflits.value.length) toast.error(messageErreur(e))
  }
  finally {
    envoi.value = false
  }
}
</script>

<template>
  <Dialog v-model:open="ouvert">
    <DialogContent class="max-h-[92dvh] overflow-y-auto sm:max-w-lg">
      <DialogHeader>
        <DialogTitle>{{ choisis.length === 1 ? `Déplacer ${choisis[0]!.doctorant.nom_complet}` : `Déplacer ${choisis.length} doctorants` }}</DialogTitle>
        <DialogDescription>Les doctorants suivants prennent la place libérée. Les pauses restent à leur heure.</DialogDescription>
      </DialogHeader>

      <div class="grid min-w-0 gap-4">
        <ChampFormulaire libelle="Quel jour ?" pour="deplacer-jour" :aide="!chargement && !autres.length ? 'Pour une autre date, créez d\'abord la séance dans « Séances ».' : undefined">
          <Select v-model="ou" :disabled="chargement">
            <SelectTrigger id="deplacer-jour" class="w-full min-w-0 [&>span]:truncate"><SelectValue /></SelectTrigger>
            <SelectContent class="max-w-[calc(100vw-2rem)]">
              <SelectItem v-for="a in autres" :key="a.id" :value="String(a.id)"><span class="first-letter:uppercase">{{ jour(a.date) }}, {{ a.titre }}</span></SelectItem>
              <SelectItem value="ici">Le même jour, à une autre heure</SelectItem>
            </SelectContent>
          </Select>
        </ChampFormulaire>

        <ChampFormulaire libelle="À quelle heure ?" pour="deplacer-place">
          <Select v-model="place" :disabled="chargement || !places.length">
            <SelectTrigger id="deplacer-place" class="w-full min-w-0 [&>span]:truncate"><SelectValue placeholder="Aucune autre place" /></SelectTrigger>
            <SelectContent class="max-h-72 max-w-[calc(100vw-2rem)]">
              <SelectItem v-for="p in places" :key="p.valeur" :value="p.valeur">{{ p.libelle }}</SelectItem>
            </SelectContent>
          </Select>
        </ChampFormulaire>

        <fieldset v-if="!seance.est_soutenance" class="grid gap-2 text-sm">
          <legend class="mb-2 font-medium text-slate-700">Les modérateurs</legend>
          <label class="flex cursor-pointer gap-3">
            <input v-model="moderateurs" type="radio" value="creneau" class="mt-1 accent-brand-700">
            <span class="text-slate-700">Restent à leur heure <span class="text-slate-400">(conseillé)</span></span>
          </label>
          <label class="flex cursor-pointer gap-3">
            <input v-model="moderateurs" type="radio" value="passage" class="mt-1 accent-brand-700">
            <span class="text-slate-700">Suivent leur doctorant</span>
          </label>
        </fieldset>

        <p v-if="convoques" class="text-sm text-slate-500">Aucun e-mail ne part maintenant. Les doctorants déjà convoqués dont l'heure change seront marqués « À reconvoquer ».</p>

        <div v-if="conflits.length" role="alert" class="max-h-40 overflow-y-auto rounded-md border border-destructive/40 bg-red-50 px-3 py-2 text-sm text-destructive">
          <p class="font-semibold">Rien n'a été changé :</p>
          <p v-for="c in conflits" :key="c">{{ c }}</p>
        </div>
      </div>

      <DialogFooter>
        <Button variant="outline" @click="ouvert = false">Annuler</Button>
        <Button :disabled="envoi || chargement || !places.length" @click="deplacer"><Loader2 v-if="envoi" class="animate-spin" /><CalendarClock v-else /> Déplacer</Button>
      </DialogFooter>
    </DialogContent>
  </Dialog>
</template>
