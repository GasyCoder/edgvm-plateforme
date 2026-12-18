<script setup lang="ts">
import { Loader2, MailCheck, Send } from '@lucide/vue'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Switch } from '@/components/ui/switch'
import { Textarea } from '@/components/ui/textarea'
import type { DestinataireEvaluation } from '~/types'

/**
 * Envoi du résultat des évaluations choisies : au doctorant (cloche et e-mail, fiche d'évaluation signée),
 * et au directeur de thèse en copie si la case est cochée (e-mail à saisir s'il n'est pas dans le répertoire).
 * « Envoyer à » : l'adresse du compte (cloche et e-mail), ou une autre saisie par la scolarité (adresse personnelle, autre personne) :
 * l'e-mail part là seulement, sans cloche pour le doctorant.
 * « M'envoyer un essai » : l'e-mail et la fiche (« APERÇU ») à la scolarité seule, rien ne change dans le dossier ;
 * seul possible quand l'envoi des résultats est bloqué (`bloque`).
 */
const props = defineProps<{ ids: number[], bloque?: boolean }>()
const emit = defineEmits<{ envoye: [] }>()
const ouvert = defineModel<boolean>('open', { default: false })

const api = useApi()
const { utilisateur } = useAuth()
const chargement = ref(false)
const occupe = ref(false)
const destinataires = ref<DestinataireEvaluation[]>([])
const copie = ref(false)
const message = ref('')
const emails = reactive<Record<string, string>>({})
/* Adresse d'envoi de chaque évaluation, préremplie avec celle du compte */
const adresses = reactive<Record<number, string>>({})
const erreurs = ref<Record<string, string>>({})

watch(ouvert, async (valeur) => {
  if (!valeur || !props.ids.length) return
  copie.value = false
  message.value = ''
  erreurs.value = {}
  Object.keys(emails).forEach(cle => delete emails[cle])
  adresseEssai.value = adresseRetenue() ?? utilisateur.value?.email ?? ''
  chargement.value = true
  try {
    const reponse = await api<{ data: DestinataireEvaluation[] }>('/api/evaluations/destinataires', { query: { 'ids[]': props.ids } })
    destinataires.value = reponse.data
    Object.keys(adresses).forEach(cle => delete adresses[Number(cle)])
    reponse.data.forEach((d) => { adresses[d.id] = d.compte_actif ? d.email ?? '' : '' })
  }
  catch (e) {
    toast.error(messageErreur(e))
    ouvert.value = false
  }
  finally {
    chargement.value = false
  }
})

/** Directeurs sans e-mail connu (une seule fois chacun) : à saisir si la copie est demandée */
const directeursSansEmail = computed(() => [...new Set(destinataires.value.filter(d => d.directeur && !d.directeur_email).map(d => d.directeur as string))])
const memeAdresse = (d: DestinataireEvaluation) => (adresses[d.id] ?? '').trim().toLowerCase() === (d.email ?? '').toLowerCase()
/* Ce que reçoit chaque doctorant : e-mail au compte, à une autre adresse, ou cloche seulement */
const envoiDe = (d: DestinataireEvaluation): 'compte' | 'autre' | 'cloche' => {
  const adresse = (adresses[d.id] ?? '').trim()
  if (!adresse) return 'cloche'
  return memeAdresse(d) && d.compte_actif ? 'compte' : 'autre'
}
const sansEmail = computed(() => destinataires.value.filter(d => envoiDe(d) === 'cloche').length)

/* Essai à sa propre adresse, retenue sur cet appareil ; pour plusieurs évaluations, celle du premier doctorant */
const CLE_ESSAI = 'edgvm-adresse-essai'
const adresseEssai = ref('')
const essaiEnCours = ref(false)
function adresseRetenue(): string | null {
  try { return localStorage.getItem(CLE_ESSAI) }
  catch { return null }
}
async function essayer() {
  const premier = destinataires.value[0]
  if (!premier || essaiEnCours.value) return
  essaiEnCours.value = true
  erreurs.value = {}
  const adresse = adresseEssai.value.trim()
  try {
    const reponse = await api<{ message: string }>('/api/evaluations/essai', { method: 'POST', body: { id: premier.id, adresse, message: message.value.trim() || null } })
    try { localStorage.setItem(CLE_ESSAI, adresse) }
    catch { /* stockage refusé : l'adresse sera à réécrire */ }
    toast.success(reponse.message)
  }
  catch (e) {
    erreurs.value = erreursDeValidation(e)
    if (!Object.keys(erreurs.value).length) toast.error(messageErreur(e))
  }
  finally {
    essaiEnCours.value = false
  }
}

async function envoyer() {
  if (props.bloque) return
  occupe.value = true
  erreurs.value = {}
  try {
    const reponse = await api<{ message: string }>('/api/evaluations/notifier', {
      method: 'POST',
      body: {
        ids: props.ids,
        directeur_en_copie: copie.value,
        message: message.value.trim() || null,
        emails_directeurs: copie.value ? Object.fromEntries(Object.entries(emails).filter(([, v]) => v.trim())) : {},
        adresses: Object.fromEntries(destinataires.value.filter(d => envoiDe(d) === 'autre').map(d => [d.id, adresses[d.id]!.trim()])),
      },
    })
    toast.success(reponse.message)
    emit('envoye')
    ouvert.value = false
  }
  catch (e) {
    erreurs.value = erreursDeValidation(e)
    if (!Object.keys(erreurs.value).length) toast.error(messageErreur(e))
  }
  finally {
    occupe.value = false
  }
}
</script>

<template>
  <Dialog v-model:open="ouvert">
    <DialogContent class="max-h-[96dvh] gap-4 overflow-y-auto sm:max-w-xl">
      <DialogHeader>
        <DialogTitle v-if="bloque">Essai du résultat {{ destinataires[0] && !chargement ? `de ${destinataires[0].doctorant}` : '' }}</DialogTitle>
        <DialogTitle v-else>Envoyer le résultat {{ ids.length > 1 ? `à ${ids.length} doctorants` : destinataires[0] && !chargement ? `à ${destinataires[0].doctorant}` : '' }} ?</DialogTitle>
        <DialogDescription v-if="bloque">
          L'envoi aux doctorants est bloqué. Vous pouvez recevoir l'e-mail et la fiche pour les relire : le doctorant ne reçoit rien et ne voit rien.
        </DialogDescription>
        <DialogDescription v-else>
          Rien ne part avant « Envoyer ». Le résultat arrive dans la cloche et par e-mail, avec la fiche d'évaluation signée (sans les remarques réservées à l'École). Changez « Envoyer à » pour l'envoyer seulement à une autre adresse, sans la cloche.
        </DialogDescription>
      </DialogHeader>

      <div v-if="chargement" class="grid gap-2">
        <div v-for="n in 3" :key="n" class="h-9 animate-pulse rounded bg-gray-100" />
      </div>

      <form v-else id="form-notifier" class="grid gap-4" @submit.prevent="envoyer">
        <template v-if="!bloque">
        <ul class="max-h-72 divide-y overflow-y-auto rounded-md border border-gray-300 text-sm">
          <li v-for="d in destinataires" :key="d.id" class="grid gap-1.5 px-3 py-2.5">
            <span class="font-medium text-slate-700">{{ d.doctorant }}</span>
            <label class="grid gap-1 sm:grid-cols-[auto_minmax(0,1fr)] sm:items-center sm:gap-2">
              <span class="text-xs text-slate-500">Envoyer à</span>
              <Input
                v-model="adresses[d.id]" type="email" autocomplete="off" placeholder="adresse@exemple.mg" class="h-8"
                :aria-label="`Adresse d'envoi pour ${d.doctorant}`" :aria-invalid="!!erreurs[`adresses.${d.id}`]"
              />
            </label>
            <p v-if="erreurs[`adresses.${d.id}`]" class="text-xs text-destructive">{{ erreurs[`adresses.${d.id}`] }}</p>
            <p v-else-if="envoiDe(d) === 'autre'" class="text-xs text-sun-800">
              E-mail à cette adresse seulement<template v-if="d.email && !memeAdresse(d)">, au lieu de {{ d.email }}</template><template v-if="!d.compte_actif"> (compte non activé)</template> : pas de cloche pour le doctorant.
            </p>
            <p v-else-if="envoiDe(d) === 'cloche'" class="text-xs text-slate-500">{{ d.compte_actif ? 'Sans adresse' : `Compte non activé${d.email ? ` (${d.email})` : ''}` }} : cloche seulement, sauf si vous écrivez une adresse.</p>
          </li>
        </ul>
        <p v-if="sansEmail" class="text-xs text-slate-500">
          {{ sansEmail }} doctorant{{ sansEmail > 1 ? 's' : '' }} sans adresse d'envoi : le résultat les attendra dans la cloche.
        </p>

        <label class="flex items-center justify-between gap-4 rounded-md border border-gray-300 px-3 py-2.5 text-sm font-medium" for="copie-directeur">
          Mettre le directeur de thèse en copie
          <Switch id="copie-directeur" v-model="copie" />
        </label>

        <div v-if="copie && directeursSansEmail.length" class="grid gap-2 rounded-md bg-sun-50 p-3">
          <p class="text-sm text-sun-800">E-mail introuvable dans les membres d'équipe : saisissez-le, il y sera ajouté.</p>
          <label v-for="directeur in directeursSansEmail" :key="directeur" class="grid gap-1 text-sm">
            <span class="text-slate-700">{{ directeur }}</span>
            <Input v-model="emails[directeur]" type="email" placeholder="adresse@exemple.mg" class="bg-white" />
          </label>
        </div>
        <p v-if="erreurs.emails_directeurs" class="text-sm text-destructive">{{ erreurs.emails_directeurs }}</p>
        <p v-for="(texte, cle) in erreurs" v-show="String(cle).startsWith('emails_directeurs.')" :key="cle" class="text-sm text-destructive">{{ texte }}</p>

        </template>

        <label class="grid gap-1.5 text-sm font-medium" for="message-resultat">
          Message de la scolarité (facultatif)
          <Textarea id="message-resultat" v-model="message" rows="3" maxlength="1000" placeholder="Ex. : passez à la scolarité pour vos droits d'inscription." class="font-normal" />
        </label>
        <p v-if="erreurs.message" class="text-sm text-destructive">{{ erreurs.message }}</p>

        <div class="grid gap-1.5 border-t border-gray-200 pt-4">
          <label class="text-sm font-medium" for="adresse-essai">Essai, à votre adresse</label>
          <div class="flex flex-col gap-2 sm:flex-row">
            <Input id="adresse-essai" v-model="adresseEssai" type="email" autocomplete="email" placeholder="adresse@exemple.mg" class="sm:flex-1" :aria-invalid="!!erreurs.adresse" aria-describedby="aide-essai" @keydown.enter.prevent="essayer" />
            <Button type="button" :variant="bloque ? 'default' : 'outline'" :disabled="essaiEnCours || occupe || !adresseEssai.trim()" @click="essayer"><Loader2 v-if="essaiEnCours" class="animate-spin" /><MailCheck v-else /> M'envoyer un essai</Button>
          </div>
          <p v-if="erreurs.adresse || erreurs.id" class="text-sm text-destructive">{{ erreurs.adresse || erreurs.id }}</p>
          <p id="aide-essai" class="text-xs text-slate-500">
            {{ ids.length > 1 && destinataires[0] ? `Celui de ${destinataires[0].doctorant}. ` : '' }}Le doctorant ne reçoit rien et son dossier ne change pas.
          </p>
        </div>
      </form>

      <DialogFooter>
        <Button variant="outline" @click="ouvert = false">{{ bloque ? 'Fermer' : 'Annuler' }}</Button>
        <Button v-if="!bloque" type="submit" form="form-notifier" :disabled="occupe || chargement || essaiEnCours"><Loader2 v-if="occupe" class="animate-spin" /><Send v-else /> Envoyer</Button>
      </DialogFooter>
    </DialogContent>
  </Dialog>
</template>
