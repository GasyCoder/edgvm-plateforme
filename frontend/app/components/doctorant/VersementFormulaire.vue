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
 * Envoyer le reçu d'un versement : ce qui est payé, les numéros du reçu et sa photo. La scolarité vérifie avant
 * que le paiement compte. « ouvrir(declaration) » reprend un versement refusé pour le corriger.
 */
const props = defineProps<{ frais: FraisDoctorant[], tarifs?: TarifFrais[] }>()
const emit = defineEmits<{ envoye: [] }>()
const api = useApi()
const { utilisateur } = useAuth()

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
const vide = () => ({ autre_motif: '', montant: '' as number | '', date_versement: '', mode: 'virement' as string, numero_recu: '', reference: '', nom_payeur: '', message: '' })
const formulaire = reactive(vide())

const impayes = computed(() => props.frais.filter(f => !f.annule_le && f.reste > 0).sort((a, b) => (a.echeance ?? '9').localeCompare(b.echeance ?? '9')))
/* Tarifs de l'École qui ne sont pas encore dans ses frais (tee-shirt...) : ils se cochent comme un frais */
const propositions = computed(() => (props.tarifs ?? []).filter(t => !props.frais.some(f => !f.annule_le && f.libelle.startsWith(t.libelle))))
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
    ? { autre_motif: declaration.autre_motif ?? '', montant: declaration.montant, date_versement: declaration.date_versement, mode: declaration.mode, numero_recu: declaration.numero_recu ?? '', reference: declaration.reference, nom_payeur: declaration.nom_payeur, message: declaration.message ?? '' }
    : { nom_payeur: utilisateur.value?.name ?? '' })
  const dus = impayes.value.map(f => f.id)
  choisis.value = declaration ? declaration.frais.map(f => f.id).filter(id => dus.includes(id)) : dus.slice(0, 1)
  /* Motif d'un envoi refusé : les tarifs reconnus sont recochés, le reste revient dans « Autre paiement » */
  const motifs = (declaration?.autre_motif ?? '').split(', ').filter(Boolean)
  tarifsChoisis.value = propositions.value.filter(t => motifs.includes(t.libelle)).map(t => t.id)
  formulaire.autre_motif = motifs.filter(m => !propositions.value.some(t => t.libelle === m)).join(', ')
  autre.value = declaration ? !!formulaire.autre_motif : !dus.length && !propositions.value.length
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
  envoi.value = true
  erreurs.value = {}
  const donnees = new FormData()
  choisis.value.forEach(id => donnees.append('frais[]', String(id)))
  if (autreMotif.value) donnees.append('autre_motif', autreMotif.value)
  donnees.append('montant', String(formulaire.montant || ''))
  donnees.append('date_versement', formulaire.date_versement)
  donnees.append('mode', formulaire.mode)
  if (auBanque.value) donnees.append('numero_recu', formulaire.numero_recu)
  donnees.append('reference', formulaire.reference)
  donnees.append('nom_payeur', formulaire.nom_payeur)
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
                <label v-for="f in impayes" :key="`f${f.id}`" class="flex min-h-12 cursor-pointer items-center gap-3 px-3.5 py-2 hover:bg-gray-50">
                  <Checkbox :model-value="choisis.includes(f.id)" @update:model-value="c => { choisis = cocher(choisis, f.id, c) }" />
                  <span class="min-w-0 flex-1">
                    <span class="block text-sm font-medium leading-snug text-slate-800">{{ f.libelle }}</span>
                    <span v-if="f.annee || f.description" class="block text-xs leading-snug text-slate-500">{{ [f.annee, f.description].filter(Boolean).join(', ') }}</span>
                  </span>
                  <span class="flex-none text-sm font-medium tabular-nums text-slate-800">{{ formaterMontant(f.reste) }}</span>
                </label>
                <label v-for="t in propositions" :key="`t${t.id}`" class="flex min-h-12 cursor-pointer items-center gap-3 px-3.5 py-2 hover:bg-gray-50">
                  <Checkbox :model-value="tarifsChoisis.includes(t.id)" @update:model-value="c => { tarifsChoisis = cocher(tarifsChoisis, t.id, c) }" />
                  <span class="min-w-0 flex-1 text-sm font-medium leading-snug text-slate-800">{{ t.libelle }}</span>
                  <span v-if="t.montant" class="flex-none text-sm font-medium tabular-nums text-slate-800">{{ formaterMontant(t.montant) }}</span>
                </label>
                <div>
                  <label class="flex min-h-12 cursor-pointer items-center gap-3 px-3.5 py-2 text-sm font-medium text-slate-800 hover:bg-gray-50"><Checkbox v-model="autre" /> Autre paiement</label>
                  <div v-if="autre" class="px-3.5 pb-3"><Input v-model="formulaire.autre_motif" maxlength="120" placeholder="Ex. : frais de soutenance" aria-label="Quel paiement ?" /></div>
                </div>
              </div>
              <p v-if="erreurFrais || erreurs.autre_motif" class="mt-2 text-sm text-destructive">{{ erreurFrais || erreurs.autre_motif }}</p>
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
              <ChampFormulaire v-if="auBanque" libelle="N° de reçu" pour="versement-recu" :erreur="erreurs.numero_recu" requis>
                <Input id="versement-recu" v-model="formulaire.numero_recu" maxlength="50" autocomplete="off" placeholder="Ex. : 781245" />
              </ChampFormulaire>
              <ChampFormulaire :libelle="auBanque ? 'Référence' : formulaire.mode === 'cheque' ? 'N° du chèque' : 'N° de transaction'" pour="versement-reference" :erreur="erreurs.reference" requis :class="auBanque ? '' : 'col-span-full'">
                <Input id="versement-reference" v-model="formulaire.reference" maxlength="50" autocomplete="off" :placeholder="auBanque ? 'Ex. : 8452103' : undefined" />
              </ChampFormulaire>
              <SpecimenRecu v-if="auBanque" lien titre="Où trouver ces numéros ?" class="col-span-full -mt-1.5 justify-self-start" />
              <ChampFormulaire libelle="Montant versé (Ar)" pour="versement-montant" :erreur="erreurs.montant" requis>
                <Input id="versement-montant" v-model.number="formulaire.montant" type="number" min="1" inputmode="numeric" @input="montantSaisi = true" />
              </ChampFormulaire>
              <ChampFormulaire libelle="Date du versement" pour="versement-date" :erreur="erreurs.date_versement" requis>
                <Input id="versement-date" v-model="formulaire.date_versement" type="date" :max="aujourdhui()" />
              </ChampFormulaire>
              <ChampFormulaire libelle="Nom du payeur, comme sur le reçu" pour="versement-payeur" :erreur="erreurs.nom_payeur" requis class="col-span-full">
                <Input id="versement-payeur" v-model="formulaire.nom_payeur" maxlength="150" autocomplete="off" />
              </ChampFormulaire>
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
