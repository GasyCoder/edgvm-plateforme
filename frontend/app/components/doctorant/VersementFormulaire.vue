<script setup lang="ts">
import { Building2, Loader2, MessageSquarePlus, Paperclip, Send, Smartphone, SquarePen } from '@lucide/vue'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Textarea } from '@/components/ui/textarea'
import type { DeclarationVersement, FraisDoctorant, TarifFrais } from '~/types'

/**
 * Envoyer le reçu d'un versement : ce qui est payé, le montant, la date, la référence et la photo du reçu (tout le reste s'y lit). La scolarité vérifie avant
 * que le paiement compte. « ouvrir(declaration) » reprend un versement refusé pour le corriger.
 */
const props = defineProps<{ frais: FraisDoctorant[], tarifs?: TarifFrais[] }>()
const emit = defineEmits<{ envoye: [] }>()
const api = useApi()

const ouvert = ref(false)
const envoi = ref(false)
const erreurs = ref<Record<string, string>>({})
const choisis = ref<number[]>([])
const tarifsChoisis = ref<number[]>([])
const autre = ref(false)
const avecMessage = ref(false)
const justificatif = ref<File | null>(null)
const corrigee = ref<DeclarationVersement | null>(null)
const montantSaisi = ref(false)
const vide = () => ({ autre_motif: '', montant: '' as number | '', date_versement: '', mode: 'virement' as string, reference: '', message: '' })
const formulaire = reactive(vide())

const impayes = computed(() => props.frais.filter(f => !f.annule_le && f.reste > 0).sort((a, b) => (a.echeance ?? '9').localeCompare(b.echeance ?? '9')))
/* Tarifs de l'École qui ne sont pas encore dans ses frais (tee-shirt...) : ils se cochent comme un frais */
const propositions = computed(() => (props.tarifs ?? []).filter(t => !t.deja_applique))
/**
 * Les raisons à cocher, dans l'ordre de l'École (droits d'inscription d'abord) : pour chaque type, ses frais à payer, sinon son tarif,
 * ou « Déjà payé » (non cochable) s'il est réglé cette année. Puis les frais ajoutés à la main ; « Autres » vient toujours en dernier.
 */
interface Raison { cle: string, libelle: string, detail?: string, montant?: number | null, frais?: number, tarif?: number, paye?: boolean }
const raisons = computed<Raison[]>(() => {
  const ligneFrais = (f: FraisDoctorant): Raison => ({ cle: `f${f.id}`, libelle: f.libelle, detail: [f.annee, f.description].filter(Boolean).join(', '), montant: f.reste, frais: f.id })
  const types = props.tarifs ?? []
  return [
    ...types.flatMap((t): Raison[] => {
      const dus = impayes.value.filter(f => f.type_frais_id === t.id).map(ligneFrais)
      if (!t.deja_applique) return [...dus, { cle: `t${t.id}`, libelle: t.libelle, montant: t.montant, tarif: t.id }]
      return dus.length ? dus : [{ cle: `t${t.id}`, libelle: t.libelle, paye: true }]
    }),
    ...impayes.value.filter(f => !types.some(t => t.id === f.type_frais_id)).map(ligneFrais),
  ]
})
const estCochee = (r: Raison) => r.frais ? choisis.value.includes(r.frais) : !!r.tarif && tarifsChoisis.value.includes(r.tarif)
function cocherRaison(r: Raison, coche: boolean | 'indeterminate') {
  if (r.frais) choisis.value = cocher(choisis.value, r.frais, coche)
  else if (r.tarif) tarifsChoisis.value = cocher(tarifsChoisis.value, r.tarif, coche)
}
async function cocherAutre(coche: boolean | 'indeterminate') {
  autre.value = coche === true
  if (!autre.value) return
  await nextTick()
  document.getElementById('versement-autre')?.focus()
}
const MODES = [
  { valeur: 'virement', libelle: 'Banque', icone: Building2 },
  { valeur: 'mobile_money', libelle: 'Mobile Money', icone: Smartphone },
  { valeur: 'cheque', libelle: 'Chèque', icone: SquarePen },
]
const auBanque = computed(() => formulaire.mode === 'virement')

function ouvrir(declaration?: DeclarationVersement) {
  erreurs.value = {}
  justificatif.value = null
  corrigee.value = declaration ?? null
  montantSaisi.value = !!declaration
  Object.assign(formulaire, vide(), declaration
    ? { autre_motif: declaration.autre_motif ?? '', montant: declaration.montant, date_versement: declaration.date_versement, mode: declaration.mode, reference: declaration.reference, message: declaration.message ?? '' }
    : {})
  const dus = impayes.value.map(f => f.id)
  choisis.value = declaration ? declaration.frais.map(f => f.id).filter(id => dus.includes(id)) : dus.slice(0, 1)
  /* Motif d'un envoi refusé : les tarifs reconnus sont recochés, le reste revient dans « Autres » */
  const motif = lireMotif(declaration?.autre_motif, propositions.value)
  tarifsChoisis.value = motif.reconnus.map(t => t.id)
  /* Rien à payer dans son dossier : le frais obligatoire qui n'y est pas encore (droits d'inscription) est proposé */
  if (!declaration && !dus.length) tarifsChoisis.value = propositions.value.filter(t => t.obligatoire).slice(0, 1).map(t => t.id)
  formulaire.autre_motif = motif.autre
  autre.value = !!formulaire.autre_motif
  avecMessage.value = !!formulaire.message
  ouvert.value = true
}

/* Le montant proposé suit les frais cochés, tant qu'il n'a pas été saisi à la main */
watch([choisis, tarifsChoisis, ouvert], () => {
  if (montantSaisi.value) return
  const somme = impayes.value.filter(f => choisis.value.includes(f.id)).reduce((s, f) => s + f.reste, 0)
    + propositions.value.filter(t => tarifsChoisis.value.includes(t.id)).reduce((s, t) => s + (t.montant ?? 0), 0)
  formulaire.montant = somme || ''
})
const cocher = (liste: number[], id: number, coche: boolean | 'indeterminate') => coche === true ? [...liste, id] : liste.filter(c => c !== id)
const autreMotif = computed(() => [
  ...propositions.value.filter(t => tarifsChoisis.value.includes(t.id)).map(t => t.libelle),
  autre.value ? formulaire.autre_motif.trim() : '',
].filter(Boolean).join(', '))
const erreurFrais = computed(() => Object.entries(erreurs.value).find(([cle]) => cle === 'frais' || cle.startsWith('frais.'))?.[1])
/* Un champ corrigé perd son message d'erreur sans attendre un nouvel envoi */
const oublier = (...cles: string[]) => { erreurs.value = Object.fromEntries(Object.entries(erreurs.value).filter(([cle]) => !cles.some(c => cle === c || cle.startsWith(`${c}.`)))) }
for (const champ of Object.keys(formulaire) as Array<keyof typeof formulaire>) watch(() => formulaire[champ], () => oublier(champ))
watch([choisis, tarifsChoisis, autre], () => oublier('frais', 'autre_motif', 'montant'))
watch(justificatif, () => oublier('justificatif'))
const aujourdhui = () => new Date().toLocaleDateString('en-CA')

async function envoyer() {
  if (autre.value && !formulaire.autre_motif.trim()) {
    erreurs.value = { autre_motif: 'Précisez le nom de ce paiement.' }
    document.getElementById('versement-autre')?.focus()
    return
  }
  envoi.value = true
  erreurs.value = {}
  const donnees = new FormData()
  choisis.value.forEach(id => donnees.append('frais[]', String(id)))
  if (autreMotif.value) donnees.append('autre_motif', autreMotif.value)
  donnees.append('montant', String(formulaire.montant || ''))
  donnees.append('date_versement', formulaire.date_versement)
  donnees.append('mode', formulaire.mode)
  donnees.append('reference', formulaire.reference)
  if (formulaire.message.trim()) donnees.append('message', formulaire.message.trim())
  if (justificatif.value) donnees.append('justificatif', justificatif.value)
  if (corrigee.value) donnees.append('remplace', String(corrigee.value.id))
  try {
    await api('/api/declarations-versements', { method: 'POST', body: donnees })
    toast.success('Reçu envoyé à la scolarité.', { description: 'Il reste en cours de vérification jusqu\'à sa réponse.' })
    ouvert.value = false
    emit('envoye')
  }
  catch (e) {
    erreurs.value = erreursDeValidation(e)
    if (!Object.keys(erreurs.value).length) toast.error(messageErreur(e))
    else if (erreurs.value.remplace) toast.error(erreurs.value.remplace)
    else {
      await nextTick()
      document.querySelector('#form-versement .text-destructive:not([aria-hidden])')?.scrollIntoView({ block: 'center' })
    }
  }
  finally {
    envoi.value = false
  }
}

defineExpose({ ouvrir })
</script>

<template>
  <Dialog v-model:open="ouvert">
    <!-- En-tête et boutons fixes : seul le milieu défile, et seulement si l'écran est trop petit -->
    <DialogContent class="flex! max-h-[94dvh]! flex-col gap-0! overflow-hidden! p-0! sm:max-w-xl md:max-w-4xl">
      <DialogHeader class="flex-none border-b border-gray-200 px-5 pb-3.5 pt-6 text-start sm:px-6 sm:pt-5">
        <DialogTitle>{{ corrigee ? 'Corriger mon versement' : 'Envoyer un reçu de versement' }}</DialogTitle>
        <DialogDescription>La scolarité le vérifie, puis le paiement s'ajoute à votre dossier.</DialogDescription>
      </DialogHeader>

      <form id="form-versement" class="min-h-0 flex-1 overflow-y-auto overscroll-contain" novalidate @submit.prevent="envoyer">
        <p v-if="corrigee?.motif_refus" class="border-b border-gray-200 px-5 py-3 text-sm text-destructive sm:px-6">Motif du refus : {{ corrigee.motif_refus }}</p>

        <div class="grid md:grid-cols-2 md:divide-x md:divide-gray-200">
          <!-- Ce qui est payé, et le reçu -->
          <div class="grid content-start gap-5 px-5 py-4 sm:px-6">
            <fieldset>
              <legend class="float-start mb-2 w-full text-sm font-medium text-slate-700">Qu'avez-vous payé ?</legend>
              <div class="clear-both divide-y divide-gray-200 overflow-hidden rounded-xl border border-gray-300">
                <label v-for="r in raisons" :key="r.cle" class="flex min-h-12 items-center gap-3 px-3.5 py-2" :class="r.paye ? 'bg-gray-50' : 'cursor-pointer hover:bg-gray-50'">
                  <Checkbox :model-value="estCochee(r)" :disabled="r.paye" @update:model-value="c => cocherRaison(r, c)" />
                  <span class="min-w-0 flex-1">
                    <span class="block text-sm font-medium leading-snug" :class="r.paye ? 'text-slate-500' : 'text-slate-800'">{{ r.libelle }}</span>
                    <span v-if="r.detail" class="block text-xs leading-snug text-slate-500">{{ r.detail }}</span>
                  </span>
                  <span v-if="r.paye" class="flex-none text-xs font-medium text-leaf-600">Déjà payé</span>
                  <span v-else-if="r.montant" class="flex-none text-sm font-medium tabular-nums text-slate-800">{{ formaterMontant(r.montant) }}</span>
                </label>
                <div>
                  <label class="flex min-h-12 cursor-pointer items-center gap-3 px-3.5 py-2 text-sm font-medium text-slate-800 hover:bg-gray-50"><Checkbox :model-value="autre" @update:model-value="cocherAutre" /> Autres</label>
                  <div v-if="autre" class="grid gap-1.5 px-3.5 pb-3.5">
                    <label for="versement-autre" class="text-sm text-slate-700">Précisez le nom du paiement<span class="ms-1 text-destructive" aria-hidden="true">*</span></label>
                    <Input id="versement-autre" v-model="formulaire.autre_motif" maxlength="120" placeholder="Ex. : frais de soutenance" :aria-invalid="!!erreurs.autre_motif" />
                    <p v-if="erreurs.autre_motif" class="text-sm text-destructive">{{ erreurs.autre_motif }}</p>
                  </div>
                </div>
              </div>
              <p v-if="erreurFrais || (erreurs.autre_motif && !autre)" class="mt-2 text-sm text-destructive">{{ erreurFrais || erreurs.autre_motif }}</p>
            </fieldset>

            <div class="grid gap-2">
              <p class="text-sm font-medium text-slate-700">Photo ou scan du reçu<span v-if="!corrigee" class="ms-1 text-destructive" aria-hidden="true">*</span></p>
              <a v-if="corrigee && !justificatif" :href="corrigee.justificatif.url" target="_blank" rel="noopener" class="inline-flex items-center gap-2 justify-self-start text-sm text-brand-800 underline-offset-2 hover:underline"><Paperclip class="size-4" aria-hidden="true" /> Reçu déjà envoyé</a>
              <ChampJustificatif v-model="justificatif" zone :erreur="erreurs.justificatif" :aide="corrigee ? 'Seulement si le premier était illisible.' : 'JPG, PNG ou PDF, 10 Mo au plus.'" />
            </div>
          </div>

          <!-- Ce qui est écrit sur le reçu -->
          <div class="grid content-start gap-4 px-5 pb-5 pt-4 max-md:border-t max-md:border-gray-200 sm:px-6">
            <div class="grid gap-2">
              <p class="text-sm font-medium text-slate-700">Payé par</p>
              <AppSegments v-model="formulaire.mode" :options="MODES" libelle="Moyen de paiement" boutons />
            </div>
            <div class="grid grid-cols-2 gap-x-3 gap-y-4 max-[359px]:grid-cols-1 sm:gap-x-4">
              <ChampFormulaire libelle="Montant versé (Ar)" pour="versement-montant" :erreur="erreurs.montant" requis>
                <Input id="versement-montant" v-model.number="formulaire.montant" type="number" min="1" inputmode="numeric" @input="montantSaisi = true" />
              </ChampFormulaire>
              <ChampFormulaire libelle="Date du versement" pour="versement-date" :erreur="erreurs.date_versement" requis>
                <Input id="versement-date" v-model="formulaire.date_versement" type="date" :max="aujourdhui()" />
              </ChampFormulaire>
              <ChampFormulaire :libelle="auBanque ? 'Référence du paiement' : formulaire.mode === 'cheque' ? 'N° du chèque' : 'N° de transaction'" pour="versement-reference" :erreur="erreurs.reference" requis class="col-span-full">
                <Input id="versement-reference" v-model="formulaire.reference" maxlength="50" autocomplete="off" :placeholder="auBanque ? 'Ex. : 8452103' : undefined" />
              </ChampFormulaire>
              <SpecimenRecu v-if="auBanque" lien titre="Où trouver la référence ?" class="col-span-full -mt-1.5 justify-self-start" />
            </div>
            <label v-if="avecMessage" class="grid gap-1.5 text-sm font-medium text-slate-700">
              Message à la scolarité
              <Textarea v-model="formulaire.message" rows="2" maxlength="500" class="font-normal" />
              <span v-if="erreurs.message" class="font-normal text-destructive">{{ erreurs.message }}</span>
            </label>
            <button v-else type="button" class="inline-flex items-center gap-1.5 justify-self-start rounded text-sm font-medium text-brand-700 underline-offset-2 outline-none hover:underline focus-visible:ring-2 focus-visible:ring-brand-500" @click="avecMessage = true"><MessageSquarePlus class="size-4" aria-hidden="true" /> Ajouter un message</button>
          </div>
        </div>
      </form>

      <DialogFooter class="flex-none flex-row items-center justify-end border-t border-gray-200 px-5 pb-[calc(0.875rem+var(--bas-securise,0px))] pt-3.5 sm:px-6">
        <Button variant="outline" @click="ouvert = false">Annuler</Button>
        <Button type="submit" form="form-versement" class="max-sm:flex-1" :disabled="envoi"><Loader2 v-if="envoi" class="animate-spin" /><Send v-else /> <span>Envoyer<span class="max-sm:hidden"> à la scolarité</span></span></Button>
      </DialogFooter>
    </DialogContent>
  </Dialog>
</template>
