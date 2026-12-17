<script setup lang="ts">
import { FileType, RotateCcw, Search, UserMinus, UserPlus } from '@lucide/vue'
import { useSessionStorage } from '@vueuse/core'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { Input } from '@/components/ui/input'
import { Skeleton } from '@/components/ui/skeleton'

/**
 * Indemnités de séance : les modérateurs (ou le jury d'une soutenance) des séances choisies, une ligne par personne,
 * en Word à faire signer (N°, nom et prénom, montant, émargement). Rien n'est enregistré ; la saisie reste dans l'onglet.
 */
definePageMeta({ roles: ['super_admin'] })
useHead({ title: 'Indemnités de séance' })

interface SeanceProposee { id: number, titre: string, type: string, type_libelle: string, date: string, heure_debut: string | null, lieu: string | null, personnes: number }
interface Personne { id: number, nom: string, titre: string | null, roles: string[], passages: number }

/* Mêmes limites que App\Support\IndemnitesSeance */
const TITRE = 'Indemnité de séance'
const MONTANT_MAX = 10_000_000
const SEANCES_MAX = 20

const api = useApi()
const route = useRoute()
const { data: reponse, status } = useDonnees('indemnites-seance', () => api<{ seances: SeanceProposee[], montant: number }>('/api/indemnites-seance'))
const seances = computed(() => reponse.value?.seances ?? [])

const vide = () => ({ seances: [] as number[], titre: TITRE, montant: 100_000 as number | string, montants: {} as Record<string, number | string>, retires: [] as number[] })
const etat = useSessionStorage('edgvm-indemnites-seance', vide(), { mergeDefaults: true })
/* Depuis une séance : /indemnites-seance?seance=12 */
const depuis = Number(route.query.seance)
if (Number.isInteger(depuis) && depuis > 0) etat.value = { ...vide(), seances: [depuis] }
function recommencer() {
  etat.value = vide()
}

const recherche = ref('')
const seancesAffichees = computed(() => seances.value.filter(s => contientMots([s.titre, s.type_libelle, s.lieu, formaterDate(s.date)], recherche.value)))
function basculer(id: number, coche: boolean | 'indeterminate') {
  etat.value.seances = coche === true ? [...new Set([...etat.value.seances, id])].slice(0, SEANCES_MAX) : etat.value.seances.filter(s => s !== id)
}

/* Personnes des séances choisies, relues à chaque changement */
const personnes = ref<Personne[]>([])
const chargement = ref(false)
let demande = 0
watch(() => [...etat.value.seances].sort().join(','), async (cle) => {
  const numero = ++demande
  if (!cle) {
    personnes.value = []
    return
  }
  chargement.value = true
  try {
    const query = new URLSearchParams()
    etat.value.seances.forEach(id => query.append('seances[]', String(id)))
    const { data } = await api<{ data: Personne[] }>(`/api/indemnites-seance/personnes?${query}`)
    if (numero === demande) personnes.value = data
  } catch (erreur) {
    if (numero === demande) toast.error(messageErreur(erreur))
  } finally {
    if (numero === demande) chargement.value = false
  }
}, { immediate: true })

const montantValide = (valeur: number | string) => valeur !== '' && Number.isInteger(Number(valeur)) && Number(valeur) >= 0 && Number(valeur) <= MONTANT_MAX
const montantCommun = computed(() => montantValide(etat.value.montant) ? Number(etat.value.montant) : null)
const montantDe = (p: Personne) => {
  const propre = etat.value.montants[p.id]
  return propre !== undefined && propre !== '' ? Number(propre) : montantCommun.value ?? 0
}
const retenues = computed(() => personnes.value.filter(p => !etat.value.retires.includes(p.id)))
const total = computed(() => retenues.value.reduce((somme, p) => somme + montantDe(p), 0))
const montantsValides = computed(() => retenues.value.every(p => etat.value.montants[p.id] === undefined || etat.value.montants[p.id] === '' || montantValide(etat.value.montants[p.id]!)))
function retirer(p: Personne, retire: boolean) {
  etat.value.retires = retire ? [...new Set([...etat.value.retires, p.id])] : etat.value.retires.filter(id => id !== p.id)
}

const titre = computed(() => etat.value.titre.replace(/\s+/g, ' ').trim())
const prete = computed(() => retenues.value.length > 0 && montantCommun.value !== null && montantsValides.value && !chargement.value)
const lien = computed(() => {
  const query = new URLSearchParams()
  etat.value.seances.forEach(id => query.append('seances[]', String(id)))
  if (titre.value) query.set('titre', titre.value)
  query.set('montant', String(montantCommun.value ?? 0))
  personnes.value.forEach((p) => {
    if (etat.value.retires.includes(p.id)) query.append('retires[]', String(p.id))
    else if (etat.value.montants[p.id] !== undefined && etat.value.montants[p.id] !== '') query.set(`montants[${p.id}]`, String(Number(etat.value.montants[p.id])))
  })
  return `/telechargements/indemnites-seance.docx?${query}`
})
</script>

<template>
  <div>
    <EnTetePage icone="paiements" titre="Indemnités de séance" description="Les modérateurs des séances choisies, avec leur montant : un état en Word à faire signer." />

    <div class="grid items-start gap-6 xl:grid-cols-[minmax(0,28rem)_minmax(0,1fr)]">
      <!-- Séances et réglages -->
      <section class="carte-app overflow-hidden" aria-label="Séances et montant">
        <div class="grid gap-5 px-5 py-5 sm:px-6">
          <ChampFormulaire libelle="Titre de l'état" pour="indemnite-titre">
            <Input id="indemnite-titre" v-model="etat.titre" maxlength="140" :placeholder="TITRE" autocomplete="off" />
          </ChampFormulaire>
          <ChampFormulaire libelle="Montant par personne" pour="indemnite-montant" :erreur="montantCommun === null ? 'Écrivez un montant en ariary, sans virgule.' : ''" aide="Modifiable pour une personne dans la liste." requis>
            <div class="flex items-center gap-2">
              <Input id="indemnite-montant" v-model="etat.montant" type="number" inputmode="numeric" min="0" :max="MONTANT_MAX" step="1000" class="w-40" :aria-invalid="montantCommun === null" />
              <span class="text-sm text-slate-500">Ar</span>
            </div>
          </ChampFormulaire>
        </div>

        <div class="bandeau-app flex items-center justify-between gap-3 px-5 sm:px-6">
          <span>Séances</span>
          <span v-if="etat.seances.length" class="normal-case">{{ etat.seances.length }} choisie{{ etat.seances.length > 1 ? 's' : '' }}</span>
        </div>
        <div v-if="seances.length > 6" class="border-b border-gray-200 px-5 py-3 sm:px-6">
          <div class="relative">
            <Search class="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" aria-hidden="true" />
            <Input v-model="recherche" type="search" placeholder="Titre, date ou lieu" class="pl-9" aria-label="Rechercher une séance" />
          </div>
        </div>
        <div v-if="status === 'pending' && !reponse" class="grid gap-3 px-5 py-4 sm:px-6">
          <Skeleton v-for="n in 5" :key="n" class="h-10" />
        </div>
        <ul v-else-if="seancesAffichees.length" class="max-h-[28rem] overflow-y-auto">
          <li v-for="s in seancesAffichees" :key="s.id" class="border-gray-200 not-last:border-b">
            <label class="flex cursor-pointer items-start gap-3 px-5 py-3 hover:bg-gray-50 sm:px-6" :class="etat.seances.includes(s.id) ? 'bg-brand-50/50' : ''">
              <Checkbox class="mt-0.5" :model-value="etat.seances.includes(s.id)" :disabled="!etat.seances.includes(s.id) && etat.seances.length >= SEANCES_MAX" @update:model-value="coche => basculer(s.id, coche)" />
              <span class="min-w-0 flex-1">
                <span class="block font-medium text-slate-800">{{ s.titre || s.type_libelle }}</span>
                <span class="block text-xs text-slate-500">{{ [formaterDate(s.date) + (s.heure_debut ? ` à ${s.heure_debut.replace(':', 'h')}` : ''), s.lieu].filter(Boolean).join(' · ') }}</span>
              </span>
              <span class="shrink-0 text-xs text-slate-500">{{ s.personnes }} pers.</span>
            </label>
          </li>
        </ul>
        <p v-else class="px-5 py-6 text-sm text-slate-500 sm:px-6">{{ recherche ? 'Aucune séance ne correspond.' : 'Aucune séance n\'a encore de modérateur.' }}</p>
      </section>

      <!-- Personnes de l'état -->
      <section class="carte-app @container/liste overflow-hidden" aria-label="Personnes à indemniser">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 px-5 py-3 sm:px-6">
          <h2 class="font-bold text-slate-700">{{ titre || TITRE }}</h2>
          <div class="flex flex-wrap gap-2">
            <Button type="button" variant="ghost" class="text-slate-500" @click="recommencer"><RotateCcw /> Réinitialiser</Button>
            <Button v-if="prete" as-child><a :href="lien" target="_blank" rel="noopener"><FileType /> Exporter en Word</a></Button>
            <Button v-else type="button" disabled><FileType /> Exporter en Word</Button>
          </div>
        </div>

        <div v-if="chargement && !personnes.length" class="grid gap-3 px-5 py-4 sm:px-6">
          <Skeleton v-for="n in 4" :key="n" class="h-9" />
        </div>
        <p v-else-if="!etat.seances.length" class="px-5 py-8 text-center text-sm text-slate-500 sm:px-6">Choisissez une ou plusieurs séances : leurs modérateurs s'affichent ici.</p>
        <p v-else-if="!personnes.length" class="px-5 py-8 text-center text-sm text-slate-500 sm:px-6">Aucun modérateur dans ces séances.</p>
        <div v-else :class="chargement ? 'opacity-60' : ''">
          <div class="bandeau-app grid grid-cols-[1.5rem_minmax(0,1fr)_2.25rem] @lg/liste:grid-cols-[2rem_minmax(0,1fr)_9.5rem_2.25rem] items-center gap-x-3 px-5 sm:px-6">
            <span>N°</span><span>Nom et prénom</span><span class="hidden text-right @lg/liste:block">Montant</span><span />
          </div>
          <ul>
            <li v-for="p in personnes" :key="p.id" class="grid grid-cols-[1.5rem_minmax(0,1fr)_2.25rem] @lg/liste:grid-cols-[2rem_minmax(0,1fr)_9.5rem_2.25rem] items-center gap-x-3 gap-y-1.5 border-gray-200 px-5 py-2.5 not-last:border-b sm:px-6" :class="etat.retires.includes(p.id) ? 'bg-gray-50 text-slate-400' : ''">
              <span class="row-start-1 text-sm text-slate-500">{{ etat.retires.includes(p.id) ? '' : retenues.indexOf(p) + 1 }}</span>
              <div class="row-start-1 min-w-0">
                <p class="truncate font-medium" :class="etat.retires.includes(p.id) ? 'line-through' : 'text-slate-800'">{{ p.nom }}</p>
                <p class="truncate text-xs text-slate-500">{{ p.roles.join(', ') }} · {{ p.passages }} passage{{ p.passages > 1 ? 's' : '' }}</p>
              </div>
              <div class="col-start-2 row-start-2 flex max-w-40 items-center gap-1.5 @lg/liste:col-start-3 @lg/liste:row-start-1 @lg/liste:max-w-none">
                <Input
                  v-model="etat.montants[p.id]"
                  type="number" inputmode="numeric" min="0" :max="MONTANT_MAX" step="1000"
                  :placeholder="String(montantCommun ?? '')" :disabled="etat.retires.includes(p.id)"
                  class="h-8 text-right" :aria-label="`Montant pour ${p.nom}`"
                  :aria-invalid="etat.montants[p.id] !== undefined && etat.montants[p.id] !== '' && !montantValide(etat.montants[p.id]!)"
                />
                <span class="text-xs text-slate-500">Ar</span>
              </div>
              <Button v-if="etat.retires.includes(p.id)" variant="ghost" size="icon-sm" class="col-start-3 row-start-1 text-slate-500 @lg/liste:col-start-4" :aria-label="`Remettre ${p.nom} sur l'état`" title="Remettre sur l'état" @click="retirer(p, false)"><UserPlus /></Button>
              <Button v-else variant="ghost" size="icon-sm" class="col-start-3 row-start-1 text-slate-500 hover:text-destructive @lg/liste:col-start-4" :aria-label="`Retirer ${p.nom} de l'état`" title="Retirer de l'état" @click="retirer(p, true)"><UserMinus /></Button>
            </li>
          </ul>
          <div class="flex items-center justify-between gap-x-3 border-t border-gray-300 bg-gray-50 px-5 py-3 font-semibold text-slate-800 sm:px-6 @lg/liste:grid @lg/liste:grid-cols-[2rem_minmax(0,1fr)_9.5rem_2.25rem]">
            <span class="hidden @lg/liste:block" /><span>Total ({{ retenues.length }} personne{{ retenues.length > 1 ? 's' : '' }})</span><span class="text-right @lg/liste:pe-6">{{ formaterMontant(total) }}</span><span class="hidden @lg/liste:block" />
          </div>
          <p class="px-5 py-3 text-xs text-slate-500 sm:px-6">Le Word reprend l'en-tête de l'École, les séances, une ligne par personne avec une case d'émargement, le total et la signature du directeur.</p>
        </div>
      </section>
    </div>
  </div>
</template>
