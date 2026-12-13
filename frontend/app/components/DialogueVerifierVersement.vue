<script setup lang="ts">
import { CircleCheck, Loader2, Pencil, Plus, TriangleAlert } from '@lucide/vue'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Skeleton } from '@/components/ui/skeleton'
import { Textarea } from '@/components/ui/textarea'
import type { DeclarationVersement, Finances, Paiement, Ressource } from '~/types'

/**
 * Reçu envoyé par un doctorant : la photo en grand à côté de ce qu'il a déclaré, puis les frais réglés par ce versement.
 * Un frais payé qui n'est pas encore dans son dossier (tarif de l'École ou autre motif) y est ajouté à la validation.
 */
const props = defineProps<{ declaration: DeclarationVersement, doublon?: string }>()
const ouvert = defineModel<boolean>('open', { default: false })
const emit = defineEmits<{ valide: [], refuser: [] }>()
const api = useApi()

interface Ligne {
  cle: string
  genre: 'frais' | 'tarif' | 'libre'
  id: number | null
  libelle: string
  detail: string
  /** Reste du frais, ou tarif ; null : pas de montant connu, ce qui est versé est ce qui est dû */
  maximum: number | null
  enRetard: boolean
  coche: boolean
  montant: number | ''
}

const lignes = ref<Ligne[]>([])
/* Tarif déclaré qui est déjà payé en entier cette année */
const dejaRegles = ref<string[]>([])
const chargement = ref(true)
const echec = ref('')
const autresVisibles = ref(false)
const correction = ref(false)
const avecObservation = ref(false)
const envoi = ref(false)
const erreurs = ref<Record<string, string>>({})
const formulaire = reactive({ date_paiement: '', mode: '' as Paiement['mode'], reference: '', observation: '' })

async function charger() {
  chargement.value = true
  echec.value = ''
  erreurs.value = {}
  correction.value = avecObservation.value = false
  const d = props.declaration
  Object.assign(formulaire, { date_paiement: d.date_versement, mode: d.mode, reference: d.reference_paiement, observation: '' })
  try {
    preparer((await api<{ data: Finances }>(`/api/doctorants/${d.doctorant!.id}/finances`)).data)
  }
  catch (e) {
    echec.value = messageErreur(e)
  }
  finally {
    chargement.value = false
  }
}

/** Les frais cochés par le doctorant d'abord, avec le montant déclaré réparti dessus */
function preparer(finances: Finances) {
  const d = props.declaration
  const motif = lireMotif(d.autre_motif, finances.tarifs)
  const impayes = finances.frais.filter(f => !f.annule_le && f.reste > 0).sort((a, b) => (a.echeance ?? '9').localeCompare(b.echeance ?? '9'))
  const toutes: Ligne[] = [
    ...impayes.map((f): Ligne => ({
      cle: `f${f.id}`, genre: 'frais', id: f.id, libelle: [f.libelle, f.annee].filter(Boolean).join(' '), maximum: f.reste, enRetard: f.situation === 'en_retard', montant: '',
      detail: [`Reste ${formaterMontant(f.reste)}`, f.echeance ? `échéance ${formaterDate(f.echeance)}` : ''].filter(Boolean).join(', '),
      /* Tarif choisi par le doctorant, ajouté à son dossier depuis son envoi */
      coche: d.frais.some(c => c.id === f.id) || motif.reconnus.some(t => t.deja_applique && f.libelle.startsWith(t.libelle)),
    })),
    ...finances.tarifs.filter(t => !t.deja_applique).map((t): Ligne => ({
      cle: `t${t.id}`, genre: 'tarif', id: t.id, libelle: t.libelle, maximum: t.montant || null, enRetard: false, montant: '',
      detail: t.montant ? `Tarif ${formaterMontant(t.montant)}` : 'Sans tarif fixé',
      coche: motif.reconnus.some(r => r.id === t.id),
    })),
    { cle: 'libre', genre: 'libre', id: null, libelle: motif.autre, detail: '', maximum: null, enRetard: false, coche: !!motif.autre, montant: '' },
  ]
  dejaRegles.value = motif.reconnus.filter(t => t.deja_applique && !impayes.some(f => f.libelle.startsWith(t.libelle))).map(t => t.libelle)
  if (!toutes.some(l => l.coche) && !dejaRegles.value.length) toutes.filter(l => l.genre === 'frais').forEach((l) => { l.coche = true })

  let aRepartir = d.montant
  for (const l of toutes.filter(l => l.coche && l.maximum !== null)) {
    const part = Math.min(aRepartir, l.maximum!)
    Object.assign(l, part > 0 ? { montant: part } : { coche: false })
    aRepartir -= part
  }
  /* Le reste va au frais sans tarif fixé ; s'il y en a plusieurs, seul le reçu dit combien pour chacun : montants à saisir */
  const sansTarif = toutes.filter(l => l.coche && l.maximum === null)
  if (sansTarif.length === 1) sansTarif[0]!.montant = aRepartir || ''
  lignes.value = toutes
  autresVisibles.value = false
}
watch(ouvert, (o) => { if (o) charger() }, { immediate: true })

/* Affichés d'emblée : ses frais impayés et ce qu'il dit avoir payé ; les autres tarifs sur demande */
const principales = ref<string[]>([])
watch(lignes, (l) => { principales.value = l.filter(x => x.genre === 'frais' || x.coche).map(x => x.cle) })
const affichees = computed(() => autresVisibles.value || !principales.value.length ? lignes.value : lignes.value.filter(l => principales.value.includes(l.cle)))
const autresPossibles = computed(() => affichees.value.length < lignes.value.length)

const cochees = computed(() => lignes.value.filter(l => l.coche))
const total = computed(() => cochees.value.reduce((s, l) => s + (Number(l.montant) || 0), 0))
const ecart = computed(() => props.declaration.montant - total.value)
function cocher(l: Ligne, coche: boolean | 'indeterminate') {
  l.coche = coche === true
  /* Ce qui n'est pas encore réparti est proposé */
  if (l.coche && !l.montant) l.montant = Math.max(0, Math.min(ecart.value, l.maximum ?? ecart.value)) || l.maximum || ''
}
const precision = (l: Ligne) => [l.detail, l.coche && l.genre !== 'frais' ? 'sera ajouté à son dossier' : ''].filter(Boolean).join(', ').replace(/^s/, 'S')
const trop = (l: Ligne) => l.coche && l.maximum !== null && Number(l.montant) > l.maximum
const partiel = (l: Ligne) => l.coche && l.maximum !== null && Number(l.montant) > 0 && Number(l.montant) < l.maximum
const valable = computed(() => total.value > 0 && cochees.value.every(l => Number(l.montant) > 0 && !trop(l) && l.libelle.trim()))

const erreurFrais = computed(() => Object.entries(erreurs.value).find(([cle]) => /^(montant|imputations|nouveaux_frais)/.test(cle))?.[1])
const aujourdhui = () => new Date().toLocaleDateString('en-CA')
const faits = computed(() => [
  ['Date du versement', formaterDate(props.declaration.date_versement)],
  ['Mode', props.declaration.mode_libelle],
  ...(props.declaration.nom_payeur ? [['Payeur', props.declaration.nom_payeur]] : []),
  ...(props.declaration.numero_recu ? [['N° de reçu', props.declaration.numero_recu]] : []),
  ['Référence', props.declaration.reference],
])

async function valider() {
  if (!valable.value) return
  envoi.value = true
  erreurs.value = {}
  const nouveaux = cochees.value.filter(l => l.genre !== 'frais')
  try {
    const { data } = await api<Ressource<Paiement>>(`/api/declarations-versements/${props.declaration.id}/valider`, {
      method: 'POST',
      body: {
        ...formulaire,
        observation: formulaire.observation.trim() || null,
        montant: total.value,
        imputations: cochees.value.filter(l => l.genre === 'frais').map(l => ({ frais: l.id, montant: Number(l.montant) })),
        nouveaux_frais: nouveaux.map(l => ({ type_frais_id: l.id, libelle: l.libelle.trim(), montant: Number(l.montant), montant_du: l.maximum === null ? Number(l.montant) : null })),
      },
    })
    toast.success(`Paiement de ${formaterMontant(data.montant)} enregistré, reçu n° ${data.numero_recu}.`, { description: 'Le doctorant est prévenu.' })
    ouvert.value = false
    emit('valide')
  }
  catch (e) {
    erreurs.value = erreursDeValidation(e)
    if (['date_paiement', 'mode', 'reference'].some(c => erreurs.value[c])) correction.value = true
    if (!Object.keys(erreurs.value).length || erreurs.value.declaration) toast.error(erreurs.value.declaration ?? messageErreur(e))
  }
  finally {
    envoi.value = false
  }
}
function refuser() {
  ouvert.value = false
  emit('refuser')
}
const lien = 'inline-flex items-center gap-1.5 rounded text-sm font-medium text-brand-700 underline-offset-2 outline-none hover:underline focus-visible:ring-2 focus-visible:ring-brand-500'
</script>

<template>
  <Dialog v-model:open="ouvert">
    <!-- En-tête et boutons fixes ; le reçu reste visible pendant que la partie droite défile -->
    <DialogContent class="flex! max-h-[94dvh]! flex-col gap-0! overflow-hidden! p-0! max-sm:max-w-[calc(100%-1rem)]! sm:max-w-2xl md:h-[min(94dvh,48rem)] md:max-w-[calc(100%-2rem)] lg:max-w-6xl">
      <DialogHeader class="flex-none border-b border-gray-200 px-5 py-3.5 pe-12 text-start">
        <DialogTitle>Vérifier le versement</DialogTitle>
        <DialogDescription>{{ declaration.doctorant?.nom_complet }}, {{ declaration.doctorant?.matricule }}</DialogDescription>
      </DialogHeader>

      <div class="min-h-0 flex-1 max-md:overflow-y-auto md:grid md:grid-cols-2 md:grid-rows-1">
        <VisionneuseRecu :fichier="declaration.justificatif" class="max-md:h-72 max-md:border-b max-md:border-gray-200 md:border-e md:border-gray-200" />

        <form id="form-verifier-versement" class="grid min-h-0 content-start gap-5 px-5 py-4 md:overflow-y-auto" novalidate @submit.prevent="valider">
          <section aria-labelledby="declare-titre">
            <div class="flex items-start justify-between gap-3">
              <div>
                <h3 id="declare-titre" class="text-sm text-slate-500">Montant déclaré</h3>
                <p class="text-2xl font-semibold tabular-nums leading-tight text-slate-900">{{ formaterMontant(declaration.montant) }}</p>
              </div>
              <button v-if="!correction" type="button" :class="lien" @click="correction = true"><Pencil class="size-3.5" aria-hidden="true" /> Corriger</button>
            </div>
            <dl class="mt-3 grid grid-cols-2 gap-x-4 gap-y-2.5 text-sm lg:grid-cols-3">
              <div v-for="[nom, texte] in faits" :key="nom" class="min-w-0">
                <dt class="text-[0.8rem] text-slate-500">{{ nom }}</dt>
                <dd class="break-words font-medium text-slate-800">{{ texte }}</dd>
              </div>
            </dl>
            <p v-if="declaration.message" class="mt-3 rounded-md bg-gray-50 px-3 py-2 text-sm leading-relaxed text-slate-700">{{ declaration.message }}</p>
            <p v-if="doublon" class="mt-3 flex items-start gap-2 rounded-md bg-red-50 px-3 py-2 text-sm font-medium text-destructive"><TriangleAlert class="mt-0.5 size-4 flex-none" aria-hidden="true" /> {{ doublon }}</p>

            <div v-if="correction" class="mt-4 grid grid-cols-2 gap-3 border-t border-gray-200 pt-4">
              <ChampFormulaire libelle="Date" pour="verifier-date" :erreur="erreurs.date_paiement" requis>
                <Input id="verifier-date" v-model="formulaire.date_paiement" type="date" :max="aujourdhui()" />
              </ChampFormulaire>
              <ChampFormulaire libelle="Mode" pour="verifier-mode" :erreur="erreurs.mode" requis>
                <Select v-model="formulaire.mode">
                  <SelectTrigger id="verifier-mode" class="w-full"><SelectValue /></SelectTrigger>
                  <SelectContent>
                    <SelectItem value="virement">Versement bancaire</SelectItem>
                    <SelectItem value="especes">Espèces</SelectItem>
                    <SelectItem value="mobile_money">Mobile Money</SelectItem>
                    <SelectItem value="cheque">Chèque</SelectItem>
                  </SelectContent>
                </Select>
              </ChampFormulaire>
              <ChampFormulaire libelle="Référence notée sur le paiement" pour="verifier-reference" :erreur="erreurs.reference" :requis="formulaire.mode !== 'especes'" class="col-span-full">
                <Input id="verifier-reference" v-model="formulaire.reference" maxlength="120" />
              </ChampFormulaire>
            </div>
          </section>

          <section aria-labelledby="regles-titre">
            <h3 id="regles-titre" class="mb-2 text-sm font-semibold text-slate-800">Frais réglés par ce versement</h3>
            <div v-if="chargement" class="divide-y divide-gray-200 rounded-md border border-gray-300" aria-busy="true">
              <div v-for="n in 2" :key="n" class="flex items-center gap-3 px-3.5 py-3"><Skeleton class="size-4" /><div class="grid flex-1 gap-1.5"><Skeleton class="h-4 w-40" /><Skeleton class="h-3 w-28" /></div><Skeleton class="h-9 w-32" /></div>
            </div>
            <div v-else-if="echec" class="rounded-md border border-gray-300 p-4 text-sm text-destructive">{{ echec }} <button type="button" class="font-semibold underline" @click="charger">Réessayer</button></div>
            <template v-else>
              <p v-for="nom in dejaRegles" :key="nom" class="mb-2 flex items-start gap-2 text-sm text-sun-700"><TriangleAlert class="mt-0.5 size-4 flex-none" aria-hidden="true" /> « {{ nom }} » est déjà réglé dans son dossier.</p>
              <div class="overflow-hidden rounded-md border border-gray-300">
                <div v-for="l in affichees" :key="l.cle" class="flex flex-wrap items-center gap-x-3 gap-y-2 border-b border-gray-200 px-3.5 py-2.5">
                  <Checkbox :id="`regle-${l.cle}`" :model-value="l.coche" @update:model-value="c => cocher(l, c)" />
                  <div class="min-w-0 flex-1">
                    <label :for="`regle-${l.cle}`" class="block cursor-pointer text-sm font-medium leading-snug text-slate-800">{{ l.genre === 'libre' ? 'Autre motif' : l.libelle }}</label>
                    <Input v-if="l.genre === 'libre' && l.coche" v-model="l.libelle" maxlength="120" class="mt-1.5 h-9" placeholder="Ex. : frais de soutenance" aria-label="Nom du frais" />
                    <p v-if="precision(l)" class="mt-0.5 text-[0.8rem] leading-snug" :class="l.enRetard ? 'text-destructive' : 'text-slate-500'">{{ precision(l) }}</p>
                    <p v-if="l.coche && !l.montant" class="mt-0.5 text-[0.8rem] font-medium text-sun-700">Indiquez le montant</p>
                    <p v-else-if="trop(l)" class="mt-0.5 text-[0.8rem] font-medium text-destructive">{{ formaterMontant(l.maximum) }} au plus</p>
                    <p v-else-if="partiel(l)" class="mt-0.5 text-[0.8rem] text-slate-500">Il restera {{ formaterMontant(l.maximum! - Number(l.montant)) }}</p>
                  </div>
                  <div v-if="l.coche" class="relative w-36 max-sm:ms-7 max-sm:w-[calc(100%-1.75rem)]">
                    <Input v-model.number="l.montant" type="number" min="1" :max="l.maximum ?? undefined" inputmode="numeric" class="h-9 pe-8 text-right tabular-nums" :aria-label="`Montant pour ${l.libelle || 'cet autre motif'}`" :aria-invalid="trop(l)" />
                    <span class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-xs text-slate-400">Ar</span>
                  </div>
                </div>
                <div class="flex items-center justify-between bg-gray-50 px-3.5 py-2.5">
                  <span class="text-sm font-medium text-slate-700">Total à enregistrer</span>
                  <span class="text-base font-semibold tabular-nums text-slate-900">{{ formaterMontant(total) }}</span>
                </div>
              </div>
              <p v-if="erreurFrais" class="mt-2 text-sm text-destructive">{{ erreurFrais }}</p>
              <p v-else-if="ecart" class="mt-2 flex items-start gap-2 text-sm text-sun-700"><TriangleAlert class="mt-0.5 size-4 flex-none" aria-hidden="true" /> {{ ecart > 0 ? `Il manque ${formaterMontant(ecart)} par rapport au montant déclaré.` : `${formaterMontant(-ecart)} de plus que le montant déclaré.` }}</p>
              <button v-if="autresPossibles" type="button" :class="lien" class="mt-2.5" @click="autresVisibles = true"><Plus class="size-4" aria-hidden="true" /> Autre frais</button>
            </template>
          </section>

          <label v-if="avecObservation" class="grid gap-1.5 text-sm font-medium text-slate-700">
            Observation
            <Textarea v-model="formulaire.observation" rows="2" maxlength="500" class="font-normal" />
            <span v-if="erreurs.observation" class="font-normal text-destructive">{{ erreurs.observation }}</span>
          </label>
          <button v-else type="button" :class="lien" class="-mt-2 justify-self-start" @click="avecObservation = true"><Plus class="size-4" aria-hidden="true" /> Ajouter une observation</button>
        </form>
      </div>

      <DialogFooter class="flex-none flex-row items-center gap-2 border-t border-gray-200 px-5 pb-[calc(0.875rem+var(--bas-securise,0px))] pt-3.5 sm:justify-start">
        <Button variant="outline" class="text-destructive hover:text-destructive sm:me-auto" :disabled="envoi" @click="refuser">Refuser</Button>
        <Button variant="outline" class="max-sm:hidden" @click="ouvert = false">Annuler</Button>
        <Button type="submit" form="form-verifier-versement" class="max-sm:flex-1" :disabled="envoi || chargement || !valable"><Loader2 v-if="envoi" class="animate-spin" /><CircleCheck v-else /> Valider {{ total ? formaterMontant(total) : '' }}</Button>
      </DialogFooter>
    </DialogContent>
  </Dialog>
</template>
