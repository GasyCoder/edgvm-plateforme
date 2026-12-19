<script setup lang="ts">
import { Loader2, UserRound } from '@lucide/vue'
import { Input } from '@/components/ui/input'
import type { MembreEquipe } from '~/types'

/**
 * Nom d'une personne choisie dans les membres d'équipe (« Pr RAKOTO Jean »), avec recherche en tapant.
 * Une personne absente du répertoire peut être écrite librement.
 */
/** `sansTitre` : n'écrit que le nom, le grade a son propre champ ; `choisi` donne la personne prise dans le répertoire */
const props = defineProps<{ id?: string, sansTitre?: boolean }>()
const emit = defineEmits<{ choisi: [personne: MembreEquipe] }>()
const valeur = defineModel<string>({ default: '' })

const api = useApi()
const ouvert = ref(false)
const personnes = ref<MembreEquipe[]>([])
const chargement = ref(false)
const actif = ref(-1)
let minuterie: ReturnType<typeof setTimeout> | undefined
let requete = 0

async function chercher() {
  const numero = ++requete
  chargement.value = true
  try {
    const query = new URLSearchParams({ par_page: '20' })
    if (valeur.value.trim()) query.append('recherche', valeur.value.trim())
    const resultat = (await api<{ data: MembreEquipe[] }>(`/api/membres-equipe?${query.toString()}`)).data
    if (numero === requete) {
      personnes.value = resultat
      actif.value = -1
    }
  }
  catch {
    personnes.value = []
  }
  finally {
    if (numero === requete) chargement.value = false
  }
}
function saisir() {
  ouvert.value = true
  clearTimeout(minuterie)
  minuterie = setTimeout(chercher, 250)
}
function ouvrir() {
  ouvert.value = true
  chercher()
}
function choisir(p: MembreEquipe) {
  valeur.value = props.sansTitre ? p.nom : p.nom_avec_titre
  ouvert.value = false
  emit('choisi', p)
}
function clavier(e: KeyboardEvent) {
  if (!ouvert.value || !personnes.value.length) return
  if (e.key === 'ArrowDown') {
    e.preventDefault()
    actif.value = (actif.value + 1) % personnes.value.length
  }
  else if (e.key === 'ArrowUp') {
    e.preventDefault()
    actif.value = (actif.value - 1 + personnes.value.length) % personnes.value.length
  }
  else if (e.key === 'Enter' && actif.value >= 0) {
    e.preventDefault()
    choisir(personnes.value[actif.value]!)
  }
  else if (e.key === 'Escape') {
    e.stopPropagation()
    ouvert.value = false
  }
}
</script>

<template>
  <div class="relative">
    <Input
      :id="id"
      v-model="valeur"
      autocomplete="off"
      placeholder="Rechercher dans les membres d'équipe ou écrire le nom"
      role="combobox"
      :aria-expanded="ouvert"
      @focus="ouvrir"
      @input="saisir"
      @blur="ouvert = false"
      @keydown="clavier"
    />
    <ul v-if="ouvert" class="absolute inset-x-0 top-full z-50 mt-1 max-h-56 overflow-y-auto rounded-md border bg-white py-1 text-sm shadow-md" role="listbox">
      <li v-if="chargement && !personnes.length" class="flex items-center gap-2 px-3 py-2 text-slate-400"><Loader2 class="size-4 animate-spin" /> Recherche...</li>
      <li
        v-for="(p, i) in personnes"
        :key="p.id"
        role="option"
        :aria-selected="i === actif"
        class="flex cursor-pointer items-center gap-2 px-3 py-2"
        :class="i === actif ? 'bg-brand-50' : 'hover:bg-gray-50'"
        @mousedown.prevent="choisir(p)"
      >
        <UserRound class="size-4 flex-none text-slate-400" />
        <span class="min-w-0 flex-1 truncate font-medium text-slate-700">{{ p.nom_avec_titre }}</span>
        <span class="text-xs text-slate-400">{{ p.equipe?.sigle ?? 'Extérieur' }}</span>
      </li>
      <li v-if="!chargement && !personnes.length" class="px-3 py-2 text-slate-400">
        Absent des membres d'équipe : le nom sera écrit tel quel.
      </li>
    </ul>
  </div>
</template>
