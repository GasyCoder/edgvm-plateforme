<script setup lang="ts">
import { CalendarX2, Check, Loader2, MailX, Repeat, Search } from '@lucide/vue'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import type { IntervenantPassage, PassageSeance, Seance } from '~/types'

/**
 * Remplace un modérateur (ou un membre du jury) par une autre personne, sur ce passage ou sur tous ses passages de la séance.
 * Le rôle est gardé ; une personne prise à l'une de ces heures ne peut pas être choisie.
 */
interface Personne { id: number, nom_avec_titre: string, fonction_libelle: string, equipe: string | null, email: string | null, deja_affecte: number, occupations: string[] }

/* `passages` : le passage cliqué, ou les passages cochés ; seuls ceux où la personne intervient sont concernés */
const props = defineProps<{ seance: Seance, passages: PassageSeance[], intervenant: IntervenantPassage | null }>()
const ouvert = defineModel<boolean>('open', { default: false })
const emit = defineEmits<{ remplace: [seance: Seance], perime: [] }>()

const api = useApi()
const { equipes } = useReferentiels()
const portee = ref<'passage' | 'tous'>('passage')
const equipe = ref('toutes')
const recherche = ref('')
const personnes = ref<Personne[]>([])
const choix = ref<number | null>(null)
const chargement = ref(false)
const envoi = ref(false)
const conflits = ref<string[]>([])

/* Tous les passages de la séance où cette personne intervient */
const sesPassages = computed(() => (props.seance.passages ?? []).filter(p => p.intervenants.some(i => i.id === props.intervenant?.id)))
const choisis = computed(() => props.passages.filter(p => p.intervenants.some(i => i.id === props.intervenant?.id)))
const passage = computed(() => choisis.value.length === 1 ? choisis.value[0]! : null)
const cibles = computed(() => portee.value === 'tous' ? sesPassages.value : choisis.value)
const plage = (liste: PassageSeance[]) => liste.length ? `${liste[0]!.heure_debut} à ${liste.at(-1)!.heure_fin}` : ''
const libelleRole = computed(() => props.intervenant?.role === 'moderateur' ? 'modérateur' : props.intervenant?.role_libelle.toLowerCase() ?? '')

async function charger() {
  if (!cibles.value.length) return
  chargement.value = true
  try {
    const query = new URLSearchParams()
    cibles.value.forEach(p => query.append('passages[]', String(p.id)))
    if (equipe.value !== 'toutes') query.append('equipe', equipe.value)
    personnes.value = (await api<{ data: Personne[] }>(`/api/seances/${props.seance.id}/disponibilites?${query.toString()}`)).data
  }
  catch (e) {
    toast.error(messageErreur(e))
  }
  finally {
    chargement.value = false
  }
}
watch([equipe, portee], () => {
  conflits.value = []
  charger()
})
watch(ouvert, (estOuvert) => {
  if (!estOuvert) return
  portee.value = 'passage'
  choix.value = null
  recherche.value = ''
  conflits.value = []
  personnes.value = []
  /* Par défaut : l'équipe de la personne remplacée */
  const meme = equipes.value.find(e => e.sigle === props.intervenant?.equipe)
  const avant = equipe.value
  equipe.value = meme ? String(meme.id) : 'toutes'
  if (avant === equipe.value) charger()
}, { immediate: true })

/* Disponibles d'abord, puis ceux qui interviennent déjà sur ces passages, puis les occupés ; jamais la personne remplacée */
const rang = (p: Personne) => p.occupations.length ? 2 : p.deja_affecte ? 1 : 0
const visibles = computed(() => personnes.value
  .filter(p => p.id !== props.intervenant?.id && contientMots([p.nom_avec_titre, p.equipe], recherche.value))
  .sort((a, b) => rang(a) - rang(b)))
const choisi = computed(() => personnes.value.find(p => p.id === choix.value) ?? null)
watch(visibles, () => {
  if (choix.value !== null && !visibles.value.some(p => p.id === choix.value && rang(p) < 2)) choix.value = null
})

async function remplacer() {
  if (!props.intervenant || !choix.value) return
  envoi.value = true
  conflits.value = []
  try {
    const reponse = await api<{ data: Seance, message: string }>(`/api/seances/${props.seance.id}/remplacer`, {
      method: 'POST',
      body: { ancien: props.intervenant.id, membre: choix.value, passages: cibles.value.map(p => p.id) },
    })
    toast.success(reponse.message)
    ouvert.value = false
    emit('remplace', reponse.data)
  }
  catch (e) {
    if (Object.keys(erreursDeValidation(e)).some(champ => champ.startsWith('passages'))) {
      toast.error(messageErreur(e))
      ouvert.value = false
      emit('perime')
      return
    }
    conflits.value = (e as { data?: { conflits?: string[] } }).data?.conflits ?? []
    if (!conflits.value.length) toast.error(messageErreur(e))
    await charger()
  }
  finally {
    envoi.value = false
  }
}
</script>

<template>
  <Dialog v-model:open="ouvert">
    <DialogContent class="max-h-[94dvh] overflow-y-auto sm:flex sm:max-w-2xl sm:flex-col sm:overflow-y-hidden">
      <DialogHeader>
        <DialogTitle>Remplacer {{ intervenant?.nom_avec_titre }}</DialogTitle>
        <DialogDescription>Choisissez la personne qui prend sa place, comme {{ libelleRole }}.</DialogDescription>
      </DialogHeader>

      <div class="flex flex-col gap-3 sm:min-h-0 sm:flex-1">
        <div v-if="sesPassages.length > choisis.length" class="grid gap-2 sm:grid-cols-2" role="radiogroup" aria-label="Passages concernés">
          <button
            v-for="option in [
              { valeur: 'passage', titre: passage ? 'Ce passage seulement' : `Les ${choisis.length} passages cochés`, detail: passage ? `${passage.heure_debut} à ${passage.heure_fin}, ${passage.doctorant.nom_complet}` : `De ${plage(choisis)}` },
              { valeur: 'tous', titre: `Ses ${sesPassages.length} passages de la séance`, detail: `De ${plage(sesPassages)}` },
            ] as const"
            :key="option.valeur"
            type="button"
            role="radio"
            :aria-checked="portee === option.valeur"
            class="flex items-start gap-2.5 rounded-md border px-3 py-2.5 text-start transition-colors"
            :class="portee === option.valeur ? 'border-brand-600 bg-brand-50/70' : 'border-gray-200 hover:bg-gray-50'"
            @click="portee = option.valeur"
          >
            <span class="mt-0.5 flex size-4 flex-none items-center justify-center rounded-full border" :class="portee === option.valeur ? 'border-brand-700 bg-brand-700' : 'border-gray-300'" aria-hidden="true">
              <span v-if="portee === option.valeur" class="size-1.5 rounded-full bg-white" />
            </span>
            <span class="min-w-0">
              <span class="block text-sm font-semibold text-slate-800">{{ option.titre }}</span>
              <span class="block truncate text-xs text-slate-500">{{ option.detail }}</span>
            </span>
          </button>
        </div>
        <p v-else-if="passage" class="text-sm text-slate-500">Passage de {{ passage.doctorant.nom_complet }}, {{ passage.heure_debut }} à {{ passage.heure_fin }}.</p>
        <p v-else-if="choisis.length" class="text-sm text-slate-500">Ses {{ choisis.length }} passages cochés, de {{ plage(choisis) }}.</p>

        <div class="grid gap-2 sm:grid-cols-[minmax(0,1fr)_10rem]">
          <div class="relative">
            <Search class="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" />
            <Input v-model="recherche" type="search" placeholder="Nom de la personne" class="pl-9" aria-label="Rechercher une personne" />
          </div>
          <Select v-model="equipe">
            <SelectTrigger class="w-full" aria-label="Équipe"><SelectValue /></SelectTrigger>
            <SelectContent>
              <SelectItem value="toutes">Toutes les EAD</SelectItem>
              <SelectItem v-for="e in equipes" :key="e.id" :value="String(e.id)">{{ e.sigle }}</SelectItem>
              <SelectItem value="exterieurs">Extérieurs</SelectItem>
            </SelectContent>
          </Select>
        </div>

        <ul v-if="conflits.length" role="alert" class="grid gap-1 rounded-md border border-red-200 bg-red-50 p-3 text-sm text-destructive">
          <li class="font-semibold">Rien n'a été changé :</li>
          <li v-for="conflit in conflits" :key="conflit">{{ conflit }}</li>
        </ul>

        <div class="min-h-[12rem] overflow-y-auto rounded-md border max-sm:max-h-[50dvh] sm:flex-1">
          <ul v-if="chargement && !personnes.length" class="divide-y" aria-busy="true">
            <li v-for="n in 5" :key="n" class="flex items-center gap-3 px-3 py-2.5">
              <span class="size-8 flex-none animate-pulse rounded-full bg-gray-100" />
              <span class="h-3.5 w-1/2 animate-pulse rounded bg-gray-100" />
            </li>
          </ul>
          <ul v-else class="divide-y" role="radiogroup" aria-label="Personne qui remplace">
            <li v-for="p in visibles" :key="p.id">
              <button
                type="button"
                role="radio"
                :aria-checked="choix === p.id"
                :disabled="rang(p) === 2"
                class="flex w-full items-center gap-3 px-3 py-2.5 text-start"
                :class="rang(p) === 2 ? 'cursor-not-allowed bg-gray-50/70' : choix === p.id ? 'bg-brand-50/70' : 'hover:bg-gray-50'"
                @click="choix = p.id"
              >
                <CalendarX2 v-if="rang(p) === 2" class="size-4 flex-none text-destructive" aria-hidden="true" />
                <span v-else class="flex size-4 flex-none items-center justify-center rounded-full border" :class="choix === p.id ? 'border-brand-700 bg-brand-700' : 'border-gray-300'" aria-hidden="true">
                  <Check v-if="choix === p.id" class="size-3 text-white" :stroke-width="3" />
                </span>
                <span class="flex size-8 flex-none items-center justify-center rounded-full text-[11px] font-semibold text-white" :class="rang(p) === 2 ? 'bg-gray-300' : couleurAvatar(p.nom_avec_titre)" aria-hidden="true">{{ initiales(p.nom_avec_titre) }}</span>
                <span class="min-w-0 flex-1">
                  <span class="block break-words text-sm font-semibold" :class="rang(p) === 2 ? 'text-slate-400' : 'text-slate-700'">{{ p.nom_avec_titre }}</span>
                  <span class="block truncate text-xs text-slate-400">{{ [p.fonction_libelle, p.equipe ?? 'Extérieur'].join(', ') }}</span>
                  <span v-for="o in p.occupations" :key="o" class="block text-xs text-destructive">Occupé : {{ o }}</span>
                  <span v-if="rang(p) === 1" class="block text-xs text-leaf-600 sm:hidden">Déjà sur {{ p.deja_affecte }} de ces passages</span>
                  <span v-if="!p.email && rang(p) !== 2" class="block text-xs text-sun-800 sm:hidden">Sans e-mail</span>
                </span>
                <span class="hidden flex-none flex-col items-end gap-1 sm:flex">
                  <span v-if="rang(p) === 1" class="rounded bg-leaf-50 px-1.5 py-0.5 text-[11px] font-medium text-leaf-600">Déjà sur {{ p.deja_affecte }} de ces passages</span>
                  <span v-if="!p.email && rang(p) !== 2" class="inline-flex items-center gap-1 rounded bg-sun-100 px-1.5 py-0.5 text-[11px] font-medium text-sun-800" title="Pas de convocation possible sans adresse e-mail"><MailX class="size-3" aria-hidden="true" /> Sans e-mail</span>
                </span>
              </button>
            </li>
            <li v-if="!visibles.length" class="px-3 py-6 text-center text-sm text-slate-400">
              {{ recherche.trim() ? `Personne ne s'appelle « ${recherche.trim()} » ici.` : 'Personne dans cette équipe.' }}
              <button v-if="equipe !== 'toutes'" type="button" class="mt-1 block w-full font-medium text-brand-700 hover:underline" @click="equipe = 'toutes'">Chercher dans toutes les équipes</button>
            </li>
          </ul>
        </div>
      </div>

      <p class="rounded-md border border-gray-200 bg-gray-50 px-3 py-2 text-sm" :class="choisi ? 'text-slate-700' : 'text-slate-400'">
        <template v-if="choisi"><span class="font-semibold text-slate-800">{{ choisi.nom_avec_titre }}</span> remplacera {{ intervenant?.nom_avec_titre }} {{ cibles.length > 1 ? `sur ses ${cibles.length} passages (${plage(cibles)})` : `sur le passage de ${cibles[0]?.doctorant.nom_complet} (${plage(cibles)})` }}.</template>
        <template v-else>Choisissez une personne dans la liste.</template>
      </p>

      <DialogFooter>
        <Button variant="outline" @click="ouvert = false">Annuler</Button>
        <Button :disabled="envoi || !choix" @click="remplacer"><Loader2 v-if="envoi" class="animate-spin" /><Repeat v-else /> Remplacer</Button>
      </DialogFooter>
    </DialogContent>
  </Dialog>
</template>
