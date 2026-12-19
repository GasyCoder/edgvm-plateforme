<script setup lang="ts">
import { Loader2, Plus, Search, X } from '@lucide/vue'
import { useDebounceFn } from '@vueuse/core'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import type { Doctorant, Pagine } from '~/types'

/**
 * Liste à exporter (PDF, Word ou Excel), avec l'en-tête et le QR code : colonnes à cocher (téléphone, e-mail, directeur de thèse...),
 * retenues sur l'appareil ; N° et nom y sont toujours.
 * Depuis Doctorants ou Candidats : la liste affichée, ou des personnes choisies une à une (les lignes cochées s'y ajoutent,
 * d'une page à l'autre). Depuis une séance : les personnes programmées. Depuis Évaluations : les doctorants évalués dans les séances choisies.
 */
export interface PersonneListe { id: string, nom: string, detail?: string, admis?: boolean }
const props = defineProps<{
  qui: 'doctorants' | 'candidats'
  filtres?: Record<string, string | number | undefined>
  total?: number
  filtree?: boolean
  cochees?: PersonneListe[]
  seance?: number
  /** Seulement les personnes cochées, qui remplacent celles d'avant (Évaluations) */
  choixSeul?: boolean
  /** Doctorants évalués, choisis par séance et par niveau (Évaluations), sauf si des lignes sont cochées */
  evaluations?: boolean
}>()
const ouvert = defineModel<boolean>('open', { default: false })
const api = useApi()

const MAX = 500
/* Un seul niveau choisi dans les filtres : il va dans le titre (le serveur fait de même pour toute liste d'un seul niveau, sans titre saisi) */
const NIVEAUX: Record<string, string> = { D1: ' en première année', D2: ' en deuxième année', D3: ' en troisième année', derogation: ' en dérogation' }
const parSeances = computed(() => !!props.evaluations && !props.cochees?.length)
const seancesEvaluees = ref<number[]>([])
const niveauxEvalues = ref<string[]>([])
const resumeEvalues = ref({ nombre: 0, titre: '' })
const titreParDefaut = computed(() => parSeances.value ? resumeEvalues.value.titre : props.qui === 'candidats'
  ? ((mode.value === 'liste' ? props.filtres?.etat === 'admis_jury' : choisies.value.length > 0 && choisies.value.every(p => p.admis)) ? 'Liste des candidats admis au doctorat' : 'Liste des candidats au doctorat')
  : `Liste des doctorants${mode.value === 'liste' ? `${props.filtres?.retardataire ? ' retardataires' : ''}${NIVEAUX[String(props.filtres?.niveau)] ?? ''}` : ''}`)
const titre = ref('')
const ordre = ref('nom')
const mode = ref<'liste' | 'choix'>('liste')
const choisies = ref<PersonneListe[]>([])
const ORDRES = computed(() => [
  ...(props.seance ? [{ cle: 'programme', libelle: 'Ordre du programme' }] : []),
  ...(parSeances.value ? [{ cle: 'programme', libelle: 'Par date et heure d\'audition' }] : []),
  { cle: 'nom', libelle: 'Ordre alphabétique' },
  { cle: 'equipe', libelle: "Par équipe d'accueil" },
  ...(props.qui === 'doctorants' ? [{ cle: 'niveau', libelle: 'Par niveau' }] : []),
])

/* Colonnes : mêmes clés que ListeDoctorants::COLONNES côté serveur, qui décide de leur ordre */
const GROUPES = computed(() => [
  { titre: 'Contact', colonnes: [{ cle: 'telephone', libelle: 'Téléphone' }, { cle: 'email', libelle: 'E-mail' }, { cle: 'adresse', libelle: 'Adresse' }] },
  { titre: 'Thèse', colonnes: [{ cle: 'equipe', libelle: "Équipe d'accueil" }, { cle: 'theme', libelle: 'Thème de thèse' }, { cle: 'directeur', libelle: 'Directeur de thèse' }, { cle: 'co_directeur', libelle: 'Co-directeur' }, { cle: 'co_encadrant', libelle: 'Co-encadrant' }] },
  { titre: 'Dossier', colonnes: [
    { cle: 'matricule', libelle: props.qui === 'candidats' ? 'N° candidat' : 'Matricule' },
    ...(props.qui === 'candidats' ? [{ cle: 'reference', libelle: 'Réf. dossier' }, { cle: 'decision', libelle: 'Décision du jury' }] : [{ cle: 'niveau', libelle: 'Niveau' }]),
    ...(parSeances.value ? [{ cle: 'audition', libelle: 'Date d\'audition' }] : []),
    { cle: 'boursier', libelle: 'Boursier' },
  ] },
  { titre: 'Identité et diplôme', colonnes: [{ cle: 'genre', libelle: 'Genre' }, { cle: 'naissance', libelle: 'Naissance' }, { cle: 'nationalite', libelle: 'Nationalité' }, { cle: 'piece', libelle: 'CIN ou passeport' }, { cle: 'diplome', libelle: 'Dernier diplôme' }, { cle: 'universite', libelle: 'Université' }] },
])
const proposees = computed(() => GROUPES.value.flatMap(g => g.colonnes.map(c => c.cle)))
const MODELES = computed(() => [
  { libelle: 'Contacts', colonnes: ['telephone', 'email', 'equipe', 'niveau'] },
  { libelle: 'Thèse et encadrement', colonnes: ['niveau', 'equipe', 'theme', 'directeur', 'co_directeur', 'co_encadrant'] },
  { libelle: 'Tout', colonnes: proposees.value },
].map(m => ({ ...m, colonnes: m.colonnes.filter(c => proposees.value.includes(c)) })))
const colonnes = ref<string[]>([])
const memesColonnes = (autres: string[]) => autres.length === colonnes.value.length && autres.every(c => colonnes.value.includes(c))
const cleColonnes = computed(() => `edgvm-liste-colonnes-${props.qui}`)
function relireColonnes() {
  let retenues: unknown = null
  try { retenues = JSON.parse(localStorage.getItem(cleColonnes.value) ?? 'null') }
  catch { /* stockage refusé ou illisible : colonnes habituelles */ }
  colonnes.value = Array.isArray(retenues) ? proposees.value.filter(c => retenues.includes(c)) : [...MODELES.value[1]!.colonnes]
}
function cocher(cle: string, coche: boolean | 'indeterminate') {
  colonnes.value = coche === true ? [...colonnes.value, cle] : colonnes.value.filter(c => c !== cle)
}
/* Au-delà, les textes du PDF deviennent petits */
const COLONNES_PDF = 8

watch(ouvert, (estOuvert) => {
  if (!estOuvert) return
  relireColonnes()
  if (props.seance) ordre.value = 'programme'
  else if (!ORDRES.value.some(o => o.cle === ordre.value)) ordre.value = 'nom'
  if (props.seance || parSeances.value) return
  if (props.cochees?.length) {
    if (props.choixSeul) choisies.value = []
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

const nombre = computed(() => parSeances.value ? resumeEvalues.value.nombre : mode.value === 'choix' && !props.seance ? choisies.value.length : props.total ?? 0)
function telecharger(format: 'pdf' | 'docx' | 'xlsx') {
  const query = new URLSearchParams({ qui: props.qui, ordre: ordre.value, titre: titre.value.trim() })
  ;['nom', ...colonnes.value].forEach(c => query.append('colonnes[]', c))
  try { localStorage.setItem(cleColonnes.value, JSON.stringify(colonnes.value)) }
  catch { /* stockage refusé : à recocher la prochaine fois */ }
  if (props.seance) query.append('seance', String(props.seance))
  else if (parSeances.value) {
    seancesEvaluees.value.forEach(id => query.append('evaluations[]', String(id)))
    niveauxEvalues.value.forEach(n => query.append('niveaux[]', n))
  }
  else if (mode.value === 'choix') choisies.value.forEach(p => query.append('ids[]', p.id))
  else for (const [cle, valeur] of Object.entries(props.filtres ?? {})) if (valeur !== undefined) query.append(cle, String(valeur))
  window.open(`/telechargements/liste-imprimable.${format}?${query}`, '_blank', 'noopener')
}
</script>

<template>
  <Dialog v-model:open="ouvert">
    <DialogContent class="max-h-[92dvh] overflow-y-auto sm:max-w-2xl lg:max-w-5xl">
      <DialogHeader>
        <DialogTitle>Exporter une liste</DialogTitle>
        <DialogDescription>Cochez les colonnes voulues. Le numéro et le nom y sont toujours, avec les logos et le QR code.</DialogDescription>
      </DialogHeader>

      <div class="grid items-start gap-x-8 gap-y-4 lg:grid-cols-2">
        <div class="grid min-w-0 gap-4">
          <ChampFormulaire libelle="Titre de la liste" pour="liste-titre" :aide="qui === 'doctorants' ? 'Laissez vide pour le titre proposé, ou écrivez le vôtre.' : 'Laissez vide pour le titre proposé.'">
            <Input id="liste-titre" v-model="titre" maxlength="100" autocomplete="off" :placeholder="titreParDefaut" />
          </ChampFormulaire>

          <ChoixSeancesEvaluees v-if="parSeances" v-model:seances="seancesEvaluees" v-model:niveaux="niveauxEvalues" @resume="v => resumeEvalues = v" />

          <fieldset v-if="!seance && !choixSeul && !parSeances" class="grid gap-2">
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

          <div v-if="!seance && !parSeances && mode === 'choix'" class="grid gap-2">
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
            <p v-else-if="texte.trim().length < 2" class="text-xs text-slate-500">Cherchez un nom, ou cochez des lignes dans la page puis « Exporter une liste ». Elles restent ici d'une page à l'autre.</p>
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

        <fieldset class="grid gap-3">
          <legend class="mb-2 text-sm font-medium">Colonnes <span class="font-normal text-slate-500">({{ colonnes.length + 2 }} avec le N° et le nom)</span></legend>
          <div class="flex flex-wrap gap-2">
            <Button v-for="m in MODELES" :key="m.libelle" type="button" size="sm" variant="outline" :aria-pressed="memesColonnes(m.colonnes)" :class="memesColonnes(m.colonnes) ? 'border-brand-500 bg-brand-50 text-brand-800' : ''" @click="colonnes = [...m.colonnes]">{{ m.libelle }}</Button>
          </div>
          <div class="grid grid-cols-2 gap-x-4 gap-y-3 rounded-md border border-gray-300 p-3 sm:grid-cols-4 lg:grid-cols-2">
            <div v-for="g in GROUPES" :key="g.titre" class="grid content-start gap-1.5" role="group" :aria-label="g.titre">
              <span class="text-xs font-semibold text-slate-500">{{ g.titre }}</span>
              <label v-for="c in g.colonnes" :key="c.cle" class="flex cursor-pointer items-start gap-2 text-sm leading-snug text-slate-700">
                <Checkbox class="mt-0.5" :model-value="colonnes.includes(c.cle)" @update:model-value="v => cocher(c.cle, v)" /> {{ c.libelle }}
              </label>
            </div>
          </div>
          <p v-if="colonnes.length > COLONNES_PDF" class="text-xs text-sun-800">Beaucoup de colonnes : l'Excel sera plus lisible que le PDF.</p>
          <p v-else-if="colonnes.includes('niveau')" class="text-xs text-slate-500">Si tous ont le même niveau, il s'écrit dans le titre, sans colonne.</p>
        </fieldset>
      </div>

      <DialogFooter class="sticky -bottom-6 z-10 -mx-6 -mb-6 flex-row border-t border-gray-200 bg-background px-6 py-4 *:flex-1 sm:*:flex-none">
        <Button variant="outline" :disabled="!nombre" @click="telecharger('xlsx')"><AppFichier nom="liste.xlsx" class="!h-5 !w-4" /> Excel</Button>
        <Button variant="outline" :disabled="!nombre" @click="telecharger('docx')"><AppFichier nom="liste.docx" class="!h-5 !w-4" /> Word</Button>
        <Button :disabled="!nombre" @click="telecharger('pdf')"><AppFichier nom="liste.pdf" class="!h-5 !w-4" /> PDF<template v-if="nombre"> ({{ nombre }})</template></Button>
      </DialogFooter>
    </DialogContent>
  </Dialog>
</template>
