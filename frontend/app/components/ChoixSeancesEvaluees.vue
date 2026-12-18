<script setup lang="ts">
import { Checkbox } from '@/components/ui/checkbox'
import type { SeanceEvaluee } from '~/types'

/**
 * Doctorants déjà évalués à mettre dans une liste (DialogueListe, depuis Évaluations) : séances groupées par mois, puis niveaux.
 * Donne aussi leur nombre et le titre proposé, le même que ListeDoctorants::titreEvaluations côté serveur.
 */
const seances = defineModel<number[]>('seances', { required: true })
const niveaux = defineModel<string[]>('niveaux', { required: true })
const emit = defineEmits<{ resume: [valeur: { nombre: number, titre: string }] }>()

const api = useApi()
const { data, status, error, refresh } = useDonnees('evaluations-seances', () => api<{ data: SeanceEvaluee[] }>('/api/evaluations/seances'))
const toutes = computed(() => data.value?.data ?? [])
const compter = (s: SeanceEvaluee, seulement?: string[]) => Object.entries(s.niveaux).reduce((total, [niveau, n]) => !seulement || seulement.includes(niveau) ? total + n : total, 0)

const enMois = new Intl.DateTimeFormat('fr-FR', { month: 'long', year: 'numeric' })
const moisDe = (jour: string) => enMois.format(new Date(`${jour}T00:00:00`))
const groupes = computed(() => {
  const mois = new Map<string, SeanceEvaluee[]>()
  for (const s of toutes.value) {
    const cle = s.id === 0 ? 'Hors séance' : moisDe(s.dates[0]!)
    mois.set(cle, [...(mois.get(cle) ?? []), s])
  }
  return [...mois].map(([libelle, liste]) => ({ libelle: libelle.charAt(0).toUpperCase() + libelle.slice(1), liste, ids: liste.map(s => s.id) }))
})
function etat(ids: number[]): boolean | 'indeterminate' {
  const cochees = ids.filter(id => seances.value.includes(id)).length
  return cochees === ids.length ? true : cochees ? 'indeterminate' : false
}
function cocher(ids: number[], valeur: boolean | 'indeterminate') {
  const autres = seances.value.filter(id => !ids.includes(id))
  seances.value = valeur === true ? [...autres, ...ids] : autres
}

/* Niveaux présents dans les séances cochées ; tous retenus tant qu'aucun n'est décoché */
const choisies = computed(() => toutes.value.filter(s => seances.value.includes(s.id)))
const presents = computed(() => ['D1', 'D2', 'D3'].map(n => ({ niveau: n, nombre: choisies.value.reduce((total, s) => total + (s.niveaux[n] ?? 0), 0) })).filter(n => n.nombre))
watch(() => presents.value.map(n => n.niveau).join(), () => { niveaux.value = presents.value.map(n => n.niveau) })
function cocherNiveau(niveau: string, valeur: boolean | 'indeterminate') {
  niveaux.value = valeur === true ? [...niveaux.value, niveau].sort() : niveaux.value.filter(n => n !== niveau)
}

const EN_LETTRES: Record<string, string> = { D1: ' en première année', D2: ' en deuxième année', D3: ' en troisième année' }
const resume = computed(() => {
  const gardees = choisies.value.filter(s => compter(s, niveaux.value))
  const gardes = presents.value.map(n => n.niveau).filter(n => niveaux.value.includes(n))
  const retardataires = gardees.length > 0 && gardees.every(s => s.retardataires)
  const jours = [...new Set(gardees.flatMap(s => s.dates))]
  const mois = [...new Set(jours.map(moisDe))]
  const qui = retardataires ? ' retardataires' : gardes.length === 1 ? EN_LETTRES[gardes[0]!] : gardes.length === 2 ? ` en ${gardes.join(' et ')}` : ''
  const quoi = !retardataires && gardees.length && gardees.every(s => s.avancement) ? ', état d\'avancement' : ''
  const quand = jours.length === 1 ? `, ${formaterDate(jours[0])}` : mois.length === 1 ? `, ${mois[0]}` : ''
  return { nombre: gardees.reduce((total, s) => total + compter(s, niveaux.value), 0), titre: `Liste des doctorants${qui}${quoi}${quand}` }
})
watch(resume, valeur => emit('resume', valeur), { immediate: true })
</script>

<template>
  <fieldset class="grid min-w-0 gap-2">
    <legend class="mb-2 text-sm font-medium">Doctorants évalués pendant</legend>
    <div v-if="toutes.length" class="max-h-72 divide-y divide-gray-200 overflow-y-auto rounded-md border border-gray-300">
      <div v-for="g in groupes" :key="g.libelle" role="group" :aria-label="g.libelle">
        <label class="flex cursor-pointer items-center gap-2.5 bg-gray-50 px-3 py-2 text-sm font-semibold text-slate-700">
          <Checkbox :model-value="etat(g.ids)" @update:model-value="v => cocher(g.ids, v)" />
          <span class="flex-1">{{ g.libelle }}</span>
          <span class="font-normal tabular-nums text-slate-500">{{ g.liste.reduce((total, s) => total + compter(s), 0) }}</span>
        </label>
        <label v-for="s in g.liste.filter(s => s.id !== 0)" :key="s.id" class="flex cursor-pointer items-start gap-2.5 border-t border-gray-100 py-2 pl-6 pr-3 text-sm hover:bg-gray-50">
          <Checkbox class="mt-0.5" :model-value="seances.includes(s.id)" @update:model-value="v => cocher([s.id], v)" />
          <span class="min-w-0 flex-1">
            <span class="block font-medium text-slate-800">{{ s.dates.map(formaterDate).join(', ') }}</span>
            <span class="block text-xs text-slate-500">{{ s.titre }}</span>
            <span v-if="s.programmes && s.programmes > compter(s)" class="block text-xs text-sun-800">{{ s.programmes - compter(s) }} programmé{{ s.programmes - compter(s) > 1 ? 's' : '' }} sans évaluation, pas dans la liste</span>
          </span>
          <span class="tabular-nums text-slate-500">{{ compter(s) }}</span>
        </label>
      </div>
    </div>
    <p v-else-if="error" class="text-sm text-destructive">{{ messageErreur(error) }} <button type="button" class="font-semibold underline" @click="refresh()">Réessayer</button></p>
    <p v-else-if="data && status !== 'pending'" class="text-sm text-slate-500">Aucun doctorant évalué pour le moment.</p>
    <div v-else class="grid gap-2 rounded-md border border-gray-200 p-3" aria-busy="true">
      <div v-for="n in 4" :key="n" class="h-5 animate-pulse rounded bg-gray-100" />
    </div>

    <div v-if="presents.length > 1" class="flex flex-wrap items-center gap-x-5 gap-y-2 text-sm" role="group" aria-label="Niveaux">
      <span class="font-medium">Niveaux</span>
      <label v-for="n in presents" :key="n.niveau" class="flex cursor-pointer items-center gap-2 text-slate-700">
        <Checkbox :model-value="niveaux.includes(n.niveau)" @update:model-value="v => cocherNiveau(n.niveau, v)" /> {{ n.niveau }} <span class="text-slate-500">({{ n.nombre }})</span>
      </label>
    </div>
  </fieldset>
</template>
