<script setup lang="ts">
import { Loader2, Plus, Search, X } from '@lucide/vue'
import { useDebounceFn } from '@vueuse/core'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import type { Doctorant, Pagine } from '~/types'

/**
 * Liste à imprimer (PDF ou Excel) : numéro d'ordre, thème, directeur, co-directeur et co-encadrant, avec l'en-tête et le QR code.
 * Depuis Doctorants ou Candidats : la liste affichée, ou des personnes choisies une à une (les lignes cochées s'y ajoutent,
 * d'une page à l'autre). Depuis une séance : les personnes programmées.
 */
export interface PersonneListe { id: string, nom: string, detail?: string }
const props = defineProps<{
  qui: 'doctorants' | 'candidats'
  filtres?: Record<string, string | number | undefined>
  total?: number
  filtree?: boolean
  cochees?: PersonneListe[]
  seance?: number
}>()
const ouvert = defineModel<boolean>('open', { default: false })
const api = useApi()

const MAX = 500
/* Un seul niveau choisi dans les filtres : il va dans le titre (le serveur fait de même pour toute liste d'un seul niveau, sans titre saisi) */
const NIVEAUX: Record<string, string> = { D1: ' en première année', D2: ' en deuxième année', D3: ' en troisième année', derogation: ' en dérogation' }
const titreParDefaut = computed(() => props.qui === 'candidats'
  ? 'Liste des candidats au doctorat'
  : `Liste des doctorants${mode.value === 'liste' ? `${props.filtres?.retardataire ? ' retardataires' : ''}${NIVEAUX[String(props.filtres?.niveau)] ?? ''}` : ''}`)
const titre = ref('')
const ordre = ref('nom')
const mode = ref<'liste' | 'choix'>('liste')
const choisies = ref<PersonneListe[]>([])
const ORDRES = computed(() => [
  ...(props.seance ? [{ cle: 'programme', libelle: 'Ordre du programme' }] : []),
  { cle: 'nom', libelle: 'Ordre alphabétique' },
  { cle: 'equipe', libelle: "Par équipe d'accueil" },
  ...(props.qui === 'doctorants' ? [{ cle: 'niveau', libelle: 'Par niveau' }] : []),
])

watch(ouvert, (estOuvert) => {
  if (!estOuvert) return
  if (props.seance) ordre.value = 'programme'
  else if (props.cochees?.length) {
    props.cochees.forEach(ajouter)
    mode.value = 'choix'
  }
  else mode.value = choisies.value.length ? 'choix' : 'liste'
})

/* Recherche d'une personne à ajouter */
const texte = ref('')
const resultats = ref<PersonneListe[]>([])
const recherche = ref(false)
const cherche = ref('')
const chercher = useDebounceFn(async (valeur: string) => {
  if (valeur !== texte.value.trim() || valeur.length < 2) return
  try {
    const { data } = await api<Pagine<Doctorant>>(`/api/${props.qui}`, { query: { recherche: valeur, par_page: 8 } })
    if (valeur !== texte.value.trim()) return
    resultats.value = data.slice(0, 8).map(enPersonne)
  }
  catch {
    resultats.value = []
  }
  cherche.value = valeur
  recherche.value = false
}, 250)
watch(texte, (valeur) => {
  const terme = valeur.trim()
  recherche.value = terme.length >= 2
  if (terme.length < 2) resultats.value = []
  chercher(terme)
})
const enPersonne = (d: Doctorant): PersonneListe => ({ id: d.id, nom: d.nom_complet, detail: d.equipe?.sigle })
const estChoisie = (id: string) => choisies.value.some(p => p.id === id)
function ajouter(personne: PersonneListe) {
  if (!estChoisie(personne.id) && choisies.value.length < MAX) choisies.value = [...choisies.value, personne]
}
function choisir(personne: PersonneListe) {
  ajouter(personne)
  texte.value = ''
}
function choisirPremiere() {
  const premiere = resultats.value.find(p => !estChoisie(p.id))
  if (!recherche.value && premiere) choisir(premiere)
}

const nombre = computed(() => mode.value === 'choix' && !props.seance ? choisies.value.length : props.total ?? 0)
function telecharger(format: 'pdf' | 'xlsx') {
  const query = new URLSearchParams({ qui: props.qui, ordre: ordre.value, titre: titre.value.trim() })
  if (props.seance) query.append('seance', String(props.seance))
  else if (mode.value === 'choix') choisies.value.forEach(p => query.append('ids[]', p.id))
  else for (const [cle, valeur] of Object.entries(props.filtres ?? {})) if (valeur !== undefined) query.append(cle, String(valeur))
  window.open(`/telechargements/liste-imprimable.${format}?${query}`, '_blank', 'noopener')
}
</script>

<template>
  <Dialog v-model:open="ouvert">
    <DialogContent class="max-h-[92dvh] overflow-y-auto sm:max-w-lg">
      <DialogHeader>
        <DialogTitle>Liste à imprimer</DialogTitle>
        <DialogDescription>Numéro, nom, thème de thèse, directeur, co-directeur et co-encadrant, avec les logos et le QR code.</DialogDescription>
      </DialogHeader>

      <div class="grid gap-4">
        <ChampFormulaire libelle="Titre de la liste" pour="liste-titre" :aide="qui === 'doctorants' ? 'Laissez vide pour le titre proposé, ou écrivez le vôtre.' : 'Laissez vide pour le titre proposé.'">
          <Input id="liste-titre" v-model="titre" maxlength="100" autocomplete="off" :placeholder="titreParDefaut" />
        </ChampFormulaire>

        <fieldset v-if="!seance" class="grid gap-2">
          <legend class="mb-2 text-sm font-medium">Qui figure dans la liste</legend>
          <label class="flex cursor-pointer items-center gap-3 rounded-md border px-3 py-2.5 text-sm has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-brand-500" :class="mode === 'liste' ? 'border-brand-500 bg-brand-50' : 'border-gray-300'">
            <input v-model="mode" type="radio" name="liste-qui" value="liste" class="accent-brand-700">
            <span class="font-semibold text-slate-700">{{ filtree ? 'La liste filtrée' : `Tous les ${qui}` }} <span class="font-normal text-slate-500">({{ total ?? 0 }})</span></span>
          </label>
          <label class="flex cursor-pointer items-center gap-3 rounded-md border px-3 py-2.5 text-sm has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-brand-500" :class="mode === 'choix' ? 'border-brand-500 bg-brand-50' : 'border-gray-300'">
            <input v-model="mode" type="radio" name="liste-qui" value="choix" class="accent-brand-700">
            <span class="font-semibold text-slate-700">Des personnes choisies <span class="font-normal text-slate-500">({{ choisies.length }})</span></span>
          </label>
        </fieldset>

        <div v-if="!seance && mode === 'choix'" class="grid gap-2">
          <div class="relative">
            <Search class="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" aria-hidden="true" />
            <Input v-model="texte" type="search" autocomplete="off" class="pl-9" placeholder="Ajouter par le nom ou le matricule" aria-label="Chercher une personne à ajouter" :disabled="choisies.length >= MAX" @keydown.enter.prevent="choisirPremiere" />
          </div>
          <div v-if="texte.trim().length >= 2" class="rounded-md border border-gray-200" aria-live="polite">
            <p v-if="recherche" class="flex items-center gap-2 px-3 py-2 text-sm text-slate-500"><Loader2 class="size-4 animate-spin" /> Recherche...</p>
            <p v-else-if="!resultats.length" class="px-3 py-2 text-sm text-slate-500">Aucun résultat pour « {{ cherche }} ».</p>
            <ul v-else class="divide-y divide-gray-200">
              <li v-for="p in resultats" :key="p.id">
                <button type="button" class="flex w-full items-center gap-2 px-3 py-2 text-start text-sm hover:bg-gray-50 disabled:opacity-50" :disabled="estChoisie(p.id)" @click="choisir(p)">
                  <span class="min-w-0 flex-1 truncate font-medium text-slate-800">{{ p.nom }}</span>
                  <span class="flex-none text-xs text-slate-500">{{ estChoisie(p.id) ? 'Déjà ajouté' : p.detail }}</span>
                  <Plus v-if="!estChoisie(p.id)" class="size-4 flex-none text-brand-700" aria-hidden="true" />
                </button>
              </li>
            </ul>
          </div>
          <template v-if="choisies.length">
            <ul class="max-h-52 divide-y divide-gray-200 overflow-y-auto rounded-md border border-gray-200" aria-label="Personnes choisies">
              <li v-for="p in choisies" :key="p.id" class="flex items-center gap-2 px-3 py-1.5 text-sm">
                <span class="min-w-0 flex-1 truncate text-slate-800">{{ p.nom }}</span>
                <span class="flex-none text-xs text-slate-500">{{ p.detail }}</span>
                <button type="button" class="rounded p-1 text-slate-400 hover:bg-gray-100 hover:text-destructive" :aria-label="`Retirer ${p.nom}`" @click="choisies = choisies.filter(c => c.id !== p.id)"><X class="size-4" /></button>
              </li>
            </ul>
            <button type="button" class="justify-self-start text-sm text-slate-500 underline-offset-2 hover:underline" @click="choisies = []">Tout retirer</button>
          </template>
          <p v-else-if="texte.trim().length < 2" class="text-xs text-slate-500">Cherchez un nom, ou cochez des lignes dans la page puis « Liste à imprimer ». Elles restent ici d'une page à l'autre.</p>
        </div>

        <ChampFormulaire libelle="Ordre" pour="liste-ordre">
          <Select v-model="ordre">
            <SelectTrigger id="liste-ordre" class="w-full"><SelectValue /></SelectTrigger>
            <SelectContent>
              <SelectItem v-for="o in ORDRES" :key="o.cle" :value="o.cle">{{ o.libelle }}</SelectItem>
            </SelectContent>
          </Select>
        </ChampFormulaire>
      </div>

      <DialogFooter>
        <Button variant="outline" :disabled="!nombre" @click="telecharger('xlsx')"><AppFichier nom="liste.xlsx" class="!h-5 !w-4" /> Excel</Button>
        <Button :disabled="!nombre" @click="telecharger('pdf')"><AppFichier nom="liste.pdf" class="!h-5 !w-4" /> PDF<template v-if="nombre"> ({{ nombre }})</template></Button>
      </DialogFooter>
    </DialogContent>
  </Dialog>
</template>
