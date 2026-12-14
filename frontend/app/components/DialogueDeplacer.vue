<script setup lang="ts">
import { ArrowDownToLine, CalendarClock, CalendarDays, CornerDownRight, Loader2, Search } from '@lucide/vue'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import type { PassageSeance, Seance } from '~/types'

/**
 * Place un ou plusieurs doctorants à une autre heure ou un autre jour. Les suivants prennent les places libérées ;
 * les pauses restent à leur heure. Rien n'est changé si quelqu'un est déjà pris.
 * Le jour se choisit à gauche, la place à droite (à la fin, ou avant un passage), puis un résumé dit ce qui va changer.
 */
interface Destination { id: number, titre: string, date: string, heure_debut: string, passages: { id: number, heure_debut: string, nom_complet: string }[] }
interface Place { valeur: string, heure: string | null, nom: string | null }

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
const recherche = ref('')
const moderateurs = ref<'creneau' | 'passage'>('creneau')

const jour = (date: string) => new Date(`${date}T00:00:00`).toLocaleDateString('fr-FR', { weekday: 'long', day: 'numeric', month: 'long' })
const jourCourt = (date: string) => new Date(`${date}T00:00:00`).toLocaleDateString('fr-FR', { weekday: 'short', day: 'numeric', month: 'short' })
const passages = computed(() => props.seance.passages ?? [])
const ids = computed(() => props.choisis.map(p => p.id))
const destination = computed(() => autres.value.find(a => String(a.id) === ou.value) ?? null)
const noms = computed(() => props.choisis.length === 1 ? props.choisis[0]!.doctorant.nom_complet : `${props.choisis.length} doctorants`)

/* Places possibles, chacune à l'heure où l'on passera vraiment ; la place actuelle n'est pas proposée */
const places = computed<Place[]>(() => {
  if (destination.value) {
    const { passages: prevus, heure_debut } = destination.value
    return [
      ...prevus.map(p => ({ valeur: String(p.id), heure: p.heure_debut, nom: p.nom_complet })),
      { valeur: 'fin', heure: prevus.length ? null : heure_debut, nom: null },
    ]
  }
  const restants = passages.value.filter(p => !ids.value.includes(p.id))
  const actuelle = passages.value.findIndex(p => ids.value.includes(p.id))
  const groupes = passages.value.slice(actuelle, actuelle + ids.value.length).every(p => ids.value.includes(p.id))
  return [...restants.map(p => ({ valeur: String(p.id), nom: p.doctorant.nom_complet as string | null })), { valeur: 'fin', nom: null }]
    .map((option, rang) => ({ ...option, heure: passages.value[rang]?.heure_debut ?? null, rang }))
    .filter(option => !(groupes && option.rang === actuelle))
})
const avant = computed(() => places.value.filter(p => p.valeur !== 'fin'))
const affichees = computed(() => avant.value.filter(p => contientMots([p.nom, p.heure], recherche.value)))
const fin = computed(() => places.value.find(p => p.valeur === 'fin') ?? null)
/* Dernier passage de la séance choisie, pour dire « après qui » à la fin */
const dernier = computed(() => destination.value
  ? destination.value.passages.at(-1)?.nom_complet ?? null
  : passages.value.filter(p => !ids.value.includes(p.id)).at(-1)?.doctorant.nom_complet ?? null)
const choisie = computed(() => places.value.find(p => p.valeur === place.value) ?? null)
const convoques = computed(() => passages.value.some(p => p.convoque_le))

/* Ce qui va se passer, en une phrase */
const resume = computed(() => {
  if (!choisie.value) return ''
  const quand = destination.value ? `le ${jour(destination.value.date)} (${destination.value.titre})` : 'le même jour'
  const verbe = props.choisis.length === 1 ? 'passera' : 'passeront'
  const heure = choisie.value.heure ? ` à ${choisie.value.heure}` : ''
  const ouPlace = choisie.value.nom ? `, avant ${choisie.value.nom}` : dernier.value ? `, à la fin, après ${dernier.value}` : ', au début de la séance'
  return `${noms.value} ${verbe} ${quand}${heure}${ouPlace}.`
})

function choisirJour(valeur: string) {
  ou.value = valeur
  recherche.value = ''
  place.value = places.value.some(p => p.valeur === 'fin') ? 'fin' : places.value[0]?.valeur ?? 'fin'
  conflits.value = []
}
watch([place, moderateurs], () => { conflits.value = [] })
watch(ouvert, async (vrai) => {
  if (!vrai) return
  ou.value = 'ici'
  moderateurs.value = 'creneau'
  recherche.value = ''
  conflits.value = []
  autres.value = []
  place.value = places.value.at(-1)?.valeur ?? 'fin'
  chargement.value = true
  try {
    autres.value = (await api<{ data: Destination[] }>(`/api/seances/${props.seance.id}/destinations`)).data
    /* Le plus souvent, on change de jour */
    if (autres.value.length) choisirJour(String(autres.value[0]!.id))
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

const classeOption = (actif: boolean) => actif ? 'border-brand-600 bg-brand-50/70' : 'border-gray-200 hover:bg-gray-50'
</script>

<template>
  <Dialog v-model:open="ouvert">
    <DialogContent class="max-h-[94dvh] overflow-y-auto sm:max-w-5xl md:flex md:flex-col md:overflow-y-hidden">
      <DialogHeader>
        <DialogTitle>Déplacer {{ noms }}</DialogTitle>
        <DialogDescription>
          <template v-if="choisis.length > 1">{{ choisis.map(p => p.doctorant.nom_complet).slice(0, 4).join(', ') }}{{ choisis.length > 4 ? ` et ${choisis.length - 4} autre${choisis.length > 5 ? 's' : ''}` : '' }}. </template>
          Choisissez le jour, puis la place. Les doctorants suivants prennent la place libérée ; les pauses restent à leur heure.
        </DialogDescription>
      </DialogHeader>

      <div class="grid gap-4 md:min-h-0 md:flex-1 md:grid-cols-[18rem_minmax(0,1fr)]">
        <!-- 1. Le jour -->
        <section class="flex min-h-0 flex-col gap-2" aria-labelledby="deplacer-jour">
          <h3 id="deplacer-jour" class="text-sm font-semibold text-slate-800">1. Quel jour ?</h3>
          <div class="grid min-h-0 content-start gap-1.5 overflow-y-auto pe-1 max-md:max-h-56" role="radiogroup" aria-labelledby="deplacer-jour">
            <template v-if="chargement">
              <span v-for="n in 3" :key="n" class="h-16 animate-pulse rounded-md border border-gray-100 bg-gray-50" />
            </template>
            <template v-else>
              <button
                v-for="a in autres"
                :key="a.id"
                type="button"
                role="radio"
                :aria-checked="ou === String(a.id)"
                class="flex items-start gap-3 rounded-md border px-3 py-2.5 text-start transition-colors"
                :class="classeOption(ou === String(a.id))"
                @click="choisirJour(String(a.id))"
              >
                <CalendarDays class="mt-0.5 size-4 flex-none" :class="ou === String(a.id) ? 'text-brand-700' : 'text-slate-400'" aria-hidden="true" />
                <span class="min-w-0">
                  <span class="block text-sm font-semibold text-slate-800 first-letter:uppercase">{{ jourCourt(a.date) }}</span>
                  <span class="block truncate text-xs text-slate-600" :title="a.titre">{{ a.titre }}</span>
                  <span class="block text-xs text-slate-400">Dès {{ a.heure_debut }}, {{ a.passages.length }} passage{{ a.passages.length > 1 ? 's' : '' }}</span>
                </span>
              </button>
              <button
                type="button"
                role="radio"
                :aria-checked="ou === 'ici'"
                class="flex items-start gap-3 rounded-md border px-3 py-2.5 text-start transition-colors"
                :class="classeOption(ou === 'ici')"
                @click="choisirJour('ici')"
              >
                <CalendarClock class="mt-0.5 size-4 flex-none" :class="ou === 'ici' ? 'text-brand-700' : 'text-slate-400'" aria-hidden="true" />
                <span class="min-w-0">
                  <span class="block text-sm font-semibold text-slate-800">Le même jour</span>
                  <span class="block text-xs text-slate-500">À une autre heure de cette séance</span>
                </span>
              </button>
              <p v-if="!autres.length" class="px-1 text-xs text-slate-500">Pour une autre date, créez d'abord la séance dans « Séances ».</p>
            </template>
          </div>
        </section>

        <!-- 2. La place -->
        <section class="flex min-h-0 flex-col gap-2" aria-labelledby="deplacer-place">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <h3 id="deplacer-place" class="text-sm font-semibold text-slate-800">2. À quelle place ?</h3>
            <div v-if="avant.length > 6" class="relative w-full sm:w-60">
              <Search class="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" />
              <Input v-model="recherche" type="search" placeholder="Nom ou heure" class="h-8 pl-9" aria-label="Chercher un passage" />
            </div>
          </div>

          <div v-if="chargement" class="grid gap-1.5">
            <span v-for="n in 6" :key="n" class="h-10 animate-pulse rounded bg-gray-50" />
          </div>
          <div v-else class="flex min-h-0 flex-col gap-2" role="radiogroup" aria-labelledby="deplacer-place">
            <button
              v-if="fin"
              type="button"
              role="radio"
              :aria-checked="place === 'fin'"
              class="flex items-center gap-3 rounded-md border px-3 py-2.5 text-start transition-colors"
              :class="classeOption(place === 'fin')"
              @click="place = 'fin'"
            >
              <ArrowDownToLine class="size-4 flex-none" :class="place === 'fin' ? 'text-brand-700' : 'text-slate-400'" aria-hidden="true" />
              <span class="min-w-0 flex-1">
                <span class="block text-sm font-semibold text-slate-800">{{ dernier ? 'À la fin' : 'Au début de la séance' }}</span>
                <span v-if="dernier" class="block truncate text-xs text-slate-500">Après {{ dernier }}</span>
              </span>
              <span v-if="fin.heure" class="flex-none text-sm font-semibold tabular-nums text-slate-700">{{ fin.heure }}</span>
            </button>

            <template v-if="avant.length">
              <p class="text-xs text-slate-500">Ou avant un passage : cliquez sur la ligne du doctorant qui suivra.</p>
              <ul class="min-h-0 divide-y overflow-y-auto rounded-md border max-md:max-h-[45dvh] md:max-h-[min(26rem,50dvh)]">
                <li v-for="p in affichees" :key="p.valeur">
                  <div v-if="place === p.valeur" class="flex items-center gap-3 bg-brand-50 px-3 py-2 text-sm font-semibold text-brand-800">
                    <CornerDownRight class="size-4 flex-none" aria-hidden="true" />
                    <span class="w-12 flex-none tabular-nums">{{ p.heure }}</span>
                    <span class="min-w-0 flex-1 truncate">{{ noms }}</span>
                  </div>
                  <button
                    type="button"
                    role="radio"
                    :aria-checked="place === p.valeur"
                    :aria-label="`Placer avant ${p.nom}, à ${p.heure}`"
                    class="group flex w-full items-center gap-3 px-3 py-2 text-start text-sm transition-colors hover:bg-gray-50"
                    @click="place = p.valeur"
                  >
                    <span class="size-4 flex-none" aria-hidden="true" />
                    <span class="w-12 flex-none tabular-nums" :class="place === p.valeur ? 'text-slate-400' : 'font-semibold text-slate-700'">{{ place === p.valeur ? 'puis' : p.heure }}</span>
                    <span class="min-w-0 flex-1 truncate text-slate-600">{{ p.nom }}</span>
                    <span v-if="place !== p.valeur" class="flex-none text-xs font-medium text-brand-700 opacity-0 max-sm:hidden transition-opacity group-hover:opacity-100 group-focus-visible:opacity-100">Placer avant</span>
                  </button>
                </li>
                <li v-if="!affichees.length" class="px-3 py-6 text-center text-sm text-slate-400">Aucun passage ne correspond à « {{ recherche.trim() }} ».</li>
              </ul>
            </template>
            <p v-else-if="!fin" class="text-sm text-slate-400">Aucune autre place dans cette séance.</p>
          </div>
        </section>
      </div>

      <div class="grid gap-3">
        <div v-if="!seance.est_soutenance" class="grid gap-2 sm:grid-cols-[auto_1fr_1fr] sm:items-center" role="radiogroup" aria-label="Les modérateurs">
          <span class="text-sm font-semibold text-slate-800">Les modérateurs</span>
          <button
            v-for="option in [
              { valeur: 'creneau', titre: 'Restent à leur heure', detail: 'Conseillé : le programme des modérateurs ne change pas' },
              { valeur: 'passage', titre: 'Suivent leur doctorant', detail: 'Ils changent d\'heure avec lui' },
            ] as const"
            :key="option.valeur"
            type="button"
            role="radio"
            :aria-checked="moderateurs === option.valeur"
            class="flex items-start gap-2.5 rounded-md border px-3 py-2 text-start transition-colors"
            :class="classeOption(moderateurs === option.valeur)"
            @click="moderateurs = option.valeur"
          >
            <span class="mt-0.5 flex size-4 flex-none items-center justify-center rounded-full border" :class="moderateurs === option.valeur ? 'border-brand-700 bg-brand-700' : 'border-gray-300'" aria-hidden="true">
              <span v-if="moderateurs === option.valeur" class="size-1.5 rounded-full bg-white" />
            </span>
            <span class="min-w-0">
              <span class="block text-sm font-semibold text-slate-800">{{ option.titre }}</span>
              <span class="block text-xs text-slate-500">{{ option.detail }}</span>
            </span>
          </button>
        </div>

        <div v-if="conflits.length" role="alert" class="max-h-40 overflow-y-auto rounded-md border border-destructive/40 bg-red-50 px-3 py-2 text-sm text-destructive">
          <p class="font-semibold">Rien n'a été changé :</p>
          <p v-for="c in conflits" :key="c">{{ c }}</p>
        </div>
        <p v-else-if="resume && !chargement" class="rounded-md border border-gray-200 bg-gray-50 px-3 py-2 text-sm text-slate-700">
          <span>{{ resume }}</span>
          <span v-if="convoques" class="block text-xs text-slate-500">Aucun e-mail ne part maintenant : les convoqués dont l'heure change seront marqués « À reconvoquer ».</span>
        </p>
      </div>

      <DialogFooter>
        <Button variant="outline" @click="ouvert = false">Annuler</Button>
        <Button :disabled="envoi || chargement || !choisie" @click="deplacer"><Loader2 v-if="envoi" class="animate-spin" /><CalendarClock v-else /> Déplacer</Button>
      </DialogFooter>
    </DialogContent>
  </Dialog>
</template>
