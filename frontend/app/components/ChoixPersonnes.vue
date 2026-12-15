<script setup lang="ts">
import { AtSign, ClipboardPaste, Loader2, Phone, Search, X } from '@lucide/vue'
import { useDebounceFn } from '@vueuse/core'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Textarea } from '@/components/ui/textarea'
import type { CanalDiffusion, PersonneChoisie } from '~/types'

/**
 * Destinataires choisis un à un : doctorant, candidat ou membre d'équipe trouvés par leur nom, leur matricule
 * ou leur adresse, ou une adresse e-mail (ou un numéro de mobile, pour un SMS) saisie en entier.
 */
const props = defineProps<{ erreur?: string, canal: CanalDiffusion }>()
const parEmail = computed(() => props.canal !== 'sms')
const parSms = computed(() => props.canal !== 'email')
const modele = defineModel<PersonneChoisie[]>({ required: true })
const api = useApi()

const MAX = 200
const TYPES: Record<PersonneChoisie['type'], string> = { doctorant: 'Doctorant', candidat: 'Candidat', membre: "Membre d'équipe", adresse: 'Adresse saisie', numero: 'Numéro saisi' }

const texte = ref('')
const resultats = ref<PersonneChoisie[]>([])
const recherche = ref(false)
const ouvert = ref(false)
const chercher = useDebounceFn(async (valeur: string) => {
  if (valeur.trim().length < 2) {
    resultats.value = []
    return
  }
  recherche.value = true
  try {
    resultats.value = (await api<{ data: PersonneChoisie[] }>('/api/diffusions/personnes', { query: { recherche: valeur.trim() } })).data
  }
  catch {
    resultats.value = []
  }
  finally {
    recherche.value = false
  }
}, 250)
watch(texte, (valeur) => {
  ouvert.value = valeur.trim().length >= 2
  chercher(valeur)
})

/* Une adresse complète peut s'ajouter telle quelle */
const adresse = computed(() => {
  const valeur = texte.value.trim().toLowerCase()
  return parEmail.value && /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(valeur) && !resultats.value.some(p => p.email === valeur) ? valeur : null
})
const choisie = (cle: string) => modele.value.some(p => p.cle === cle)

/* Un numéro de mobile malgache aussi, si un SMS part */
const numero = computed(() => {
  const chiffres = texte.value.replace(/[\s.-]/g, '').replace(/^(\+261|00261|261)/, '0')
  return parSms.value && /^03\d{8}$/.test(chiffres) ? `+261${chiffres.slice(1)}` : null
})
/* Ce qui manque à une personne pour le canal choisi */
const manque = (p: PersonneChoisie) => props.canal === 'email' ? (p.email ? null : 'sans e-mail') : props.canal === 'sms' ? (p.telephone ? null : 'sans numéro') : !p.email ? 'SMS seulement' : !p.telephone ? 'e-mail seulement' : null

function ajouter(personne: PersonneChoisie) {
  if (!choisie(personne.cle) && modele.value.length < MAX) modele.value = [...modele.value, personne]
  texte.value = ''
  resultats.value = []
  ouvert.value = false
}
function ajouterAdresse() {
  if (adresse.value) ajouter({ cle: `adresse:${adresse.value}`, type: 'adresse', nom: adresse.value, email: adresse.value, telephone: '', detail: null })
}
function ajouterNumero() {
  if (numero.value) ajouter({ cle: `numero:${numero.value}`, type: 'numero', nom: numero.value, email: '', telephone: numero.value, detail: null })
}
function valider() {
  if (adresse.value) ajouterAdresse()
  else if (numero.value) ajouterNumero()
  else if (resultats.value[0]) ajouter(resultats.value[0])
}
/* Liste collée d'un coup (Excel, carnet d'adresses, e-mail reçu) : le serveur reconnaît les personnes connues,
   retire les doublons et met à part les adresses fausses */
const zoneListe = ref(false)
const listeCollee = ref('')
const importation = ref(false)
const bilan = ref<{ ajoutees: number, deja: number, doublons: number, refusees: string[], restees: number } | null>(null)
const estUneListe = (t: string) => /[\n;,\t]/.test(t.trim()) || (t.match(/@/g)?.length ?? 0) > 1
async function importer(brut: string) {
  if (!brut.trim()) return
  importation.value = true
  bilan.value = null
  try {
    const reponse = await api<{ data: PersonneChoisie[], refusees: string[], doublons: number }>('/api/diffusions/personnes/coller', { method: 'POST', body: { texte: brut, canal: props.canal } })
    const nouvelles = reponse.data.filter(p => !choisie(p.cle))
    const place = Math.max(0, MAX - modele.value.length)
    modele.value = [...modele.value, ...nouvelles.slice(0, place)]
    bilan.value = { ajoutees: Math.min(place, nouvelles.length), deja: reponse.data.length - nouvelles.length, doublons: reponse.doublons, refusees: reponse.refusees, restees: Math.max(0, nouvelles.length - place) }
    listeCollee.value = ''
    zoneListe.value = false
    texte.value = ''
    ouvert.value = false
  }
  catch (e) {
    toast.error(messageErreur(e))
  }
  finally {
    importation.value = false
  }
}
function coller(evenement: ClipboardEvent) {
  const brut = evenement.clipboardData?.getData('text') ?? ''
  if (!estUneListe(brut)) return
  evenement.preventDefault()
  importer(brut)
}
function toutRetirer() {
  modele.value = []
  bilan.value = null
}
function retirer(cle: string) {
  modele.value = modele.value.filter(p => p.cle !== cle)
}
function quitter(evenement: FocusEvent) {
  if (!(evenement.currentTarget as HTMLElement).contains(evenement.relatedTarget as Node | null)) ouvert.value = false
}
</script>

<template>
  <div class="grid gap-3">
    <div class="relative" @focusout="quitter">
      <label for="choix-personne" class="sr-only">Chercher une personne</label>
      <Search class="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" aria-hidden="true" />
      <Input
        id="choix-personne"
        v-model="texte"
        type="search"
        autocomplete="off"
        class="pl-9"
        :placeholder="parEmail ? 'Nom, matricule ou adresse e-mail' : 'Nom, matricule ou numéro'"
        :disabled="modele.length >= MAX"
        role="combobox"
        aria-controls="choix-personne-liste"
        :aria-expanded="ouvert"
        @keydown.enter.prevent="valider"
        @paste="coller"
        @keydown.esc="ouvert = false"
        @focus="ouvert = texte.trim().length >= 2"
      />
      <ul
        v-if="ouvert"
        id="choix-personne-liste"
        role="listbox"
        class="absolute inset-x-0 top-full z-20 mt-1 max-h-72 overflow-y-auto rounded-md border border-gray-200 bg-white py-1 shadow-md"
      >
        <li v-if="recherche && !resultats.length" class="flex items-center gap-2 px-3 py-2 text-sm text-slate-500"><Loader2 class="size-4 animate-spin" /> Recherche...</li>
        <li v-for="p in resultats" :key="p.cle" role="option" :aria-selected="choisie(p.cle)">
          <button type="button" class="flex w-full items-start gap-2 px-3 py-2 text-start hover:bg-gray-50 disabled:opacity-50" :disabled="choisie(p.cle)" @click="ajouter(p)">
            <span class="min-w-0 flex-1">
              <span class="block truncate text-sm font-medium text-slate-800">{{ p.nom }}</span>
              <span class="block truncate text-xs text-slate-500">{{ parEmail ? p.email || p.telephone : p.telephone || p.email }}<template v-if="p.detail">, {{ p.detail }}</template></span>
            </span>
            <span class="flex-none rounded-full bg-gray-100 px-2 py-0.5 text-xs text-slate-600">{{ choisie(p.cle) ? 'Ajouté' : TYPES[p.type] }}</span>
          </button>
        </li>
        <li v-if="adresse" role="option" :aria-selected="false">
          <button type="button" class="flex w-full items-center gap-2 px-3 py-2 text-start text-sm text-brand-800 hover:bg-gray-50" @click="ajouterAdresse">
            <AtSign class="size-4 flex-none" aria-hidden="true" /> Ajouter l'adresse {{ adresse }}
          </button>
        </li>
        <li v-if="numero" role="option" :aria-selected="false">
          <button type="button" class="flex w-full items-center gap-2 px-3 py-2 text-start text-sm text-brand-800 hover:bg-gray-50" @click="ajouterNumero">
            <Phone class="size-4 flex-none" aria-hidden="true" /> Ajouter le numéro {{ numero }}
          </button>
        </li>
        <li v-if="!recherche && !resultats.length && !adresse && !numero" class="px-3 py-2 text-sm text-slate-500">Aucun résultat. Saisissez {{ canal === 'sms' ? 'un numéro de mobile complet' : canal === 'email' ? 'une adresse e-mail complète' : 'une adresse ou un numéro complet' }} pour l'ajouter.</li>
      </ul>
    </div>

    <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
      <Button type="button" variant="outline" size="sm" :disabled="modele.length >= MAX || importation" @click="zoneListe = !zoneListe">
        <Loader2 v-if="importation" class="animate-spin" /><ClipboardPaste v-else /> Coller une liste
      </Button>
      <p class="text-xs text-slate-500">Copiez des adresses{{ parSms ? ' ou des numéros' : '' }} (Excel, carnet d'adresses, e-mail) et collez-les ici ou dans la recherche : 200 au plus.</p>
    </div>
    <div v-if="zoneListe" class="grid gap-2">
      <Textarea v-model="listeCollee" rows="5" class="resize-y font-mono text-xs" :placeholder="parSms ? 'rakoto@exemple.mg; 034 12 345 67\nrabe@exemple.mg' : 'rakoto@exemple.mg; rabe@exemple.mg\nRasoa <rasoa@exemple.mg>'" aria-label="Liste d'adresses à ajouter" />
      <div class="flex gap-2">
        <Button type="button" size="sm" :disabled="!listeCollee.trim() || importation" @click="importer(listeCollee)"><Loader2 v-if="importation" class="animate-spin" /> Ajouter ces personnes</Button>
        <Button type="button" variant="ghost" size="sm" @click="zoneListe = false; listeCollee = ''">Annuler</Button>
      </div>
    </div>
    <div v-if="bilan" role="status" class="grid gap-0.5 rounded-md border px-3 py-2 text-sm" :class="bilan.refusees.length || bilan.restees ? 'border-sun-300 bg-sun-50 text-sun-800' : 'border-brand-200 bg-brand-50 text-brand-800'">
      <p class="font-medium">{{ bilan.ajoutees }} personne{{ bilan.ajoutees > 1 ? 's' : '' }} ajoutée{{ bilan.ajoutees > 1 ? 's' : '' }}<template v-if="bilan.deja">, {{ bilan.deja }} déjà dans la liste</template><template v-if="bilan.doublons">, {{ bilan.doublons }} doublon{{ bilan.doublons > 1 ? 's' : '' }} retiré{{ bilan.doublons > 1 ? 's' : '' }}</template>.</p>
      <p v-if="bilan.restees">{{ bilan.restees }} non ajoutée{{ bilan.restees > 1 ? 's' : '' }} : {{ MAX }} personnes au plus par message.</p>
      <p v-if="bilan.refusees.length" class="break-words">Adresse{{ bilan.refusees.length > 1 ? 's' : '' }} non valable{{ bilan.refusees.length > 1 ? 's' : '' }}, à corriger : {{ bilan.refusees.join(', ') }}</p>
    </div>

    <div v-if="modele.length > 3" class="flex items-center justify-between text-sm">
      <span class="font-medium text-slate-700">{{ modele.length }} personne{{ modele.length > 1 ? 's' : '' }} choisie{{ modele.length > 1 ? 's' : '' }}</span>
      <button type="button" class="text-slate-500 hover:text-destructive hover:underline" @click="toutRetirer">Tout retirer</button>
    </div>
    <ul v-if="modele.length" class="grid max-h-96 gap-1.5 overflow-y-auto">
      <li v-for="p in modele" :key="p.cle" class="flex items-center gap-2 rounded-md border border-gray-200 px-3 py-1.5">
        <span class="min-w-0 flex-1">
          <span class="block break-words text-sm font-medium leading-snug text-slate-800">{{ p.nom }}</span>
          <span class="block truncate text-xs text-slate-500">{{ TYPES[p.type] }}<template v-if="!['adresse', 'numero'].includes(p.type)">, {{ canal === 'sms' ? p.telephone || p.email : p.email || p.telephone }}</template></span>
          <span v-if="manque(p)" class="block text-xs text-sun-800">{{ manque(p) }}</span>
        </span>
        <button type="button" class="rounded p-1 text-slate-400 hover:bg-gray-100 hover:text-destructive" :aria-label="`Retirer ${p.nom}`" @click="retirer(p.cle)"><X class="size-4" /></button>
      </li>
    </ul>
    <p v-else class="text-[0.8rem] text-slate-500">Cherchez un doctorant, un candidat ou un membre d'équipe, ou saisissez {{ canal === 'sms' ? 'un numéro' : canal === 'email' ? 'une adresse' : 'une adresse ou un numéro' }}.</p>
    <p v-if="erreur" class="text-sm text-destructive">{{ erreur }}</p>
  </div>
</template>
