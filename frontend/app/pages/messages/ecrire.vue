<script setup lang="ts">
import { Contact, FlaskConical, Loader2, Mail, MessageSquareText, MessagesSquare, Paperclip, Save, Send, TriangleAlert, UserCheck, Users, UsersRound, X } from '@lucide/vue'
import type { Component } from 'vue'
import { useDebounceFn } from '@vueuse/core'
import { toast } from 'vue-sonner'
import { AlertDialog, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from '@/components/ui/alert-dialog'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Skeleton } from '@/components/ui/skeleton'
import { Textarea } from '@/components/ui/textarea'
import type { CanalDiffusion, CibleDiffusion, CompteDestinataires, Diffusion, EtatSms, Pagine, PersonneChoisie, PieceDiffusion, Ressource, Seance, SujetDiffusion } from '~/types'

/*
 * Écrire un message de l'École, par e-mail, SMS ou les deux : destinataires (doctorants, membres d'équipe ou les deux), ce qu'il concerne,
 * objet, message et pièces jointes. Brouillon, essai à sa propre adresse, puis envoi confirmé.
 */
definePageMeta({ roles: ['super_admin'] })
useHead({ title: 'Écrire un message' })

const route = useRoute()
const router = useRouter()
const api = useApi()
const { equipes } = useReferentiels()

const SUJETS: { valeur: SujetDiffusion, libelle: string }[] = [
  { valeur: 'information', libelle: 'Information générale' },
  { valeur: 'inscription', libelle: 'Inscriptions et réinscriptions' },
  { valeur: 'paiement', libelle: 'Frais et paiements' },
  { valeur: 'seance', libelle: 'Séance ou soutenance' },
  { valeur: 'evaluation', libelle: 'Évaluations' },
  { valeur: 'these', libelle: 'Thèse et comité de suivi' },
  { valeur: 'acte', libelle: 'Attestations et actes' },
  { valeur: 'document', libelle: "Documents de l'École" },
]
const CIBLES: { valeur: CibleDiffusion, libelle: string, icone: Component }[] = [
  { valeur: 'doctorants', libelle: 'Tous les doctorants', icone: Users },
  { valeur: 'membres', libelle: "Tous les membres d'équipe", icone: Contact },
  { valeur: 'tous', libelle: 'Doctorants et membres', icone: UsersRound },
  { valeur: 'personnes', libelle: 'Personnes choisies', icone: UserCheck },
]
const CANAUX: { valeur: CanalDiffusion, libelle: string, icone: Component }[] = [
  { valeur: 'email', libelle: 'E-mail', icone: Mail },
  { valeur: 'sms', libelle: 'SMS', icone: MessageSquareText },
  { valeur: 'les_deux', libelle: 'Les deux', icone: MessagesSquare },
]
const NIVEAUX = [{ valeur: 'tous', libelle: 'Tous les niveaux' }, { valeur: 'D1', libelle: 'D1' }, { valeur: 'D2', libelle: 'D2' }, { valeur: 'D3', libelle: 'D3' }, { valeur: 'derogation', libelle: 'En dérogation' }]
const PIECES_MAX = 5
const TAILLE_MAX = 10 * 1024 * 1024

const id = ref<number | null>(Number(route.query.brouillon) || null)
const formulaire = reactive({
  canal: 'email' as CanalDiffusion,
  texte_sms: '',
  objet: '',
  contenu: '',
  sujet: 'information' as SujetDiffusion,
  seance: 'aucune',
  cible: 'doctorants' as CibleDiffusion,
  equipe: 'toutes',
  niveau: 'tous',
})
const personnes = ref<PersonneChoisie[]>([])
const parEmail = computed(() => formulaire.canal !== 'sms')
const parSms = computed(() => formulaire.canal !== 'email')
const nomMessage = computed(() => ({ email: 'l\'e-mail', sms: 'le SMS', les_deux: 'le message' })[formulaire.canal])

/* SMS : état du compte, texte tel qu'il partira et nombre de SMS par personne */
const { data: compteSms } = useAsyncData('etat-sms', () => api<Ressource<EtatSms>>('/api/sms').then(r => r.data), { lazy: true })
const smsPrepare = computed(() => formulaire.texte_sms.trim() ? preparerSms(formulaire.texte_sms) : '')
const smsParPersonne = computed(() => nombreSms(smsPrepare.value))
const auChoix = computed(() => formulaire.cible === 'personnes')
const gardees = ref<PieceDiffusion[]>([])
const nouvelles = ref<File[]>([])
const erreurs = ref<Record<string, string>>({})

/* Brouillon à reprendre */
const { status: chargement } = useAsyncData(`diffusion-brouillon-${id.value ?? 'nouveau'}`, async () => {
  if (!id.value) return null
  const { data } = await api<Ressource<Diffusion>>(`/api/diffusions/${id.value}`)
  if (data.statut !== 'brouillon') {
    await navigateTo(`/messages/${data.id}`, { replace: true })
    return null
  }
  Object.assign(formulaire, {
    canal: data.canal,
    texte_sms: data.texte_sms ?? '',
    objet: data.objet ?? '',
    contenu: data.contenu ?? '',
    sujet: data.sujet,
    seance: data.seance_id ? String(data.seance_id) : 'aucune',
    cible: data.cible ?? 'doctorants',
    equipe: data.equipe_accueil_id ? String(data.equipe_accueil_id) : 'toutes',
    niveau: data.niveau ?? 'tous',
  })
  gardees.value = data.pieces ?? []
  personnes.value = data.personnes ?? []
  return data
})
const pret = computed(() => !id.value || chargement.value === 'success')

/* Depuis la fiche d'un doctorant ou d'un candidat, ou la liste des membres d'équipe : l'e-mail leur est adressé */
onMounted(async () => {
  const { doctorant, membres, equipe, cible, seance, qui, passages } = route.query
  if (!id.value && typeof seance === 'string' && /^\d+$/.test(seance)) {
    formulaire.sujet = 'seance'
    formulaire.seance = seance
    try {
      const { data } = await api<{ data: PersonneChoisie[] }>('/api/diffusions/personnes', { query: { seance, qui: typeof qui === 'string' ? qui : undefined, passages: typeof passages === 'string' ? passages : undefined } })
      formulaire.cible = 'personnes'
      personnes.value = data
      if (!data.length) toast.warning('Personne à prévenir dans cette séance pour ce choix.')
    }
    catch (e) {
      toast.error(messageErreur(e))
    }
    return
  }
  if (!id.value && typeof equipe === 'string' && /^\d+$/.test(equipe)) {
    formulaire.cible = cible === 'doctorants' || cible === 'membres' ? cible : 'tous'
    formulaire.equipe = equipe
    return
  }
  const query = typeof membres === 'string' && membres ? { membres } : typeof doctorant === 'string' && doctorant ? { doctorant } : null
  if (id.value || !query) return
  try {
    const { data } = await api<{ data: PersonneChoisie[] }>('/api/diffusions/personnes', { query })
    formulaire.cible = 'personnes'
    personnes.value = data
    const demandes = typeof membres === 'string' && membres ? membres.split(',').length : 1
    if (data.length < demandes) toast.warning(`${demandes - data.length} personne${demandes - data.length > 1 ? 's' : ''} sans e-mail ni numéro, non ajoutée${demandes - data.length > 1 ? 's' : ''}.`)
  }
  catch (e) {
    toast.error(messageErreur(e))
  }
})

/* Séances à venir, pour un e-mail qui en parle ; une séance déjà passée choisie ailleurs (fiche, brouillon) s'y ajoute */
const { data: seancesAVenir } = useAsyncData('diffusion-seances', () => api<Pagine<Seance>>('/api/seances', { query: { periode: 'a_venir' } })
  .then(r => r.data.filter(s => s.statut !== 'annulee')), { default: () => [] as Seance[], lazy: true })
const seanceChoisie = ref<Seance | null>(null)
const seances = computed(() => seanceChoisie.value && !seancesAVenir.value.some(s => s.id === seanceChoisie.value!.id)
  ? [seanceChoisie.value, ...seancesAVenir.value]
  : seancesAVenir.value)
watch(() => formulaire.seance, async (valeur) => {
  if (valeur === 'aucune' || seances.value.some(s => String(s.id) === valeur)) return
  try {
    seanceChoisie.value = (await api<Ressource<Seance>>(`/api/seances/${valeur}`)).data
  }
  catch {
    seanceChoisie.value = null
  }
})

/* Nombre de personnes qui recevront l'e-mail, recalculé à chaque choix */
const compte = ref<CompteDestinataires | null>(null)
const compteEnCours = ref(false)
const compter = useDebounceFn(async () => {
  if (auChoix.value) return
  compteEnCours.value = true
  try {
    const { data } = await api<Ressource<CompteDestinataires>>('/api/diffusions/destinataires', { query: requeteDestinataires() })
    compte.value = data
  }
  catch {
    compte.value = null
  }
  finally {
    compteEnCours.value = false
  }
}, 250)
function requeteDestinataires() {
  return {
    cible: formulaire.cible,
    canal: formulaire.canal,
    equipe_accueil_id: formulaire.equipe === 'toutes' ? undefined : formulaire.equipe,
    niveau: formulaire.cible === 'membres' || formulaire.niveau === 'tous' ? undefined : formulaire.niveau,
  }
}
watch(() => [formulaire.canal, formulaire.cible, formulaire.equipe, formulaire.niveau], compter, { immediate: true })

const resumeCompte = computed(() => {
  const c = compte.value
  if (!c) return ''
  const parts = [
    formulaire.cible !== 'membres' ? `${c.doctorants} doctorant${c.doctorants > 1 ? 's' : ''}` : null,
    formulaire.cible !== 'doctorants' ? `${c.membres} membre${c.membres > 1 ? 's' : ''} d'équipe` : null,
  ].filter(Boolean)
  return parts.join(' et ')
})
/* Nombre de personnes qui recevront l'e-mail, quel que soit le choix */
const total = computed(() => auChoix.value
  ? personnes.value.filter(p => (parEmail.value && p.email) || (parSms.value && p.telephone)).length
  : compte.value?.total ?? 0)
const nombreEmails = computed(() => !parEmail.value ? 0 : auChoix.value ? personnes.value.filter(p => p.email).length : compte.value?.emails ?? 0)
const nombreSmsTotal = computed(() => !parSms.value ? 0 : (auChoix.value ? personnes.value.filter(p => p.telephone).length : compte.value?.sms ?? 0))
const smsNecessaires = computed(() => nombreSmsTotal.value * Math.max(1, smsParPersonne.value))
const soldeInsuffisant = computed(() => parSms.value && compteSms.value?.solde != null && compteSms.value.solde < smsNecessaires.value)
const sansNumero = computed(() => !parSms.value || auChoix.value ? 0 : (formulaire.cible === 'doctorants' ? 0 : compte.value?.sans_numero.membres ?? 0) + (formulaire.cible === 'membres' ? 0 : compte.value?.sans_numero.doctorants ?? 0))
const sansAdresse = computed(() => !parEmail.value ? 0 : (formulaire.cible === 'doctorants' ? 0 : compte.value?.sans_adresse.membres ?? 0) + (formulaire.cible === 'membres' ? 0 : compte.value?.sans_adresse.doctorants ?? 0))

/* Pièces jointes : 5 au plus, 10 Mo en tout */
const champFichier = ref<HTMLInputElement | null>(null)
const poidsTotal = computed(() => gardees.value.reduce((t, p) => t + p.taille, 0) + nouvelles.value.reduce((t, f) => t + f.size, 0))
function ajouterFichiers(evenement: Event) {
  const champ = evenement.target as HTMLInputElement
  const fichiers = [...(champ.files ?? [])]
  champ.value = ''
  delete erreurs.value.pieces
  for (const fichier of fichiers) {
    if (gardees.value.length + nouvelles.value.length >= PIECES_MAX) {
      erreurs.value.pieces = `${PIECES_MAX} pièces jointes au plus.`
      break
    }
    if (poidsTotal.value + fichier.size > TAILLE_MAX) {
      erreurs.value.pieces = `« ${fichier.name} » dépasse la limite : 10 Mo au plus en tout.`
      continue
    }
    nouvelles.value.push(fichier)
  }
}

/* Enregistre le brouillon ; renvoie son numéro */
const occupe = ref<'brouillon' | 'essai' | 'envoi' | null>(null)
async function enregistrer(): Promise<number | null> {
  const corps = new FormData()
  corps.append('canal', formulaire.canal)
  corps.append('texte_sms', parSms.value ? formulaire.texte_sms : '')
  corps.append('objet', formulaire.objet)
  corps.append('contenu', formulaire.contenu)
  corps.append('sujet', formulaire.sujet)
  corps.append('cible', formulaire.cible)
  if (formulaire.sujet === 'seance' && formulaire.seance !== 'aucune') corps.append('seance_id', formulaire.seance)
  if (formulaire.equipe !== 'toutes') corps.append('equipe_accueil_id', formulaire.equipe)
  if (!['membres', 'personnes'].includes(formulaire.cible) && formulaire.niveau !== 'tous') corps.append('niveau', formulaire.niveau)
  if (auChoix.value) personnes.value.forEach(p => corps.append('personnes[]', p.cle))
  gardees.value.forEach(p => corps.append('pieces_gardees[]', String(p.id)))
  nouvelles.value.forEach(f => corps.append('pieces[]', f))

  erreurs.value = {}
  try {
    const { data } = await api<Ressource<Diffusion>>(id.value ? `/api/diffusions/${id.value}` : '/api/diffusions', { method: 'POST', body: corps })
    id.value = data.id
    gardees.value = data.pieces ?? []
    nouvelles.value = []
    if (route.query.brouillon !== String(data.id)) router.replace({ query: { brouillon: data.id } })
    return data.id
  }
  catch (e) {
    erreurs.value = erreursDeValidation(e)
    if (erreurs.value['pieces.0'] || Object.keys(erreurs.value).some(c => c.startsWith('pieces.'))) {
      erreurs.value.pieces = Object.entries(erreurs.value).find(([c]) => c.startsWith('pieces'))?.[1] ?? ''
    }
    toast.error(Object.keys(erreurs.value).length ? 'Vérifiez les champs signalés.' : messageErreur(e))
    return null
  }
}

async function sauver() {
  occupe.value = 'brouillon'
  if (await enregistrer()) toast.success('Brouillon enregistré.')
  occupe.value = null
}

async function essai() {
  occupe.value = 'essai'
  try {
    const numero = await enregistrer()
    if (!numero) return
    const { message } = await api<{ message: string }>(`/api/diffusions/${numero}/essai`, { method: 'POST' })
    toast.success(message)
  }
  catch (e) {
    erreurs.value = erreursDeValidation(e)
    toast.error(Object.keys(erreurs.value).length ? Object.values(erreurs.value)[0] ?? '' : messageErreur(e))
  }
  finally {
    occupe.value = null
  }
}

/* Envoi : vérifié côté interface, puis confirmé */
const confirmation = ref(false)
function demanderEnvoi() {
  erreurs.value = {}
  if (parSms.value && !formulaire.texte_sms.trim()) erreurs.value.texte_sms = 'Écrivez le texte du SMS.'
  if (parSms.value && compteSms.value && !compteSms.value.disponible) erreurs.value.canal = 'Les SMS ne sont pas encore configurés.'
  if (soldeInsuffisant.value) erreurs.value.texte_sms = `Solde insuffisant : il faut ${smsNecessaires.value} SMS, il en reste ${compteSms.value?.solde}.`
  if (parEmail.value && !formulaire.objet.trim()) erreurs.value.objet = 'Indiquez l\'objet de l\'e-mail.'
  if (parEmail.value && !formulaire.contenu.replace(/<[^>]+>/g, '').trim()) erreurs.value.contenu = 'Écrivez le message.'
  if (formulaire.sujet === 'seance' && formulaire.seance === 'aucune') erreurs.value.seance_id = 'Choisissez la séance concernée.'
  if (auChoix.value && !personnes.value.length) erreurs.value.personnes = 'Ajoutez au moins une personne.'
  else if (auChoix.value && !total.value) erreurs.value.personnes = parEmail.value ? 'Aucune de ces personnes n\'a d\'adresse e-mail.' : 'Aucune de ces personnes n\'a de numéro de mobile.'
  if (!auChoix.value && compte.value && compte.value.total === 0) erreurs.value.cible = parEmail.value ? 'Personne à prévenir : aucune adresse e-mail pour ce choix.' : 'Personne à prévenir : aucun numéro de mobile pour ce choix.'
  if (Object.keys(erreurs.value).length) {
    toast.error('Vérifiez les champs signalés.')
    return
  }
  confirmation.value = true
}
async function envoyer() {
  occupe.value = 'envoi'
  try {
    const numero = await enregistrer()
    if (!numero) return
    const { message } = await api<{ message: string }>(`/api/diffusions/${numero}/envoyer`, { method: 'POST' })
    toast.success(message)
    confirmation.value = false
    await navigateTo(`/messages/${numero}`)
  }
  catch (e) {
    erreurs.value = erreursDeValidation(e)
    toast.error(Object.values(erreurs.value)[0] ?? messageErreur(e))
    confirmation.value = false
  }
  finally {
    occupe.value = null
  }
}
</script>

<template>
  <div class="@container/page">
    <EnTetePage icone="messages" titre="Écrire un message" description="Par e-mail, SMS ou les deux, aux doctorants, aux membres des équipes d'accueil, ou à des personnes choisies." />

    <div v-if="!pret" class="grid gap-5 @4xl/page:grid-cols-[minmax(0,1fr)_20rem]" aria-busy="true">
      <div class="carte-app grid gap-4 p-5"><Skeleton class="h-10 w-full" /><Skeleton class="h-10 w-full" /><Skeleton class="h-64 w-full" /></div>
      <div class="carte-app grid gap-3 p-5"><Skeleton class="h-10 w-full" /><Skeleton class="h-10 w-full" /><Skeleton class="h-16 w-full" /></div>
    </div>

    <form v-else class="grid items-start gap-5 @4xl/page:grid-cols-[minmax(0,1fr)_20rem]" @submit.prevent="demanderEnvoi">
      <!-- Le message -->
      <section class="carte-app grid gap-5 p-4 sm:p-5" aria-label="Message">
        <div class="grid gap-2">
          <span class="text-sm font-medium">Envoyer par</span>
          <AppSegments v-model="formulaire.canal" :options="CANAUX" libelle="Envoyer par" boutons class="sm:max-w-md" />
          <p v-if="parSms && compteSms && !compteSms.disponible" class="flex items-start gap-1.5 text-sm text-sun-800">
            <TriangleAlert class="mt-0.5 size-4 flex-none" aria-hidden="true" />
            <span>Les SMS ne sont pas encore activés. <NuxtLink to="/parametres?onglet=sms" class="font-medium underline">Voir comment faire</NuxtLink></span>
          </p>
          <p v-if="erreurs.canal" class="text-sm text-destructive">{{ erreurs.canal }}</p>
        </div>

        <ChampFormulaire libelle="En lien avec" pour="sujet" :erreur="erreurs.sujet" requis>
          <Select v-model="formulaire.sujet">
            <SelectTrigger id="sujet" class="w-full"><SelectValue /></SelectTrigger>
            <SelectContent>
              <SelectItem v-for="s in SUJETS" :key="s.valeur" :value="s.valeur">{{ s.libelle }}</SelectItem>
            </SelectContent>
          </Select>
        </ChampFormulaire>

        <ChampFormulaire v-if="formulaire.sujet === 'seance'" libelle="Séance concernée" pour="seance" :erreur="erreurs.seance_id" :aide="parEmail ? 'Sa date, son heure et son lieu sont ajoutés à l\'e-mail.' : 'Écrivez sa date et son heure dans le SMS.'" requis>
          <Select v-model="formulaire.seance">
            <SelectTrigger id="seance" class="w-full"><SelectValue placeholder="Choisir une séance" /></SelectTrigger>
            <SelectContent>
              <SelectItem value="aucune" disabled>Choisir une séance</SelectItem>
              <SelectItem v-for="s in seances" :key="s.id" :value="String(s.id)">{{ s.titre }}, {{ formaterDate(s.date) }}</SelectItem>
            </SelectContent>
          </Select>
          <p v-if="!seances.length" class="text-sm text-slate-500">Aucune séance à venir.</p>
        </ChampFormulaire>

        <div v-if="parSms" class="grid gap-2">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <label for="texte-sms" class="text-sm font-medium">Texte du SMS<span class="ms-2 text-destructive" aria-hidden="true">*</span></label>
            <span class="text-[0.8rem] tabular-nums" :class="smsParPersonne > 1 ? 'text-sun-800' : 'text-slate-500'">{{ longueurSms(smsPrepare) }} caractères, {{ smsParPersonne || 1 }} SMS par personne</span>
          </div>
          <Textarea id="texte-sms" v-model="formulaire.texte_sms" rows="3" maxlength="440" class="resize-y" placeholder="Ex. : Réunion de rentrée lundi 14 décembre à 8h, salle Kakal. Présence obligatoire." />
          <p v-if="smsPrepare" class="rounded-md bg-gray-50 px-3 py-2 text-sm text-slate-700"><span class="block text-xs text-slate-500">Tel qu'il arrivera</span>{{ smsPrepare }}</p>
          <p class="text-[0.8rem] text-slate-500">160 caractères pour un SMS. Au-delà, chaque personne coûte deux SMS ou plus.</p>
          <p v-if="erreurs.texte_sms" class="text-sm text-destructive">{{ erreurs.texte_sms }}</p>
        </div>

        <template v-if="parEmail">
        <ChampFormulaire libelle="Objet" pour="objet" :erreur="erreurs.objet" requis>
          <Input id="objet" v-model="formulaire.objet" maxlength="150" placeholder="Ex. : Calendrier des séminaires du premier semestre" />
        </ChampFormulaire>

        <div class="grid gap-2">
          <span class="text-sm font-medium">Message<span class="ms-2 text-destructive" aria-hidden="true">*</span></span>
          <EditeurTexte v-model="formulaire.contenu" courriel libelle="Message" />
          <p class="text-[0.8rem] text-slate-500">« Bonjour » suivi du nom est ajouté au début, les coordonnées de l'École à la fin.</p>
          <p v-if="erreurs.contenu" class="text-sm text-destructive">{{ erreurs.contenu }}</p>
        </div>

        <div class="grid gap-2">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <span class="text-sm font-medium">Pièces jointes</span>
            <span class="text-[0.8rem] text-slate-500">{{ gardees.length + nouvelles.length }} / {{ PIECES_MAX }}, {{ poidsTotal ? `${formaterTaille(poidsTotal)} sur 10 Mo` : '10 Mo au plus' }}</span>
          </div>
          <ul v-if="gardees.length || nouvelles.length" class="grid gap-2 @2xl/page:grid-cols-2">
            <li v-for="(p, i) in gardees" :key="`g${p.id}`" class="flex items-center gap-3 rounded-md border border-gray-200 px-3 py-2">
              <AppFichier :nom="p.nom" class="h-9 w-7" />
              <span class="min-w-0 flex-1"><span class="block truncate text-sm font-medium text-slate-800">{{ p.nom }}</span><span class="text-xs text-slate-500">{{ formaterTaille(p.taille) }}</span></span>
              <button type="button" class="rounded p-1 text-slate-400 hover:bg-gray-100 hover:text-destructive" :aria-label="`Retirer ${p.nom}`" @click="gardees.splice(i, 1)"><X class="size-4" /></button>
            </li>
            <li v-for="(f, i) in nouvelles" :key="`n${i}${f.name}`" class="flex items-center gap-3 rounded-md border border-gray-200 px-3 py-2">
              <AppFichier :nom="f.name" class="h-9 w-7" />
              <span class="min-w-0 flex-1"><span class="block truncate text-sm font-medium text-slate-800">{{ f.name }}</span><span class="text-xs text-slate-500">{{ formaterTaille(f.size) }}</span></span>
              <button type="button" class="rounded p-1 text-slate-400 hover:bg-gray-100 hover:text-destructive" :aria-label="`Retirer ${f.name}`" @click="nouvelles.splice(i, 1)"><X class="size-4" /></button>
            </li>
          </ul>
          <input ref="champFichier" type="file" multiple accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.jpg,.jpeg,.png" class="sr-only" @change="ajouterFichiers">
          <div>
            <Button type="button" variant="outline" size="sm" :disabled="gardees.length + nouvelles.length >= PIECES_MAX" @click="champFichier?.click()"><Paperclip /> Joindre un fichier</Button>
          </div>
          <p class="text-[0.8rem] text-slate-500">PDF, Word, Excel, PowerPoint, JPG ou PNG.</p>
          <p v-if="erreurs.pieces" class="text-sm text-destructive">{{ erreurs.pieces }}</p>
        </div>
        </template>
      </section>

      <!-- Destinataires et envoi -->
      <aside class="grid gap-5 @4xl/page:sticky @4xl/page:top-20">
        <section class="carte-app grid gap-4 p-4 sm:p-5" aria-label="Destinataires">
          <div class="grid gap-2">
            <span class="text-sm font-medium">Destinataires</span>
            <div role="radiogroup" aria-label="Destinataires" class="grid gap-1.5">
              <button
                v-for="c in CIBLES"
                :key="c.valeur"
                type="button"
                role="radio"
                :aria-checked="formulaire.cible === c.valeur"
                class="flex min-h-10 items-center gap-3 rounded-md border px-3 text-start text-sm font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
                :class="formulaire.cible === c.valeur ? 'border-brand-600 bg-brand-50 text-brand-900' : 'border-gray-200 bg-white text-slate-600 hover:bg-gray-50'"
                @click="formulaire.cible = c.valeur"
              >
                <component :is="c.icone" class="size-4 flex-none" :class="formulaire.cible === c.valeur ? 'text-brand-700' : 'text-slate-400'" aria-hidden="true" />
                <span class="min-w-0 flex-1 truncate">{{ c.libelle }}</span>
                <span class="flex size-4 flex-none items-center justify-center rounded-full border" :class="formulaire.cible === c.valeur ? 'border-brand-700' : 'border-gray-300'" aria-hidden="true">
                  <span v-if="formulaire.cible === c.valeur" class="size-2 rounded-full bg-brand-700" />
                </span>
              </button>
            </div>
          </div>

          <ChoixPersonnes v-if="auChoix" v-model="personnes" :canal="formulaire.canal" :erreur="erreurs.personnes || Object.entries(erreurs).find(([c]) => c.startsWith('personnes.'))?.[1]" />

          <ChampFormulaire v-if="!auChoix" libelle="Équipe d'accueil" pour="equipe">
            <Select v-model="formulaire.equipe">
              <SelectTrigger id="equipe" class="w-full"><SelectValue /></SelectTrigger>
              <SelectContent>
                <SelectItem value="toutes">Toutes les équipes</SelectItem>
                <SelectItem v-for="e in equipes" :key="e.id" :value="String(e.id)">{{ e.sigle }}</SelectItem>
              </SelectContent>
            </Select>
          </ChampFormulaire>

          <ChampFormulaire v-if="!['membres', 'personnes'].includes(formulaire.cible)" libelle="Niveau des doctorants" pour="niveau">
            <Select v-model="formulaire.niveau">
              <SelectTrigger id="niveau" class="w-full"><SelectValue /></SelectTrigger>
              <SelectContent>
                <SelectItem v-for="n in NIVEAUX" :key="n.valeur" :value="n.valeur">{{ n.libelle }}</SelectItem>
              </SelectContent>
            </Select>
          </ChampFormulaire>

          <p v-if="auChoix && personnes.length" class="flex items-start gap-2 rounded-md bg-gray-50 px-3 py-3 text-sm text-slate-700" aria-live="polite">
            <Users class="mt-0.5 size-4 flex-none text-slate-400" aria-hidden="true" />
            <span><strong class="tabular-nums">{{ total }}</strong> personne{{ total > 1 ? 's' : '' }} recevr{{ total > 1 ? 'ont' : 'a' }} {{ nomMessage }}.</span>
          </p>
          <div v-if="!auChoix" class="rounded-md bg-gray-50 px-3 py-3 text-sm" aria-live="polite">
            <p class="flex items-start gap-2 text-slate-700">
              <Users class="mt-0.5 size-4 flex-none text-slate-400" aria-hidden="true" />
              <span v-if="compte" :class="compteEnCours ? 'opacity-60' : ''">
                <strong class="tabular-nums">{{ compte.total }}</strong> personne{{ compte.total > 1 ? 's' : '' }} recevr{{ compte.total > 1 ? 'ont' : 'a' }} {{ nomMessage }}<template v-if="compte.total && formulaire.cible === 'tous'">, {{ resumeCompte }}</template>.
              </span>
              <span v-else class="text-slate-500">Calcul des destinataires...</span>
            </p>
            <p v-if="sansAdresse" class="mt-2 flex items-start gap-2 text-sun-800">
              <TriangleAlert class="mt-0.5 size-4 flex-none" aria-hidden="true" />
              <span>
                {{ sansAdresse }} personne{{ sansAdresse > 1 ? 's' : '' }} sans adresse e-mail{{ parSms ? '' : ` ne le recevr${sansAdresse > 1 ? 'ont' : 'a'} pas` }}.
                <NuxtLink v-if="compte?.sans_adresse.membres && formulaire.cible !== 'doctorants'" to="/membres-equipe" class="font-medium underline">Compléter les adresses</NuxtLink>
              </span>
            </p>
            <p v-if="sansNumero" class="mt-2 flex items-start gap-2 text-sun-800">
              <TriangleAlert class="mt-0.5 size-4 flex-none" aria-hidden="true" />
              <span>{{ sansNumero }} personne{{ sansNumero > 1 ? 's' : '' }} sans mobile malgache : pas de SMS.</span>
            </p>
            <p v-if="erreurs.cible" class="mt-2 text-destructive">{{ erreurs.cible }}</p>
          </div>
          <div v-if="parSms && nombreSmsTotal" class="rounded-md px-3 py-3 text-sm" :class="soldeInsuffisant ? 'bg-red-50 text-destructive' : 'bg-gray-50 text-slate-700'">
            <p class="flex items-start gap-2">
              <MessageSquareText class="mt-0.5 size-4 flex-none" :class="soldeInsuffisant ? '' : 'text-slate-400'" aria-hidden="true" />
              <span><strong class="tabular-nums">{{ smsNecessaires }}</strong> SMS {{ smsNecessaires > 1 ? 'seront décomptés' : 'sera décompté' }}<template v-if="compteSms?.solde != null">, il en reste {{ compteSms.solde }}</template><template v-else-if="compteSms?.simulation"> (simulation, rien n'est payé)</template>.</span>
            </p>
          </div>
        </section>

        <div class="grid gap-2">
          <Button type="submit" :disabled="occupe !== null"><Send /> Envoyer</Button>
          <div class="grid grid-cols-2 gap-2">
            <Button type="button" variant="outline" class="bg-white" :disabled="occupe !== null" @click="essai"><Loader2 v-if="occupe === 'essai'" class="animate-spin" /><FlaskConical v-else /> Essai</Button>
            <Button type="button" variant="outline" class="bg-white" :disabled="occupe !== null" @click="sauver"><Loader2 v-if="occupe === 'brouillon'" class="animate-spin" /><Save v-else /> Brouillon</Button>
          </div>
          <p class="text-[0.8rem] text-slate-500">{{ formulaire.canal === 'email' ? 'L\'essai part à votre seule adresse' : formulaire.canal === 'sms' ? 'L\'essai part sur votre mobile (un SMS décompté)' : 'L\'essai part à votre adresse et sur votre mobile' }}, tel que les destinataires le recevront.</p>
        </div>
      </aside>
    </form>

    <AlertDialog :open="confirmation" @update:open="o => { if (!o && occupe === null) confirmation = false }">
      <AlertDialogContent>
        <AlertDialogHeader>
          <AlertDialogTitle>Envoyer {{ { email: 'cet e-mail', sms: 'ce SMS', les_deux: 'ce message' }[formulaire.canal] }} ?</AlertDialogTitle>
          <AlertDialogDescription>
            {{ parEmail ? `« ${formulaire.objet} » ` : '' }}à {{ total }} personne{{ total > 1 ? 's' : '' }}<template v-if="!auChoix && resumeCompte"> ({{ resumeCompte }})</template>.
            <template v-if="parSms">{{ smsNecessaires }} SMS {{ smsNecessaires > 1 ? 'seront décomptés' : 'sera décompté' }} de votre solde. </template>
            <template v-if="parEmail">Les e-mails partent l'un après l'autre<template v-if="nombreEmails > 20">, en {{ Math.ceil(nombreEmails * 3 / 60) }} minutes environ</template>. </template>
            Un message envoyé ne se modifie plus.
          </AlertDialogDescription>
        </AlertDialogHeader>
        <AlertDialogFooter>
          <AlertDialogCancel :disabled="occupe !== null">Annuler</AlertDialogCancel>
          <Button :disabled="occupe !== null" @click="envoyer"><Loader2 v-if="occupe === 'envoi'" class="animate-spin" /><Send v-else /> Envoyer</Button>
        </AlertDialogFooter>
      </AlertDialogContent>
    </AlertDialog>
  </div>
</template>
