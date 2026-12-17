<script setup lang="ts">
import { FileType, RotateCcw, Search, UserMinus, UserPlus } from '@lucide/vue'
import { useSessionStorage } from '@vueuse/core'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { Input } from '@/components/ui/input'
import { Textarea } from '@/components/ui/textarea'
import { Skeleton } from '@/components/ui/skeleton'

/**
 * État de paiement des indemnités de séance : les modérateurs (ou le jury d'une soutenance) des séances choisies, une ligne par personne,
 * en Word à faire signer (N°, nom du bénéficiaire, PU en ariary, montant, CIN et émargement). Montant = PU x jours où la personne intervient.
 * Rien n'est enregistré ; la saisie reste dans l'onglet.
 */
definePageMeta({ roles: ['super_admin'] })
useHead({ title: 'Indemnités de séance' })

interface SeanceProposee { id: number, titre: string, type: string, type_libelle: string, date: string, heure_debut: string | null, lieu: string | null, personnes: number }
interface Personne { id: number, nom: string, titre: string | null, roles: string[], passages: number, jours: number }

/* Mêmes limites que App\Support\IndemnitesSeance */
const TITRE = 'ETAT DE PAIEMENT DE DEPENSE D\'INDEMNITE DES ENSEIGNANTS ET DES PAT DURANT LA JOURNEE PORTE OUVERTE DE L\'EDGVM'
const MONTANT_MAX = 10_000_000
const JOURS_MAX = 31
const SEANCES_MAX = 20

const api = useApi()
const route = useRoute()
const { data: reponse, status } = useDonnees('indemnites-seance', () => api<{ seances: SeanceProposee[], montant: number, titre: string }>('/api/indemnites-seance'))
const seances = computed(() => reponse.value?.seances ?? [])

const vide = () => ({ seances: [] as number[], titre: reponse.value?.titre ?? TITRE, periode: '', montant: reponse.value?.montant ?? 100_000 as number | string, montants: {} as Record<string, number | string>, jours: {} as Record<string, number | string>, retires: [] as number[] })
const etat = useSessionStorage('edgvm-indemnites-seance-2', vide(), { mergeDefaults: true })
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

/* Période tirée des dates des séances choisies, comme IndemnitesSeance::periodeDes */
const periodeSeances = computed(() => {
  const dates = seances.value.filter(s => etat.value.seances.includes(s.id)).map(s => new Date(`${s.date}T00:00:00`)).sort((a, b) => a.getTime() - b.getTime())
  if (!dates.length) return ''
  const [debut, fin] = [dates[0]!, dates[dates.length - 1]!]
  const jour = (d: Date) => d.getDate() === 1 ? '1er' : String(d.getDate())
  const mois = (d: Date) => new Intl.DateTimeFormat('fr-FR', { month: 'long' }).format(d)
  const memeMois = debut.getMonth() === fin.getMonth() && debut.getFullYear() === fin.getFullYear()
  const texte = debut.getTime() === fin.getTime()
    ? `le ${jour(debut)} ${mois(debut)} ${debut.getFullYear()}`
    : memeMois
      ? `du ${jour(debut)} au ${jour(fin)} ${mois(fin)} ${fin.getFullYear()}`
      : debut.getFullYear() === fin.getFullYear()
        ? `du ${jour(debut)} ${mois(debut)} au ${jour(fin)} ${mois(fin)} ${fin.getFullYear()}`
        : `du ${jour(debut)} ${mois(debut)} ${debut.getFullYear()} au ${jour(fin)} ${mois(fin)} ${fin.getFullYear()}`
  return texte.toLocaleUpperCase('fr-FR')
})

const montantValide = (valeur: number | string) => valeur !== '' && Number.isInteger(Number(valeur)) && Number(valeur) >= 0 && Number(valeur) <= MONTANT_MAX
const montantCommun = computed(() => montantValide(etat.value.montant) ? Number(etat.value.montant) : null)
const montantDe = (p: Personne) => {
  const propre = etat.value.montants[p.id]
  return propre !== undefined && propre !== '' ? Number(propre) : montantCommun.value ?? 0
}
const joursValides = (valeur: number | string) => Number.isInteger(Number(valeur)) && Number(valeur) >= 1 && Number(valeur) <= JOURS_MAX
const joursDe = (p: Personne) => {
  const propre = etat.value.jours[p.id]
  return propre !== undefined && propre !== '' && joursValides(propre) ? Number(propre) : p.jours
}
const totalDe = (p: Personne) => montantDe(p) * joursDe(p)
const retenues = computed(() => personnes.value.filter(p => !etat.value.retires.includes(p.id)))
const total = computed(() => retenues.value.reduce((somme, p) => somme + totalDe(p), 0))
const vide_ = (valeur: number | string | undefined) => valeur === undefined || valeur === ''
const montantsValides = computed(() => retenues.value.every(p => (vide_(etat.value.montants[p.id]) || montantValide(etat.value.montants[p.id]!)) && (vide_(etat.value.jours[p.id]) || joursValides(etat.value.jours[p.id]!))))
function retirer(p: Personne, retire: boolean) {
  etat.value.retires = retire ? [...new Set([...etat.value.retires, p.id])] : etat.value.retires.filter(id => id !== p.id)
}

const titre = computed(() => etat.value.titre.replace(/\s+/g, ' ').trim())
const prete = computed(() => retenues.value.length > 0 && montantCommun.value !== null && montantsValides.value && !chargement.value)
const lien = computed(() => {
  const query = new URLSearchParams()
  etat.value.seances.forEach(id => query.append('seances[]', String(id)))
  if (titre.value) query.set('titre', titre.value)
  if (etat.value.periode.trim()) query.set('periode', etat.value.periode.replace(/\s+/g, ' ').trim())
  query.set('montant', String(montantCommun.value ?? 0))
  personnes.value.forEach((p) => {
    if (etat.value.retires.includes(p.id)) query.append('retires[]', String(p.id))
    else {
      if (!vide_(etat.value.montants[p.id])) query.set(`montants[${p.id}]`, String(Number(etat.value.montants[p.id])))
      if (!vide_(etat.value.jours[p.id]) && Number(etat.value.jours[p.id]) !== p.jours) query.set(`jours[${p.id}]`, String(Number(etat.value.jours[p.id])))
    }
  })
  return `/telechargements/indemnites-seance.docx?${query}`
})
</script>

<template>
  <div>
    <EnTetePage icone="paiements" titre="Indemnités de séance" description="Les modérateurs des séances choisies : un état de paiement en Word, à faire signer avec le numéro de CIN." />

    <div class="grid items-start gap-6 xl:grid-cols-[minmax(0,28rem)_minmax(0,1fr)]">
      <!-- Séances et réglages -->
      <section class="carte-app overflow-hidden" aria-label="Séances et montant">
        <div class="grid gap-5 px-5 py-5 sm:px-6">
          <ChampFormulaire libelle="Titre ou objet" pour="indemnite-titre" aide="Imprimé en majuscules.">
            <Textarea id="indemnite-titre" v-model="etat.titre" rows="3" maxlength="250" :placeholder="TITRE" />
          </ChampFormulaire>
          <ChampFormulaire libelle="Période" pour="indemnite-periode" :aide="etat.periode.trim() ? '' : 'Vide : tirée des dates des séances choisies.'">
            <Input id="indemnite-periode" v-model="etat.periode" maxlength="120" :placeholder="periodeSeances || 'DU 16 AU 17 DÉCEMBRE 2026'" autocomplete="off" />
          </ChampFormulaire>
          <ChampFormulaire libelle="PU par personne et par jour" pour="indemnite-montant" :erreur="montantCommun === null ? 'Écrivez un montant en ariary, sans virgule.' : ''" aide="Prix unitaire, modifiable pour une personne dans la liste." requis>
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
          <h2 class="min-w-60 flex-1 text-sm font-bold uppercase text-slate-700">{{ titre || TITRE }}<span v-if="etat.periode.trim() || periodeSeances" class="block">{{ etat.periode.trim() || periodeSeances }}</span></h2>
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
          <div class="bandeau-app grid grid-cols-[1.5rem_minmax(0,1fr)_2.25rem] @2xl/liste:grid-cols-[2rem_minmax(0,1fr)_8.5rem_4.75rem_7.5rem_2.25rem] items-center gap-x-3 px-5 sm:px-6">
            <span>N°</span><span>Nom du bénéficiaire</span>
            <span class="hidden text-right @2xl/liste:block">PU en Ariary</span><span class="hidden text-center @2xl/liste:block">Jours</span><span class="hidden text-right @2xl/liste:block">Montant</span><span />
          </div>
          <ul>
            <li v-for="p in personnes" :key="p.id" class="grid grid-cols-[1.5rem_minmax(0,1fr)_2.25rem] @2xl/liste:grid-cols-[2rem_minmax(0,1fr)_8.5rem_4.75rem_7.5rem_2.25rem] items-center gap-x-3 gap-y-1.5 border-gray-200 px-5 py-2.5 not-last:border-b sm:px-6" :class="etat.retires.includes(p.id) ? 'bg-gray-50 text-slate-400' : ''">
              <span class="row-start-1 text-sm text-slate-500">{{ etat.retires.includes(p.id) ? '' : retenues.indexOf(p) + 1 }}</span>
              <div class="row-start-1 min-w-0">
                <p class="truncate font-medium" :class="etat.retires.includes(p.id) ? 'line-through' : 'text-slate-800'">{{ p.nom }}</p>
                <p class="truncate text-xs text-slate-500">{{ p.roles.join(', ') }} · {{ p.passages }} passage{{ p.passages > 1 ? 's' : '' }}</p>
              </div>
              <!-- Sur une carte étroite : PU, jours et montant sous le nom -->
              <div class="col-start-2 row-start-2 flex flex-wrap items-center gap-x-3 gap-y-1.5 @2xl/liste:contents">
                <Input
                  v-model="etat.montants[p.id]"
                  type="number" inputmode="numeric" min="0" :max="MONTANT_MAX" step="1000"
                  :placeholder="String(montantCommun ?? '')" :disabled="etat.retires.includes(p.id)"
                  class="h-8 w-28 text-right @2xl/liste:row-start-1 @2xl/liste:w-full" :aria-label="`PU en ariary pour ${p.nom}`" title="PU en ariary"
                  :aria-invalid="!vide_(etat.montants[p.id]) && !montantValide(etat.montants[p.id]!)"
                />
                <label class="flex items-center gap-1.5 text-xs text-slate-500 @2xl/liste:row-start-1">
                  <span class="@2xl/liste:sr-only">x</span>
                  <Input
                    v-model="etat.jours[p.id]"
                    type="number" inputmode="numeric" min="1" :max="JOURS_MAX"
                    :placeholder="String(p.jours)" :disabled="etat.retires.includes(p.id)"
                    class="h-8 w-14 text-center @2xl/liste:w-full" :aria-label="`Nombre de jours pour ${p.nom}`" title="Nombre de jours"
                    :aria-invalid="!vide_(etat.jours[p.id]) && !joursValides(etat.jours[p.id]!)"
                  />
                  <span class="@2xl/liste:sr-only">jour{{ joursDe(p) > 1 ? 's' : '' }}</span>
                </label>
                <span class="text-sm font-medium tabular-nums @2xl/liste:row-start-1 @2xl/liste:text-right" :class="etat.retires.includes(p.id) ? '' : 'text-slate-800'">{{ formaterMontant(totalDe(p)) }}</span>
              </div>
              <Button v-if="etat.retires.includes(p.id)" variant="ghost" size="icon-sm" class="col-start-3 row-start-1 text-slate-500 @2xl/liste:col-start-6" :aria-label="`Remettre ${p.nom} sur l'état`" title="Remettre sur l'état" @click="retirer(p, false)"><UserPlus /></Button>
              <Button v-else variant="ghost" size="icon-sm" class="col-start-3 row-start-1 text-slate-500 hover:text-destructive @2xl/liste:col-start-6" :aria-label="`Retirer ${p.nom} de l'état`" title="Retirer de l'état" @click="retirer(p, true)"><UserMinus /></Button>
            </li>
          </ul>
          <div class="flex items-center justify-between gap-x-3 border-t border-gray-300 bg-gray-50 px-5 py-3 font-semibold text-slate-800 sm:px-6 @2xl/liste:grid @2xl/liste:grid-cols-[2rem_minmax(0,1fr)_8.5rem_4.75rem_7.5rem_2.25rem]">
            <span class="hidden @2xl/liste:block" /><span class="@2xl/liste:col-span-3">Total ({{ retenues.length }} personne{{ retenues.length > 1 ? 's' : '' }})</span><span class="text-right tabular-nums">{{ formaterMontant(total) }}</span><span class="hidden @2xl/liste:block" />
          </div>
          <p class="px-5 py-3 text-xs text-slate-500 sm:px-6">Montant = PU x jours où la personne intervient parmi les séances choisies. Le Word reprend l'en-tête de l'École, le titre, la période, une ligne par personne avec une case pour la CIN et l'émargement, le total, « Arrêté le présent état à la somme de » (en lettres) et la signature du directeur.</p>
        </div>
      </section>
    </div>
  </div>
</template>
