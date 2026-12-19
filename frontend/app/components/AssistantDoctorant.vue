<script setup lang="ts">
import { ArrowLeft, ArrowRight, Check, CloudCheck, Loader2, Pencil, TriangleAlert, Undo2 } from '@lucide/vue'
import { useSessionStorage } from '@vueuse/core'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Switch } from '@/components/ui/switch'
import { Textarea } from '@/components/ui/textarea'
import type { Doctorant, Ressource } from '~/types'

/**
 * Dossier doctorant en cinq étapes, à la création comme à la modification. Chaque étape est vérifiée par l'API
 * (mêmes règles que l'enregistrement) avant de passer à la suivante. À la création, le brouillon est gardé
 * pendant la session du navigateur ; à la modification, toutes les étapes sont accessibles d'emblée et chaque champ
 * changé s'enregistre tout seul (useEnregistrementAuto).
 */
const props = defineProps<{ doctorant?: Doctorant, candidat?: boolean }>()
const modification = computed(() => !!props.doctorant)
/* Candidat : pas d'inscription ni d'accès à la plateforme avant l'admission, numéro provisoire automatique */
const candidat = computed(() => props.candidat || !!props.doctorant?.est_candidat)

const ETAPES = computed(() => [
  { cle: 'identite', titre: 'Identité', aide: 'Nom, naissance, photo' },
  { cle: 'contact', titre: 'Contact et accès', aide: 'E-mail et téléphone' },
  candidat.value ? { cle: 'these', titre: 'Projet de thèse', aide: 'EAD visée, sujet, encadrement' } : { cle: 'these', titre: 'Thèse', aide: "Équipe d'accueil, sujet" },
  candidat.value
    ? { cle: 'inscription', titre: 'Candidature', aide: 'Bourse, observation' }
    : modification.value
      ? { cle: 'inscription', titre: 'Suivi', aide: 'Statut, bourse, annuaire' }
      : { cle: 'inscription', titre: 'Inscription', aide: 'Année, niveau, droits' },
  { cle: 'recapitulatif', titre: 'Récapitulatif', aide: modification.value ? 'Vue d\'ensemble' : 'Vérifier et créer' },
] as const)

const api = useApi()
const { equipes, annees, anneeCourante } = useReferentiels()

const vide = () => ({
  nom: '', prenoms: '', genre: null as string | null, date_naissance: '', lieu_naissance: '', pays: 'Madagascar' as string | null, nationalite: 'Malagasy',
  numero_piece: '', adresse: '', email: '', telephone: '', envoyer_invitation: true,
  nom_mere: '', piece_delivree_le: '', piece_delivree_a: '', bac_annee: '' as string | number, bac_serie: '', diplome: '', universite_diplome: '',
  taux_bourse: '' as string | number, bourse_demandee_le: '', bourse_reference: '',
  equipe_accueil_id: null as number | null, sujet_these: '', directeur_these: '', co_directeur: '', co_encadrant: '',
  inscrire: true, inscription: { annee_universitaire_id: null as number | null, niveau: 'D1' },
  matricule: '', reference_dossier: '', statut: 'actif' as Doctorant['statut'], est_boursier: false, est_retardataire: false, visible_annuaire: true, observation: '',
})
const depuisDossier = (d: Doctorant) => ({
  ...vide(),
  nom: d.nom, prenoms: d.prenoms ?? '', genre: d.genre ?? null, date_naissance: d.date_naissance ?? '', lieu_naissance: d.lieu_naissance ?? '',
  pays: d.pays ?? null, nationalite: d.nationalite ?? '', numero_piece: d.numero_piece ?? '', adresse: d.adresse ?? '', email: d.email ?? '', telephone: d.telephone ?? '',
  nom_mere: d.nom_mere ?? '', piece_delivree_le: d.piece_delivree_le ?? '', piece_delivree_a: d.piece_delivree_a ?? '',
  bac_annee: d.bac_annee ?? '', bac_serie: d.bac_serie ?? '', diplome: d.diplome ?? '', universite_diplome: d.universite_diplome ?? '',
  taux_bourse: d.taux_bourse ?? '', bourse_demandee_le: d.bourse_demandee_le ?? '', bourse_reference: d.bourse_reference ?? '',
  equipe_accueil_id: d.equipe?.id ?? null, sujet_these: d.sujet_these ?? '', directeur_these: d.directeur_these ?? '', co_directeur: d.co_directeur ?? '', co_encadrant: d.co_encadrant ?? '',
  inscrire: false, matricule: d.matricule, reference_dossier: d.reference_dossier ?? '', statut: d.statut, est_boursier: d.est_boursier, est_retardataire: d.est_retardataire ?? false, visible_annuaire: d.visible_annuaire, observation: d.observation ?? '',
})
/* Brouillon de session seulement à la création */
const brouillon = useSessionStorage(props.candidat ? 'edgvm-nouveau-candidat' : 'edgvm-nouveau-doctorant', vide(), { mergeDefaults: true })
const formulaire = reactive(props.doctorant ? depuisDossier(props.doctorant) : brouillon.value)
if (!props.doctorant) watch(formulaire, valeur => { brouillon.value = valeur }, { deep: true })
const photo = ref<File | null>(null)

/* Prochain matricule automatique (Paramètres > Matricule), montré à la création */
const prochainMatricule = ref('')
onMounted(async () => {
  if (props.doctorant) return
  try {
    prochainMatricule.value = (await api<{ data: { apercu: string } }>('/api/reglages-matricule')).data.apercu
  }
  catch {
    /* Simple indication : rien à signaler si elle manque. */
  }
})

/* Diplômes et universités déjà saisis dans un dossier : proposés pendant la saisie, une valeur nouvelle l'est dès l'enregistrement */
const suggestions = ref<{ diplome: string[], universite_diplome: string[] }>({ diplome: [], universite_diplome: [] })
/* Le pays donne la nationalité et les droits d'inscription */
const listePays = ref<{ nom: string, nationalite: string }[]>([])
const droits = ref<{ nationaux: number | null, etrangers: number | null } | null>(null)
onMounted(async () => {
  try {
    const reponse = await api<{ data: typeof suggestions.value, pays: typeof listePays.value, droits: typeof droits.value }>('/api/doctorants/suggestions-diplome')
    suggestions.value = reponse.data
    listePays.value = reponse.pays
    droits.value = reponse.droits
  }
  catch {
    /* Simple aide à la saisie : les champs restent libres. */
  }
})
const paysProposes = computed(() => listePays.value.length ? listePays.value.map(p => p.nom) : [formulaire.pays ?? 'Madagascar'])
function choisirPays(nom: string) {
  formulaire.pays = nom
  formulaire.nationalite = listePays.value.find(p => p.nom === nom)?.nationalite ?? ''
}
const droitsDuPays = computed(() => {
  if (!formulaire.pays || !droits.value) return undefined
  const montant = formulaire.pays === 'Madagascar' ? droits.value.nationaux : droits.value.etrangers ?? droits.value.nationaux
  return montant ? `Droits d'inscription : ${formaterMontant(montant)}.` : undefined
})
watch(anneeCourante, (annee) => {
  if (annee && !formulaire.inscription.annee_universitaire_id) formulaire.inscription.annee_universitaire_id = annee.id
}, { immediate: true })

const courante = ref(0)
const atteinte = ref(props.doctorant ? 4 : 0)
const erreursCreation = ref<Record<string, string>>({})
const envoi = ref(false)

const sansVide = (valeurs: Record<string, unknown>) => Object.fromEntries(Object.entries(valeurs).map(([cle, valeur]) => [cle, valeur === '' ? null : valeur]))
const corps = () => {
  const { inscrire, inscription, statut, envoyer_invitation, ...reste } = formulaire
  if (props.doctorant) return { ...sansVide(reste), statut }
  return candidat.value
    ? { ...sansVide(reste), matricule: null, statut: 'candidat', envoyer_invitation: false, inscription: null }
    : { ...sansVide(reste), envoyer_invitation, inscription: inscrire ? inscription : null }
}

/* Modification : dossier tel qu'à l'ouverture, pour pouvoir y revenir */
const dossierOuvert = props.doctorant ? depuisDossier(props.doctorant) : null
const auto = useEnregistrementAuto({
  actif: () => modification.value,
  valeurs: corps,
  envoyer: champs => api(`/api/doctorants/${props.doctorant!.id}`, { method: 'PATCH', body: champs, keepalive: true }),
  delicats: ['email', 'telephone', 'matricule', 'reference_dossier'],
})
const erreurs = computed(() => modification.value ? auto.erreurs.value : erreursCreation.value)
const aCorriger = computed(() => Object.keys(auto.erreurs.value))
/* Une liste ou un interrupteur s'enregistre au clic ; un texte, quand on quitte le champ */
watch(() => [formulaire.genre, formulaire.pays, formulaire.equipe_accueil_id, formulaire.statut, formulaire.est_boursier, formulaire.est_retardataire, formulaire.visible_annuaire], () => { auto.enregistrer() })
/* Les autres écrans relisent le dossier ; le formulaire garde le sien jusqu'à sa fermeture */
onBeforeRouteLeave(() => { if (auto.dejaEnregistre.value) clearNuxtData(cle => (cle.startsWith('doctorant') && !cle.startsWith('doctorant-modifier-')) || cle === 'tableau-de-bord') })
onUnmounted(() => { if (props.doctorant) clearNuxtData(`doctorant-modifier-${props.doctorant.id}`) })

function corriger() {
  if (aCorriger.value.length) courante.value = Math.min(...aCorriger.value.map(etapeDuChamp))
}
async function terminer() {
  envoi.value = true
  await auto.enregistrer()
  envoi.value = false
  if (aCorriger.value.length) {
    corriger()
    toast.error('Une information est à corriger.')
    return
  }
  if (auto.echec.value) {
    toast.error(auto.echec.value)
    return
  }
  await navigateTo(cheminDossier(props.doctorant!))
}
function retablir() {
  if (!dossierOuvert || !window.confirm("Remettre le dossier comme il était à l'ouverture de cette page ?")) return
  Object.assign(formulaire, dossierOuvert)
  auto.enregistrer()
}

/** Étape de chaque champ, pour revenir à la bonne étape si l'enregistrement final signale une erreur. */
const etapeDuChamp = (champ: string) => {
  const racine = champ.split('.')[0]!
  if (['email', 'telephone', 'envoyer_invitation'].includes(racine)) return 1
  if (['equipe_accueil_id', 'sujet_these', 'directeur_these', 'co_directeur', 'co_encadrant'].includes(racine)) return 2
  if (['inscription', 'matricule', 'reference_dossier', 'statut', 'est_boursier', 'taux_bourse', 'bourse_demandee_le', 'bourse_reference', 'visible_annuaire', 'observation'].includes(racine)) return 3
  return 0
}

async function suivant() {
  envoi.value = true
  if (modification.value) {
    await auto.enregistrer()
    envoi.value = false
    if (aCorriger.value.some(champ => etapeDuChamp(champ) === courante.value)) return
    courante.value++
    window.scrollTo({ top: 0, behavior: 'smooth' })
    return
  }
  erreursCreation.value = {}
  try {
    await api('/api/doctorants', { method: 'POST', body: { ...corps(), etape: ETAPES.value[courante.value]!.cle } })
    courante.value++
    atteinte.value = Math.max(atteinte.value, courante.value)
    window.scrollTo({ top: 0, behavior: 'smooth' })
  }
  catch (e) {
    erreursCreation.value = erreursDeValidation(e)
    if (!Object.keys(erreursCreation.value).length) toast.error(messageErreur(e))
  }
  finally {
    envoi.value = false
  }
}

function allerA(index: number) {
  if (index <= atteinte.value) {
    erreursCreation.value = {}
    courante.value = index
  }
}

async function creer() {
  envoi.value = true
  erreursCreation.value = {}
  try {
    const reponse = await api<Ressource<Doctorant>>('/api/doctorants', { method: 'POST', body: corps() })
    if (photo.value) {
      const donnees = new FormData()
      donnees.append('photo', photo.value)
      await api(`/api/doctorants/${reponse.data.id}/photo`, { method: 'POST', body: donnees })
        .catch(() => toast.warning("Dossier créé, mais la photo n'a pas pu être enregistrée. Ajoutez-la depuis « Modifier »."))
    }
    toast.success(candidat.value
      ? `Candidature de ${reponse.data.nom_complet} enregistrée. Ajoutez ses pièces jointes, puis programmez-le dans une présentation de projet.`
      : `Dossier créé${formulaire.envoyer_invitation ? ", lien d'accès envoyé" : ''}. Vous pouvez ajouter ses pièces jointes.`)
    brouillon.value = vide()
    photo.value = null
    clearNuxtData(cle => cle.startsWith('doctorant') || cle === 'tableau-de-bord')
    await navigateTo(cheminDossier(reponse.data, '?pieces=1'))
  }
  catch (e) {
    erreursCreation.value = erreursDeValidation(e)
    const champs = Object.keys(erreursCreation.value)
    if (champs.length) {
      courante.value = Math.min(...champs.map(etapeDuChamp))
      toast.error('Une information est à corriger.')
    }
    else {
      toast.error(messageErreur(e))
    }
  }
  finally {
    envoi.value = false
  }
}

function recommencer() {
  photo.value = null
  Object.assign(formulaire, vide())
  formulaire.inscription.annee_universitaire_id = anneeCourante.value?.id ?? null
  courante.value = 0
  atteinte.value = 0
  erreursCreation.value = {}
}

const STATUTS = [['actif', 'Actif'], ['suspendu', 'Suspendu'], ['abandon', 'Abandon'], ['diplome', 'Diplômé']] as const
const equipeChoisie = computed(() => equipes.value.find(e => e.id === formulaire.equipe_accueil_id))
const anneeChoisie = computed(() => annees.value.find(a => a.id === formulaire.inscription.annee_universitaire_id))
const recapitulatif = computed(() => [
  { etape: 0, titre: 'Identité', lignes: [
    ['Nom', [formulaire.nom.toUpperCase(), formulaire.prenoms].filter(Boolean).join(' ')],
    ['Genre', formulaire.genre === 'F' ? 'Féminin' : formulaire.genre === 'M' ? 'Masculin' : ''],
    ['Naissance', [formaterDate(formulaire.date_naissance), formulaire.lieu_naissance].filter(Boolean).join(' à ')],
    ['Pays', formulaire.pays],
    ['Nationalité', formulaire.nationalite],
    ['Mère', formulaire.nom_mere],
    ['CIN ou passeport', formulaire.numero_piece],
    ['Délivrance', [formaterDate(formulaire.piece_delivree_le), formulaire.piece_delivree_a].filter(Boolean).join(' à ')],
    ['Baccalauréat', [formulaire.bac_serie && `Série ${formulaire.bac_serie}`, formulaire.bac_annee && String(formulaire.bac_annee)].filter(Boolean).join(', ')],
    ['Diplôme', formulaire.diplome],
    ['Université de délivrance', formulaire.universite_diplome],
    ['Adresse', formulaire.adresse],
  ] },
  { etape: 1, titre: 'Contact et accès', lignes: [
    ['E-mail', formulaire.email],
    ['Téléphone', formulaire.telephone],
    ["Lien d'accès", modification.value ? '' : candidat.value ? 'À l\'admission' : formulaire.envoyer_invitation ? 'Envoyé à la création' : 'Pas envoyé pour le moment'],
  ] },
  { etape: 2, titre: 'Thèse', lignes: [
    ["Équipe d'accueil", equipeChoisie.value ? `${equipeChoisie.value.sigle}, ${equipeChoisie.value.nom}` : ''],
    ['Sujet', formulaire.sujet_these],
    ['Directeur de thèse', formulaire.directeur_these],
    ['Co-directeur', formulaire.co_directeur],
    ['Co-encadrant', formulaire.co_encadrant],
  ] },
  { etape: 3, titre: modification.value ? 'Suivi' : 'Inscription et suivi', lignes: [
    ['Inscription', modification.value || candidat.value ? '' : formulaire.inscrire ? `${anneeChoisie.value?.libelle ?? ''}, ${formulaire.inscription.niveau} (droits selon les tarifs)` : 'Pas pour le moment'],
    ['Statut', modification.value && !candidat.value ? STATUTS.find(([v]) => v === formulaire.statut)?.[1] ?? '' : ''],
    ['Matricule', candidat.value ? (formulaire.matricule || 'Numéro provisoire, matricule à l\'admission') : (formulaire.matricule || 'Attribué automatiquement')],
    ['Référence du dossier', formulaire.reference_dossier],
    ['Bourse', formulaire.est_boursier
      ? ['Boursier', formulaire.taux_bourse !== '' && `${formulaire.taux_bourse} %`, formulaire.bourse_reference && `réf. ${formulaire.bourse_reference}`].filter(Boolean).join(', ')
      : 'Non boursier'],
    ['Retardataire', formulaire.est_retardataire ? 'Oui' : ''],
    ['Annuaire du site', candidat.value ? '' : formulaire.visible_annuaire ? 'Visible' : 'Non visible'],
    ['Observation', formulaire.observation],
  ] },
].map(bloc => ({ ...bloc, lignes: bloc.lignes.filter(([, valeur]) => valeur) as [string, string][] })))
</script>

<template>
  <div class="grid gap-6 lg:grid-cols-[17rem_1fr]">
    <!-- Étapes : liste verticale sur grand écran, barre de progression sur mobile -->
    <ol class="hidden h-fit rounded-md border border-gray-300 bg-white p-2 lg:block">
      <li v-for="(etape, index) in ETAPES" :key="etape.cle">
        <button
          type="button"
          class="flex w-full items-center gap-3 rounded-md px-3 py-3 text-left transition-colors"
          :class="[index === courante ? 'bg-brand-50' : '', index <= atteinte ? 'hover:bg-gray-50' : 'cursor-default']"
          :disabled="index > atteinte"
          @click="allerA(index)"
        >
          <span
            class="flex size-8 flex-none items-center justify-center rounded-full border-2 text-sm font-bold"
            :class="index === courante ? 'border-brand-600 text-brand-700' : index < atteinte ? 'border-brand-600 bg-brand-600 text-white' : index === atteinte ? 'border-brand-300 text-brand-600' : 'border-gray-300 text-slate-400'"
          >
            <Check v-if="index < atteinte && index !== courante" class="size-4" />
            <template v-else>{{ index + 1 }}</template>
          </span>
          <span class="min-w-0">
            <span class="block text-sm font-bold" :class="index === courante ? 'text-brand-800' : index <= atteinte ? 'text-slate-700' : 'text-slate-400'">{{ etape.titre }}</span>
            <span class="block truncate text-xs text-slate-400">{{ etape.aide }}</span>
          </span>
        </button>
      </li>
    </ol>

    <div class="min-w-0">
      <div class="mb-4 lg:hidden">
        <div class="flex items-center justify-between text-sm">
          <span class="font-bold text-slate-700">{{ ETAPES[courante]!.titre }}</span>
          <span class="text-slate-400">Étape {{ courante + 1 }} sur {{ ETAPES.length }}</span>
        </div>
        <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-gray-200">
          <div class="h-full rounded-full bg-brand-600 transition-all" :style="{ width: `${((courante + 1) / ETAPES.length) * 100}%` }" />
        </div>
      </div>

      <form class="rounded-md border border-gray-300 bg-white" novalidate @submit.prevent="courante < ETAPES.length - 1 ? suivant() : modification ? terminer() : creer()" @focusout="auto.enregistrer()">
        <!-- À la modification, le titre et l'état de l'enregistrement restent visibles pendant le défilement -->
        <div class="rounded-t-md bg-white px-5 pt-4 sm:px-7" :class="modification ? 'sticky top-16 z-10 border-b border-gray-200 pb-3' : ''">
          <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1">
            <h2 class="text-lg font-bold text-slate-700">{{ ETAPES[courante]!.titre }}</h2>
            <div v-if="modification" class="flex items-center gap-1.5 text-sm" role="status">
              <template v-if="auto.enCours.value"><Loader2 class="size-4 animate-spin text-slate-400" /><span class="text-slate-500">Enregistrement...</span></template>
              <button v-else-if="aCorriger.length" type="button" class="flex items-center gap-1.5 font-semibold text-destructive" @click="corriger">
                <TriangleAlert class="size-4" />{{ aCorriger.length > 1 ? `${aCorriger.length} informations à corriger` : 'Une information à corriger' }}
              </button>
              <button v-else-if="auto.echec.value && auto.nonEnregistre.value" type="button" class="flex items-center gap-1.5 font-semibold text-destructive" :title="auto.echec.value" @click="auto.enregistrer()">
                <TriangleAlert class="size-4" />Pas enregistré, réessayer
              </button>
              <span v-else-if="auto.nonEnregistre.value" class="text-slate-500">Saisie en cours</span>
              <template v-else><CloudCheck class="size-4 text-brand-600" /><span class="text-slate-500">{{ auto.dejaEnregistre.value ? 'Modifications enregistrées' : 'Enregistrement automatique' }}</span></template>
            </div>
          </div>
        </div>
        <div class="px-5 sm:px-7" :class="modification ? 'pt-4' : 'border-b border-gray-200 pb-4'">
          <p class="text-sm text-slate-400">
            <template v-if="courante === 0">Comme sur la pièce d'identité. Seul le nom est obligatoire.</template>
            <template v-else-if="courante === 1">L'adresse e-mail sert d'identifiant pour se connecter à la plateforme.</template>
            <template v-else-if="courante === 2">L'équipe d'accueil détermine qui peut suivre ce doctorant.</template>
            <template v-else-if="courante === 3 && candidat">Situation de la candidature. L'inscription viendra à l'admission.</template>
            <template v-else-if="courante === 3">{{ modification ? 'Statut du dossier, bourse et informations de suivi. Les inscriptions se gèrent depuis la fiche.' : 'Inscription pour une année universitaire et informations de suivi.' }}</template>
            <template v-else>{{ modification ? 'Le dossier tel qu\'il est enregistré.' : 'Vérifiez les informations avant de créer le dossier.' }}</template>
          </p>
        </div>

        <div class="px-5 pb-6 sm:px-7" :class="modification ? 'pt-4' : 'pt-6'">
          <!-- 1. Identité -->
          <div v-if="courante === 0" class="grid gap-4 sm:grid-cols-2">
            <ChampPhoto v-model:fichier="photo" :doctorant-id="doctorant?.id" :photo-url="doctorant?.photo_url" class="sm:col-span-2" />
            <ChampFormulaire libelle="Nom" pour="nom" :erreur="erreurs.nom" requis>
              <Input id="nom" v-model="formulaire.nom" autocomplete="family-name" autofocus :aria-invalid="!!erreurs.nom" />
            </ChampFormulaire>
            <ChampFormulaire libelle="Prénoms" pour="prenoms" :erreur="erreurs.prenoms">
              <Input id="prenoms" v-model="formulaire.prenoms" autocomplete="given-name" />
            </ChampFormulaire>
            <ChampFormulaire libelle="Genre" pour="genre" :erreur="erreurs.genre">
              <Select v-model="formulaire.genre">
                <SelectTrigger id="genre" class="w-full"><SelectValue placeholder="Non précisé" /></SelectTrigger>
                <SelectContent>
                  <SelectItem value="F">Féminin</SelectItem>
                  <SelectItem value="M">Masculin</SelectItem>
                </SelectContent>
              </Select>
            </ChampFormulaire>
            <ChampFormulaire libelle="Date de naissance" pour="naissance" :erreur="erreurs.date_naissance">
              <Input id="naissance" v-model="formulaire.date_naissance" type="date" :aria-invalid="!!erreurs.date_naissance" />
            </ChampFormulaire>
            <ChampFormulaire libelle="Lieu de naissance" pour="lieu" :erreur="erreurs.lieu_naissance">
              <Input id="lieu" v-model="formulaire.lieu_naissance" />
            </ChampFormulaire>
            <ChampFormulaire libelle="Pays" pour="pays" :erreur="erreurs.pays" :aide="droitsDuPays">
              <Select :model-value="formulaire.pays ?? undefined" @update:model-value="v => choisirPays(String(v))">
                <SelectTrigger id="pays" class="w-full"><SelectValue placeholder="À préciser" /></SelectTrigger>
                <SelectContent class="max-h-80">
                  <SelectItem v-for="nom in paysProposes" :key="nom" :value="nom">{{ nom }}</SelectItem>
                </SelectContent>
              </Select>
            </ChampFormulaire>
            <ChampFormulaire libelle="Nationalité" pour="nationalite" :erreur="erreurs.nationalite">
              <Input id="nationalite" v-model="formulaire.nationalite" />
            </ChampFormulaire>
            <ChampFormulaire libelle="Nom et prénom de la mère" pour="mere" :erreur="erreurs.nom_mere">
              <Input id="mere" v-model="formulaire.nom_mere" />
            </ChampFormulaire>
            <ChampFormulaire libelle="CIN ou passeport" pour="piece" :erreur="erreurs.numero_piece">
              <Input id="piece" v-model="formulaire.numero_piece" />
            </ChampFormulaire>
            <ChampFormulaire libelle="Délivrée le" pour="delivrance" :erreur="erreurs.piece_delivree_le">
              <Input id="delivrance" v-model="formulaire.piece_delivree_le" type="date" :aria-invalid="!!erreurs.piece_delivree_le" />
            </ChampFormulaire>
            <ChampFormulaire libelle="Délivrée à" pour="lieu-delivrance" :erreur="erreurs.piece_delivree_a">
              <Input id="lieu-delivrance" v-model="formulaire.piece_delivree_a" />
            </ChampFormulaire>
            <ChampFormulaire libelle="Année du bac" pour="bac-annee" :erreur="erreurs.bac_annee">
              <Input id="bac-annee" v-model="formulaire.bac_annee" type="number" inputmode="numeric" min="1950" :max="new Date().getFullYear()" :aria-invalid="!!erreurs.bac_annee" />
            </ChampFormulaire>
            <ChampFormulaire libelle="Série du bac" pour="bac-serie" :erreur="erreurs.bac_serie" aide="D, A1, A2, C, S, L, OSE, Technique...">
              <Input id="bac-serie" v-model="formulaire.bac_serie" list="series-bac" />
              <datalist id="series-bac">
                <option v-for="serie in ['A1', 'A2', 'C', 'D', 'L', 'S', 'OSE', 'Tech. Génie civil', 'Tech. Industriel', 'Tech. Tertiaire']" :key="serie" :value="serie" />
              </datalist>
            </ChampFormulaire>
            <ChampFormulaire libelle="Diplôme" pour="diplome" :erreur="erreurs.diplome" aide="Dernier diplôme obtenu : Master 2, DEA...">
              <Input id="diplome" v-model="formulaire.diplome" list="diplomes" maxlength="190" />
              <datalist id="diplomes">
                <option v-for="diplome in suggestions.diplome" :key="diplome" :value="diplome" />
              </datalist>
            </ChampFormulaire>
            <ChampFormulaire libelle="Université de délivrance" pour="universite-diplome" :erreur="erreurs.universite_diplome" aide="Université qui a délivré ce diplôme.">
              <Input id="universite-diplome" v-model="formulaire.universite_diplome" list="universites-diplome" maxlength="190" />
              <datalist id="universites-diplome">
                <option v-for="universite in suggestions.universite_diplome" :key="universite" :value="universite" />
              </datalist>
            </ChampFormulaire>
            <ChampFormulaire libelle="Adresse" pour="adresse" :erreur="erreurs.adresse">
              <Input id="adresse" v-model="formulaire.adresse" autocomplete="street-address" />
            </ChampFormulaire>
          </div>

          <!-- 2. Contact et accès -->
          <div v-else-if="courante === 1" class="grid gap-4 sm:grid-cols-2">
            <ChampFormulaire libelle="Adresse e-mail" pour="email" :erreur="erreurs.email" requis>
              <Input id="email" v-model="formulaire.email" type="email" autocomplete="email" autofocus :aria-invalid="!!erreurs.email" />
            </ChampFormulaire>
            <ChampFormulaire libelle="Téléphone" pour="telephone" :erreur="erreurs.telephone" aide="Pour joindre le doctorant ; il peut aussi servir à retrouver son compte. Exemple : 034 12 345 67.">
              <Input id="telephone" v-model="formulaire.telephone" type="tel" autocomplete="tel" :aria-invalid="!!erreurs.telephone" />
            </ChampFormulaire>
            <div v-if="!modification && !candidat" class="flex items-start justify-between gap-4 rounded-md border p-4 sm:col-span-2">
              <div>
                <Label for="invitation">Envoyer le lien d'accès à la création</Label>
                <p class="mt-1 text-xs text-slate-400">Le doctorant reçoit un e-mail pour choisir son mot de passe (lien valable 7 jours).</p>
              </div>
              <Switch id="invitation" v-model="formulaire.envoyer_invitation" />
            </div>
          </div>

          <!-- 3. Thèse -->
          <div v-else-if="courante === 2" class="grid gap-4">
            <ChampFormulaire libelle="Équipe d'accueil" pour="equipe" :erreur="erreurs.equipe_accueil_id" requis>
              <Select v-model="formulaire.equipe_accueil_id">
                <SelectTrigger id="equipe" class="w-full" :aria-invalid="!!erreurs.equipe_accueil_id"><SelectValue placeholder="Choisir l'équipe" /></SelectTrigger>
                <SelectContent>
                  <SelectItem v-for="equipe in equipes" :key="equipe.id" :value="equipe.id">{{ equipe.sigle }}, {{ equipe.nom }}</SelectItem>
                </SelectContent>
              </Select>
            </ChampFormulaire>
            <ChampFormulaire libelle="Sujet de thèse" pour="sujet" :erreur="erreurs.sujet_these" aide="Peut être précisé plus tard.">
              <Textarea id="sujet" v-model="formulaire.sujet_these" rows="3" />
            </ChampFormulaire>
            <div class="grid gap-4 sm:grid-cols-3">
              <ChampFormulaire libelle="Directeur de thèse" pour="directeur" :erreur="erreurs.directeur_these" aide="Avec le titre : Pr RABE Hery.">
                <Input id="directeur" v-model="formulaire.directeur_these" />
              </ChampFormulaire>
              <ChampFormulaire libelle="Co-directeur" pour="codirecteur" :erreur="erreurs.co_directeur">
                <Input id="codirecteur" v-model="formulaire.co_directeur" />
              </ChampFormulaire>
              <ChampFormulaire libelle="Co-encadrant" pour="coencadrant" :erreur="erreurs.co_encadrant">
                <Input id="coencadrant" v-model="formulaire.co_encadrant" />
              </ChampFormulaire>
            </div>
            <AvertissementDirecteurs :nom="formulaire.directeur_these" :sauf="doctorant?.id" />
          </div>

          <!-- 4. Inscription et suivi -->
          <div v-else-if="courante === 3" class="grid gap-5">
            <p v-if="candidat" class="rounded-md bg-sun-50 px-4 py-3 text-sm text-sun-700">
              Candidat : pas d'inscription ni de frais pour l'instant. Il présente son projet de thèse lors d'une séance ; s'il est admis par le jury, il est inscrit en D1 et reçoit sa lettre d'admission.
            </p>
            <ChampFormulaire v-else-if="modification" libelle="Statut du dossier" pour="statut" :erreur="erreurs.statut" requis class="sm:max-w-xs">
              <Select v-model="formulaire.statut">
                <SelectTrigger id="statut" class="w-full"><SelectValue /></SelectTrigger>
                <SelectContent>
                  <SelectItem v-for="[valeur, libelle] in STATUTS" :key="valeur" :value="valeur">{{ libelle }}</SelectItem>
                </SelectContent>
              </Select>
            </ChampFormulaire>
            <div v-else class="rounded-md border p-4">
              <div class="flex items-start justify-between gap-4">
                <div>
                  <Label for="inscrire">Inscrire maintenant</Label>
                  <p class="mt-1 text-xs text-slate-400">D2 ou D3 pour un doctorant déjà avancé. Les droits d'inscription sont ajoutés selon les tarifs des Paramètres.</p>
                </div>
                <Switch id="inscrire" v-model="formulaire.inscrire" />
              </div>
              <div v-if="formulaire.inscrire" class="mt-4 grid gap-4 sm:grid-cols-2">
                <ChampFormulaire libelle="Année" pour="insc-annee" :erreur="erreurs['inscription.annee_universitaire_id']" requis>
                  <Select v-model="formulaire.inscription.annee_universitaire_id">
                    <SelectTrigger id="insc-annee" class="w-full"><SelectValue placeholder="Choisir" /></SelectTrigger>
                    <SelectContent>
                      <SelectItem v-for="annee in annees" :key="annee.id" :value="annee.id">{{ annee.libelle }}</SelectItem>
                    </SelectContent>
                  </Select>
                </ChampFormulaire>
                <ChampFormulaire libelle="Niveau" pour="insc-niveau" :erreur="erreurs['inscription.niveau']" requis>
                  <Select v-model="formulaire.inscription.niveau">
                    <SelectTrigger id="insc-niveau" class="w-full"><SelectValue /></SelectTrigger>
                    <SelectContent>
                      <SelectItem v-for="niveau in ['D1', 'D2', 'D3']" :key="niveau" :value="niveau">{{ niveau }}</SelectItem>
                    </SelectContent>
                  </Select>
                </ChampFormulaire>

              </div>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
              <ChampFormulaire v-if="!candidat" libelle="Matricule" pour="matricule" :erreur="erreurs.matricule" :aide="modification ? 'Modifiable si besoin ; il doit rester unique.' : `Laisser vide pour un numéro automatique${prochainMatricule ? ` (${prochainMatricule})` : ''}.`">
                <Input id="matricule" v-model="formulaire.matricule" :aria-invalid="!!erreurs.matricule" />
              </ChampFormulaire>
              <ChampFormulaire libelle="Référence du dossier" pour="reference-dossier" :erreur="erreurs.reference_dossier" aide="Numéro du dossier de candidature, par exemple D001/26.">
                <Input id="reference-dossier" v-model="formulaire.reference_dossier" maxlength="20" placeholder="D001/26" :aria-invalid="!!erreurs.reference_dossier" />
              </ChampFormulaire>
              <div class="flex items-start justify-between gap-4 rounded-md border p-4">
                <div>
                  <Label for="boursier">Boursier</Label>
                  <p class="mt-1 text-xs text-slate-400">Le doctorant bénéficie d'une bourse de thèse.</p>
                </div>
                <Switch id="boursier" v-model="formulaire.est_boursier" />
              </div>
              <template v-if="formulaire.est_boursier">
                <ChampFormulaire libelle="Taux de bourse (%)" pour="taux-bourse" :erreur="erreurs.taux_bourse">
                  <Input id="taux-bourse" v-model="formulaire.taux_bourse" type="number" inputmode="numeric" min="0" max="100" :aria-invalid="!!erreurs.taux_bourse" />
                </ChampFormulaire>
                <ChampFormulaire libelle="Demande de bourse déposée le" pour="bourse-date" :erreur="erreurs.bourse_demandee_le">
                  <Input id="bourse-date" v-model="formulaire.bourse_demandee_le" type="date" />
                </ChampFormulaire>
                <ChampFormulaire libelle="Référence de la demande" pour="bourse-reference" :erreur="erreurs.bourse_reference">
                  <Input id="bourse-reference" v-model="formulaire.bourse_reference" />
                </ChampFormulaire>
              </template>
              <div v-if="!candidat" class="flex items-start justify-between gap-4 rounded-md border p-4">
                <div>
                  <Label for="retardataire">Retardataire</Label>
                  <p class="mt-1 text-xs text-slate-400">Figure dans la liste des retardataires. Visible uniquement par la scolarité.</p>
                </div>
                <Switch id="retardataire" v-model="formulaire.est_retardataire" />
              </div>
              <div v-if="!candidat" class="flex items-start justify-between gap-4 rounded-md border p-4">
                <div>
                  <Label for="annuaire">Visible dans l'annuaire du site</Label>
                  <p class="mt-1 text-xs text-slate-400">Visible par défaut. À désactiver si le doctorant demande à ne pas y figurer.</p>
                </div>
                <Switch id="annuaire" v-model="formulaire.visible_annuaire" />
              </div>
              <ChampFormulaire libelle="Observation interne" pour="observation" :erreur="erreurs.observation" aide="Visible uniquement par la scolarité." class="sm:col-span-2">
                <Textarea id="observation" v-model="formulaire.observation" rows="2" />
              </ChampFormulaire>
            </div>
          </div>

          <!-- 5. Récapitulatif -->
          <div v-else class="grid gap-4 md:grid-cols-2">
            <section v-for="bloc in recapitulatif" :key="bloc.titre" class="rounded-md border border-gray-200 p-4">
              <div class="mb-3 flex items-center justify-between">
                <h3 class="text-sm font-bold uppercase tracking-wider text-slate-400">{{ bloc.titre }}</h3>
                <Button type="button" variant="ghost" size="sm" class="text-brand-600" @click="allerA(bloc.etape)"><Pencil /> Modifier</Button>
              </div>
              <dl class="grid gap-2 text-sm">
                <div v-for="[libelle, valeur] in bloc.lignes" :key="libelle" class="grid grid-cols-[8.5rem_1fr] gap-2">
                  <dt class="text-slate-400">{{ libelle }}</dt>
                  <dd class="min-w-0 break-words font-medium text-slate-700">{{ valeur }}</dd>
                </div>
              </dl>
            </section>
          </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-gray-200 px-5 py-4 sm:px-7">
          <Button v-if="courante > 0" type="button" variant="outline" @click="allerA(courante - 1)"><ArrowLeft /> Précédent</Button>
          <Button v-else-if="!modification" type="button" variant="ghost" class="text-slate-500" @click="recommencer">Vider le formulaire</Button>
          <Button v-if="modification && auto.different.value" type="button" variant="ghost" class="text-slate-500" :disabled="envoi" @click="retablir"><Undo2 /> Annuler mes modifications</Button>
          <div class="ml-auto flex flex-wrap gap-2">
            <Button v-if="modification && courante < ETAPES.length - 1" type="button" variant="outline" :disabled="envoi" @click="terminer()">
              <Check /> Terminer
            </Button>
            <Button v-if="courante < ETAPES.length - 1" type="submit" :disabled="envoi">
              <Loader2 v-if="envoi" class="animate-spin" />
              Suivant <ArrowRight />
            </Button>
            <Button v-else type="submit" :disabled="envoi">
              <Loader2 v-if="envoi" class="animate-spin" /><Check v-else />
              {{ modification ? 'Terminer' : candidat ? 'Enregistrer la candidature' : 'Créer le dossier' }}
            </Button>
          </div>
        </div>
      </form>
    </div>
  </div>
</template>
