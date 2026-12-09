<script setup lang="ts">
import { ArrowLeft, Loader2, Search, UserCheck, UserPlus, X } from '@lucide/vue'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import type { Doctorant } from '~/types'

/**
 * Membres de la commission de lecture d'un doctorant, choisis dans le répertoire des membres d'équipe.
 * Une personne absente se saisit librement (grade, nom, e-mail, équipe) et rejoint le répertoire.
 */
interface Personne { id: number, nom_avec_titre: string, fonction_libelle: string, equipe: { sigle: string } | null, email: string | null }

const props = defineProps<{ doctorant: Doctorant }>()
const ouvert = defineModel<boolean>('open', { default: false })
const emit = defineEmits<{ enregistre: [] }>()

const api = useApi()
const { equipes } = useReferentiels()
const GRADES: [string, string][] = [
  ['Pr', 'Pr (Professeur)'],
  ['Professeur Titulaire', 'Professeur Titulaire'],
  ['Dr', 'Dr (Docteur)'],
  ['Maître de conférences', 'Maître de conférences'],
  ['M.', 'M.'],
  ['Mme', 'Mme'],
]
const equipe = ref('toutes')
const recherche = ref('')
const personnes = ref<Personne[]>([])
/** Personnes choisies : id => nom affiché (gardées même hors de la liste filtrée) */
const choisis = ref(new Map<number, string>())
const chargement = ref(false)
const envoi = ref(false)
const saisieLibre = ref(false)
const nouveau = reactive({ titre: '', nom: '', email: '', equipe_accueil_id: 'aucune' })
const erreurs = ref<Record<string, string>>({})

let minuterie: ReturnType<typeof setTimeout> | undefined
async function charger() {
  chargement.value = true
  try {
    const query = new URLSearchParams({ par_page: '100' })
    if (equipe.value !== 'toutes') query.append('equipe', equipe.value)
    if (recherche.value.trim()) query.append('recherche', recherche.value.trim())
    personnes.value = (await api<{ data: Personne[] }>(`/api/membres-equipe?${query.toString()}`)).data
  }
  catch (e) {
    toast.error(messageErreur(e))
  }
  finally {
    chargement.value = false
  }
}
watch(equipe, charger)
watch(recherche, () => {
  clearTimeout(minuterie)
  minuterie = setTimeout(charger, 250)
})
watch(ouvert, (estOuvert) => {
  if (!estOuvert) return
  choisis.value = new Map((props.doctorant.these?.commission ?? []).map(m => [m.id, m.nom_avec_titre]))
  erreurs.value = {}
  saisieLibre.value = false
  recherche.value = ''
  const id = props.doctorant.equipe?.id
  equipe.value = id ? String(id) : 'toutes'
  Object.assign(nouveau, { titre: '', nom: '', email: '', equipe_accueil_id: 'aucune' })
  charger()
}, { immediate: true })

function basculer(p: Personne, coche: boolean | 'indeterminate') {
  const copie = new Map(choisis.value)
  if (coche === true) copie.set(p.id, p.nom_avec_titre)
  else copie.delete(p.id)
  choisis.value = copie
}
function retirer(id: number) {
  const copie = new Map(choisis.value)
  copie.delete(id)
  choisis.value = copie
}
function ouvrirSaisieLibre() {
  saisieLibre.value = true
  erreurs.value = {}
  if (!nouveau.nom && recherche.value.trim()) nouveau.nom = recherche.value.trim()
}

async function enregistrer() {
  envoi.value = true
  erreurs.value = {}
  try {
    const reponse = await api<{ message: string }>(`/api/doctorants/${props.doctorant.id}/commission-lecture`, {
      method: 'PUT',
      body: {
        membres: [...choisis.value.keys()],
        ...(saisieLibre.value ? { nouveau: { ...nouveau, equipe_accueil_id: nouveau.equipe_accueil_id === 'aucune' ? null : Number(nouveau.equipe_accueil_id) } } : {}),
      },
    })
    toast.success(reponse.message)
    emit('enregistre')
    ouvert.value = false
  }
  catch (e) {
    erreurs.value = Object.fromEntries(Object.entries(erreursDeValidation(e)).map(([champ, message]) => [champ.replace(/^nouveau\./, ''), message]))
    if (!Object.keys(erreurs.value).length) toast.error(messageErreur(e))
  }
  finally {
    envoi.value = false
  }
}
</script>

<template>
  <Dialog v-model:open="ouvert">
    <DialogContent class="flex max-h-[90dvh] flex-col sm:max-w-2xl">
      <DialogHeader>
        <DialogTitle>Commission de lecture</DialogTitle>
        <DialogDescription>{{ doctorant.nom_complet }}. Les membres recevront le livre déposé par e-mail quand vous les informerez.</DialogDescription>
      </DialogHeader>

      <div v-if="choisis.size" class="flex flex-wrap gap-1.5">
        <span v-for="[id, nom] in choisis" :key="id" class="inline-flex items-center gap-1 rounded bg-brand-50 py-0.5 ps-2 pe-1 text-xs font-medium text-brand-800">
          {{ nom }}
          <button type="button" class="rounded p-0.5 hover:bg-white" :aria-label="`Retirer ${nom}`" @click="retirer(id)"><X class="size-3" /></button>
        </span>
      </div>
      <p v-else-if="erreurs.membres" class="text-sm text-destructive">{{ erreurs.membres }}</p>

      <div v-if="!saisieLibre" class="grid grid-cols-[minmax(0,1fr)_10rem] gap-2">
        <div class="relative">
          <Search class="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" />
          <Input v-model="recherche" type="search" placeholder="Nom" class="pl-9" aria-label="Rechercher une personne" />
        </div>
        <Select v-model="equipe">
          <SelectTrigger class="w-full" aria-label="Équipe"><SelectValue /></SelectTrigger>
          <SelectContent>
            <SelectItem value="toutes">Toutes les EAD</SelectItem>
            <SelectItem value="sans">Extérieurs</SelectItem>
            <SelectItem v-for="e in equipes" :key="e.id" :value="String(e.id)">{{ e.sigle }}</SelectItem>
          </SelectContent>
        </Select>
      </div>

      <form v-if="saisieLibre" id="form-commission-libre" class="grid gap-4 rounded-md border p-4" novalidate @submit.prevent="enregistrer">
        <div class="flex items-center justify-between gap-2">
          <p class="text-sm font-semibold text-slate-700">Saisie libre</p>
          <button type="button" class="inline-flex items-center gap-1 whitespace-nowrap text-sm font-medium text-brand-700 hover:underline" @click="saisieLibre = false">
            <ArrowLeft class="size-4" /> Revenir à la liste
          </button>
        </div>
        <div class="grid gap-4 sm:grid-cols-[11rem_minmax(0,1fr)]">
          <ChampFormulaire libelle="Grade" pour="commission-titre" :erreur="erreurs.titre" requis>
            <Select v-model="nouveau.titre">
              <SelectTrigger id="commission-titre" class="w-full"><SelectValue placeholder="Choisir" /></SelectTrigger>
              <SelectContent>
                <SelectItem v-for="[valeur, libelle] in GRADES" :key="valeur" :value="valeur">{{ libelle }}</SelectItem>
              </SelectContent>
            </Select>
          </ChampFormulaire>
          <ChampFormulaire libelle="Nom complet" pour="commission-nom" :erreur="erreurs.nom" requis>
            <Input id="commission-nom" v-model="nouveau.nom" placeholder="RAKOTO Jean" maxlength="255" autocomplete="off" />
          </ChampFormulaire>
        </div>
        <div class="grid gap-4 sm:grid-cols-[minmax(0,1fr)_11rem]">
          <ChampFormulaire libelle="E-mail" pour="commission-email" :erreur="erreurs.email" requis>
            <Input id="commission-email" v-model="nouveau.email" type="email" placeholder="jean.rakoto@exemple.mg" maxlength="190" autocomplete="off" />
          </ChampFormulaire>
          <ChampFormulaire libelle="Équipe d'accueil" pour="commission-equipe" :erreur="erreurs.equipe_accueil_id">
            <Select v-model="nouveau.equipe_accueil_id">
              <SelectTrigger id="commission-equipe" class="w-full"><SelectValue /></SelectTrigger>
              <SelectContent>
                <SelectItem value="aucune">Aucune (extérieur)</SelectItem>
                <SelectItem v-for="e in equipes" :key="e.id" :value="String(e.id)">{{ e.sigle }}</SelectItem>
              </SelectContent>
            </Select>
          </ChampFormulaire>
        </div>
        <p class="text-xs text-slate-500">
          Elle sera ajoutée aux <NuxtLink to="/membres-equipe" class="font-medium text-brand-700 hover:underline">membres d'équipe</NuxtLink>. Si l'adresse e-mail est déjà connue, la personne existante est reprise.
        </p>
      </form>

      <div v-else class="min-h-0 flex-1 overflow-y-auto rounded-md border">
        <p v-if="chargement && !personnes.length" class="flex items-center justify-center gap-2 px-3 py-6 text-sm text-slate-400"><Loader2 class="size-4 animate-spin" /> Chargement...</p>
        <ul v-else class="divide-y">
          <li v-for="p in personnes" :key="p.id" class="flex items-start gap-3 px-3 py-2.5">
            <Checkbox :model-value="choisis.has(p.id)" :aria-label="`Choisir ${p.nom_avec_titre}`" class="mt-0.5" @update:model-value="v => basculer(p, v)" />
            <div class="min-w-0 flex-1">
              <p class="text-sm font-semibold text-slate-700">
                {{ p.nom_avec_titre }}
                <span class="ms-1 text-xs font-normal text-slate-400">{{ [p.fonction_libelle, p.equipe?.sigle ?? 'Extérieur'].join(', ') }}</span>
              </p>
              <p v-if="!p.email" class="text-xs text-sun-700">Sans e-mail : ne pourra pas être informé.</p>
            </div>
          </li>
          <li v-if="!personnes.length" class="px-3 py-6 text-center text-sm text-slate-400">Aucune personne trouvée.</li>
          <li>
            <button type="button" class="flex w-full items-center gap-2 px-3 py-2.5 text-sm font-medium text-brand-700 hover:bg-gray-50" @click="ouvrirSaisieLibre">
              <UserPlus class="size-4" /> Personne absente de la liste : saisie libre
            </button>
          </li>
        </ul>
      </div>

      <DialogFooter>
        <Button variant="outline" @click="ouvert = false">Annuler</Button>
        <Button :disabled="envoi" @click="enregistrer">
          <Loader2 v-if="envoi" class="animate-spin" /><UserCheck v-else />
          Enregistrer la commission ({{ choisis.size + (saisieLibre ? 1 : 0) }})
        </Button>
      </DialogFooter>
    </DialogContent>
  </Dialog>
</template>
