<script setup lang="ts">
import { Loader2, Paperclip, Send } from '@lucide/vue'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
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
const autre = ref(false)
const justificatif = ref<File | null>(null)
const corrigee = ref<DeclarationVersement | null>(null)
const montantSaisi = ref(false)
const vide = () => ({ autre_motif: '', montant: '' as number | '', date_versement: '', mode: 'virement' as string, numero_recu: '', reference: '', nom_payeur: '', message: '' })
const formulaire = reactive(vide())

const impayes = computed(() => props.frais.filter(f => !f.annule_le && f.reste > 0).sort((a, b) => (a.echeance ?? '9').localeCompare(b.echeance ?? '9')))
/* Tarifs de l'École pas encore demandés au doctorant : un clic remplit le motif et le montant */
const propositions = computed(() => (props.tarifs ?? []).filter(t => !impayes.value.some(f => f.libelle.startsWith(t.libelle))))
function proposer(tarif: TarifFrais) {
  formulaire.autre_motif = tarif.libelle
  if (!montantSaisi.value && !choisis.value.length && tarif.montant) formulaire.montant = tarif.montant
}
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
  autre.value = declaration ? !!declaration.autre_motif : !dus.length
  ouvert.value = true
}

/* Le montant proposé suit les frais cochés, tant qu'il n'a pas été saisi à la main */
watch([choisis, ouvert], () => {
  if (montantSaisi.value) return
  const somme = impayes.value.filter(f => choisis.value.includes(f.id)).reduce((s, f) => s + f.reste, 0)
  formulaire.montant = somme || ''
})
const cocher = (id: number, coche: boolean | 'indeterminate') => { choisis.value = coche === true ? [...choisis.value, id] : choisis.value.filter(c => c !== id) }
const erreurFrais = computed(() => Object.entries(erreurs.value).find(([cle]) => cle === 'frais' || cle.startsWith('frais.'))?.[1])
const aujourdhui = () => new Date().toLocaleDateString('en-CA')

async function envoyer() {
  envoi.value = true
  erreurs.value = {}
  const donnees = new FormData()
  choisis.value.forEach(id => donnees.append('frais[]', String(id)))
  if (autre.value && formulaire.autre_motif.trim()) donnees.append('autre_motif', formulaire.autre_motif.trim())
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
    <DialogContent class="max-h-[92dvh] gap-0 overflow-y-auto sm:max-w-xl">
      <DialogHeader class="border-b border-gray-200 pb-4 text-start">
        <DialogTitle>{{ corrigee ? 'Corriger mon versement' : 'Envoyer un reçu de versement' }}</DialogTitle>
        <DialogDescription>La scolarité vérifie votre reçu, puis le paiement s'ajoute à votre dossier.</DialogDescription>
      </DialogHeader>

      <form id="form-versement" class="divide-y divide-gray-200" novalidate @submit.prevent="envoyer">
        <p v-if="corrigee?.motif_refus" class="py-4 text-sm text-destructive">Motif du refus : {{ corrigee.motif_refus }}</p>

        <fieldset class="py-4">
          <legend class="float-start mb-2 w-full text-sm font-medium text-slate-700">Qu'avez-vous payé ?</legend>
          <div class="clear-both divide-y divide-gray-200 overflow-hidden rounded-xl border border-gray-300">
            <label v-for="f in impayes" :key="f.id" class="flex cursor-pointer items-center gap-3 px-3.5 py-3 hover:bg-gray-50">
              <Checkbox :model-value="choisis.includes(f.id)" @update:model-value="c => cocher(f.id, c)" />
              <span class="min-w-0 flex-1">
                <span class="block text-sm font-medium leading-snug text-slate-800">{{ f.libelle }}</span>
                <span v-if="f.annee || f.description" class="block text-xs leading-snug text-slate-500">{{ [f.annee, f.description].filter(Boolean).join(', ') }}</span>
              </span>
              <span class="flex-none text-end text-xs tabular-nums text-slate-500">Reste<span class="block text-sm font-medium text-slate-800">{{ formaterMontant(f.reste) }}</span></span>
            </label>
            <div class="px-3.5 py-3">
              <label class="flex cursor-pointer items-center gap-3 text-sm font-medium text-slate-800"><Checkbox v-model="autre" /> Autre paiement</label>
              <div v-if="autre && propositions.length" class="mt-2.5 flex flex-wrap gap-2">
                <button v-for="t in propositions" :key="t.id" type="button" class="min-h-9 rounded-full border px-3 text-sm outline-none transition-colors focus-visible:ring-2 focus-visible:ring-brand-500" :class="formulaire.autre_motif === t.libelle ? 'border-brand-600 bg-brand-50 text-brand-800' : 'border-gray-300 text-slate-600 hover:bg-gray-50'" :aria-pressed="formulaire.autre_motif === t.libelle" @click="proposer(t)">{{ t.libelle }}</button>
              </div>
              <Input v-if="autre" v-model="formulaire.autre_motif" maxlength="190" class="mt-2.5" placeholder="Ex. : frais de soutenance" aria-label="Quel paiement ?" />
            </div>
          </div>
          <p v-if="erreurFrais || erreurs.autre_motif" class="mt-2 text-sm text-destructive">{{ erreurFrais || erreurs.autre_motif }}</p>
        </fieldset>

        <div class="grid gap-4 py-4">
          <SpecimenRecu v-if="auBanque" />
          <div class="grid gap-4 sm:grid-cols-2">
            <ChampFormulaire libelle="Moyen de paiement" pour="versement-mode" :erreur="erreurs.mode" requis>
              <Select v-model="formulaire.mode">
                <SelectTrigger id="versement-mode" class="w-full"><SelectValue /></SelectTrigger>
                <SelectContent>
                  <SelectItem value="virement">Versement bancaire</SelectItem>
                  <SelectItem value="mobile_money">Mobile Money</SelectItem>
                  <SelectItem value="cheque">Chèque</SelectItem>
                </SelectContent>
              </Select>
            </ChampFormulaire>
            <ChampFormulaire v-if="auBanque" libelle="N° de reçu" pour="versement-recu" :erreur="erreurs.numero_recu" requis>
              <Input id="versement-recu" v-model="formulaire.numero_recu" maxlength="50" autocomplete="off" placeholder="Ex. : 781245" />
            </ChampFormulaire>
            <ChampFormulaire :libelle="auBanque ? 'Référence du paiement' : formulaire.mode === 'cheque' ? 'N° du chèque' : 'N° de transaction'" pour="versement-reference" :erreur="erreurs.reference" requis>
              <Input id="versement-reference" v-model="formulaire.reference" maxlength="50" autocomplete="off" :placeholder="auBanque ? 'Ex. : 8452103' : undefined" />
            </ChampFormulaire>
            <ChampFormulaire libelle="Date du versement" pour="versement-date" :erreur="erreurs.date_versement" requis>
              <Input id="versement-date" v-model="formulaire.date_versement" type="date" :max="aujourdhui()" />
            </ChampFormulaire>
            <ChampFormulaire libelle="Montant versé (Ar)" pour="versement-montant" :erreur="erreurs.montant" :aide="formulaire.montant ? formaterMontant(Number(formulaire.montant)) : undefined" requis>
              <Input id="versement-montant" v-model.number="formulaire.montant" type="number" min="1" inputmode="numeric" @input="montantSaisi = true" />
            </ChampFormulaire>
            <ChampFormulaire libelle="Nom du payeur" pour="versement-payeur" :erreur="erreurs.nom_payeur" aide="Comme sur le reçu." requis>
              <Input id="versement-payeur" v-model="formulaire.nom_payeur" maxlength="150" autocomplete="off" />
            </ChampFormulaire>
          </div>
        </div>

        <div class="grid gap-2 py-4">
          <p class="text-sm font-medium text-slate-700">Reçu ou bordereau de versement<span v-if="!corrigee" class="text-destructive" aria-hidden="true">*</span></p>
          <a v-if="corrigee && !justificatif" :href="corrigee.justificatif.url" target="_blank" rel="noopener" class="inline-flex items-center gap-2 justify-self-start text-sm text-brand-800 underline-offset-2 hover:underline"><Paperclip class="size-4" aria-hidden="true" /> Reçu déjà envoyé</a>
          <ChampJustificatif v-model="justificatif" :erreur="erreurs.justificatif" :aide="corrigee ? 'Joignez un autre fichier seulement si le reçu était illisible.' : 'Photo bien lisible ou scan du reçu (JPG, PNG ou PDF, 10 Mo au plus).'" />
        </div>

        <label class="grid gap-1.5 py-4 text-sm font-medium text-slate-700">
          Message (facultatif)
          <Textarea v-model="formulaire.message" rows="2" maxlength="500" class="font-normal" />
          <span v-if="erreurs.message" class="font-normal text-destructive">{{ erreurs.message }}</span>
        </label>
      </form>

      <DialogFooter class="border-t border-gray-200 pt-4">
        <Button variant="outline" @click="ouvert = false">Annuler</Button>
        <Button type="submit" form="form-versement" :disabled="envoi"><Loader2 v-if="envoi" class="animate-spin" /><Send v-else /> Envoyer à la scolarité</Button>
      </DialogFooter>
    </DialogContent>
  </Dialog>
</template>
