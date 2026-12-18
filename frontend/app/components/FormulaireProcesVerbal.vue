<script lang="ts">
import type { AvisEvaluation, ModaliteAudition, ProcesVerbal, VersionFicheEvaluation } from '~/types'

/** Séance passée du doctorant encore sans PV */
export interface SeancePv { id: number, intitule: string, date: string, version: VersionFicheEvaluation, niveau: string | null, modalite_audition: ModaliteAudition }
export interface PropositionPv { version: VersionFicheEvaluation, niveau: string | null, evalue_le: string, modalite_audition?: ModaliteAudition }
</script>

<script setup lang="ts">
import { CloudCheck, ExternalLink, FileCheck2, FileUp, Loader2, Trash2, TriangleAlert, Undo2, X } from '@lucide/vue'
import { useEventListener } from '@vueuse/core'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Switch } from '@/components/ui/switch'
import { Textarea } from '@/components/ui/textarea'

/**
 * Formulaire du PV, dans l'ordre de la fiche papier signée par le comité, avec enregistrement automatique (useEnregistrementAuto).
 * Un nouveau PV est créé dès que l'avis du comité est coché (il est obligatoire) ; « Annuler cette saisie » le retire.
 * « Admis : Oui » est enregistré aussitôt, mais l'inscription au niveau supérieur n'est créée qu'à la fermeture : un clic par erreur se corrige.
 * Sur ordinateur, tout tient à l'écran sans barre de défilement (demandé par l'utilisateur) : les champs de texte prennent la place restante.
 */
const props = defineProps<{
  nom: string
  depart: { pv: ProcesVerbal | null, proposition: PropositionPv | null, seances: SeancePv[] }
  passageId: number | null
  doctorantId: string | null
}>()
const emit = defineEmits<{ enregistre: [], ferme: [] }>()

const api = useApi()
const pv = ref<ProcesVerbal | null>(props.depart.pv)
const nouveau = !props.depart.pv
/* Dossier, nouveau PV : séances passées du doctorant encore sans PV ; « aucune » = hors séance */
const depuisDossier = nouveau && !props.passageId
const HORS_SEANCE = 'aucune'
const seances = props.depart.seances
const seanceChoisie = ref(seances[0] ? String(seances[0].id) : HORS_SEANCE)
const seance = computed(() => seances.find(s => String(s.id) === seanceChoisie.value) ?? null)

const VERSIONS: { valeur: VersionFicheEvaluation, libelle: string }[] = [
  { valeur: 'projet_these', libelle: 'État d\'avancement (D1)' },
  { valeur: 'these', libelle: 'État d\'avancement (D2 et suivants)' },
]
const LIBELLES: Record<VersionFicheEvaluation, ProcesVerbal['libelles']> = {
  projet_these: {
    tableau_rapport: 'Évaluation du rapport de l\'état d\'avancement',
    critere_rapport: 'Conformité du projet ou du rapport d\'avancement',
    tableau_document: 'Évaluation relative à la formation doctorale 90 crédits',
    regle_validation: '',
  },
  these: {
    tableau_rapport: 'Évaluation du document de thèse',
    critere_rapport: 'Conformité et publications du rapport d\'avancement',
    tableau_document: 'Évaluation du document de la thèse',
    regle_validation: '',
  },
}


const depuisPv = (d: ProcesVerbal) => ({
  version: d.version,
  avis_rapport: d.avis_rapport,
  remarques_rapport: d.remarques_rapport ?? '',
  credits_accordes: d.credits_accordes ?? '' as number | string,
  articles_publies: d.articles_publies ?? '' as number | string,
  avis_document: d.avis_document,
  remarques_ecole: d.remarques_ecole ?? '',
  formations_suivies: d.formations_suivies ?? '' as number | string,
  avis_comite: d.avis_comite as AvisEvaluation | null,
  remarques_generales: d.remarques_generales ?? '',
  observation_comite: d.observation_comite ?? '',
  derogation_a_deposer: d.derogation_a_deposer,
  admis: d.admis,
  ajourne: d.ajourne,
  decision_texte: d.decision_texte ?? '',
  modalite_audition: d.modalite_audition as ModaliteAudition | null,
  evalue_le: d.evalue_le,
})
const proposition = props.depart.proposition
const ouverture: ReturnType<typeof depuisPv> = props.depart.pv
  ? depuisPv(props.depart.pv)
  : {
      version: seances[0]?.version ?? proposition?.version ?? 'these',
      avis_rapport: null, remarques_rapport: '', credits_accordes: '', articles_publies: '',
      avis_document: null, remarques_ecole: '', formations_suivies: '',
      avis_comite: null, remarques_generales: '', observation_comite: '', derogation_a_deposer: false, admis: null, ajourne: false, decision_texte: '',
      modalite_audition: (seances[0]?.modalite_audition ?? proposition?.modalite_audition ?? null) as ModaliteAudition | null,
      evalue_le: seances[0]?.date ?? proposition?.evalue_le ?? '',
    }
const formulaire = reactive({ ...ouverture })
const libelles = computed(() => LIBELLES[formulaire.version])
watch(seance, (choisie) => {
  if (choisie) Object.assign(formulaire, { version: choisie.version, evalue_le: choisie.date, modalite_audition: choisie.modalite_audition })
})

/* Niveau du doctorant pour ce PV : celui du PV enregistré, de la séance choisie, sinon de son inscription */
const niveau = computed(() => pv.value ? pv.value.niveau : seance.value ? seance.value.niveau : proposition?.niveau ?? null)
/** « Demande de dérogation à déposer » ne concerne que le D3 */
const concerneDerogation = computed(() => niveau.value === 'D3')
watch(concerneDerogation, (concerne) => {
  if (!concerne) formulaire.derogation_a_deposer = false
})

const nombre = (valeur: number | string) => valeur === '' ? null : Number(valeur)
const texte = (valeur: string) => valeur.trim() || null
const corps = () => ({
  ...formulaire,
  remarques_rapport: texte(formulaire.remarques_rapport),
  remarques_ecole: texte(formulaire.remarques_ecole),
  remarques_generales: texte(formulaire.remarques_generales),
  observation_comite: texte(formulaire.observation_comite),
  decision_texte: texte(formulaire.decision_texte),
  credits_accordes: nombre(formulaire.credits_accordes),
  articles_publies: nombre(formulaire.articles_publies),
  formations_suivies: nombre(formulaire.formations_suivies),
})

/* Un même envoi refait après une coupure retrouve le PV déjà créé */
const cle = globalThis.crypto?.randomUUID?.()
async function creer(champs: Record<string, unknown>) {
  /* Sans « Admis » : l'inscription suivante ne se crée qu'à la fermeture */
  const corpsCreation = { version: ouverture.version, evalue_le: ouverture.evalue_le, avis_comite: formulaire.avis_comite, ...champs, admis: null, ajourne: false }
  const { data } = props.passageId
    ? await api<{ data: ProcesVerbal }>(`/api/passages/${props.passageId}/proces-verbal`, { method: 'PUT', body: corpsCreation })
    : await api<{ data: ProcesVerbal }>(`/api/doctorants/${props.doctorantId}/proces-verbaux`, { method: 'POST', body: { ...corpsCreation, cle, passage_id: seance.value?.id ?? null } })
  pv.value = data
}
async function envoyer(champs: Record<string, unknown>) {
  let reste = champs
  if (!pv.value) {
    await creer(champs)
    reste = { ...(champs.admis == null ? {} : { admis: champs.admis }), ...(champs.ajourne ? { ajourne: true } : {}) }
    envoyerFichier()
  }
  if (!Object.keys(reste).length) return
  const reponse = await api<{ data: ProcesVerbal, avertissement?: string }>(`/api/proces-verbaux/${pv.value!.id}`, { method: 'PATCH', body: reste, keepalive: true })
  pv.value = reponse.data
  if (reponse.avertissement) toast.warning(reponse.avertissement, { duration: 15000 })
}

const auto = useEnregistrementAuto({ actif: () => !!pv.value || !!formulaire.avis_comite, valeurs: corps, envoyer, delicats: ['evalue_le'] })
/* Une case ou une liste s'enregistre au clic ; un texte, quand on quitte le champ ou après une pause */
watch(() => [formulaire.version, formulaire.avis_rapport, formulaire.avis_document, formulaire.avis_comite, formulaire.derogation_a_deposer, formulaire.admis, formulaire.ajourne, formulaire.modalite_audition], () => { auto.enregistrer() })

const avisManquant = ref(false)
watch(() => formulaire.avis_comite, () => { avisManquant.value = false })
const erreurs = computed<Record<string, string>>(() => ({ ...auto.erreurs.value, ...(avisManquant.value ? { avis_comite: "Cochez l'avis du comité de suivi." } : {}) }))
const aCorriger = computed(() => Object.keys(auto.erreurs.value).length)
/* Rempli avant l'avis du comité : rien n'est encore enregistré */
const commence = computed(() => !pv.value && (!!fichier.value || JSON.stringify(formulaire) !== JSON.stringify(ouverture)))

/** Amène à l'écran le premier champ à corriger. */
const zone = ref<HTMLElement | null>(null)
async function montrerErreur() {
  await nextTick()
  zone.value?.querySelector('[data-erreur]')?.scrollIntoView({ block: 'center', behavior: 'smooth' })
}

const TAILLE_MAX = 10 * 1024 * 1024
const survol = ref(false)
const fichier = ref<File | null>(null)
const champFichier = ref<HTMLInputElement | null>(null)
const erreurFichier = ref('')
const depot = ref(false)
function retenirFichier(choisi?: File) {
  if (!choisi) return
  const erreur = !/\.(pdf|jpe?g|png)$/i.test(choisi.name) ? 'Choisissez un fichier PDF, JPG ou PNG.' : choisi.size > TAILLE_MAX ? 'Ce fichier dépasse 10 Mo.' : ''
  erreurFichier.value = erreur
  if (erreur) return
  fichier.value = choisi
  envoyerFichier()
}
function choisirFichier(evenement: Event) {
  const champ = evenement.target as HTMLInputElement
  retenirFichier(champ.files?.[0])
  champ.value = ''
}
function deposerFichier(evenement: DragEvent) {
  survol.value = false
  retenirFichier(evenement.dataTransfer?.files[0])
}

/* La molette fait défiler la fenêtre, jamais changer un nombre déjà saisi */
const lacher = (evenement: WheelEvent) => (evenement.currentTarget as HTMLElement).blur()


/* Joint le scan choisi dès que le PV existe ; en cas d'échec, le PV reste enregistré et le fichier est à reprendre. */
let envoiFichier: Promise<void> = Promise.resolve()
function envoyerFichier() {
  if (pv.value && fichier.value && !depot.value) envoiFichier = deposer(pv.value.id, fichier.value)
}
async function deposer(id: number, choisi: File) {
  depot.value = true
  const donnees = new FormData()
  donnees.append('fichier', choisi)
  try {
    pv.value = (await api<{ data: ProcesVerbal }>(`/api/proces-verbaux/${id}/fiche-signee`, { method: 'POST', body: donnees })).data
    fichier.value = null
    change.value = true
    toast.success('Fiche signée jointe au PV.')
  }
  catch (e) {
    erreurFichier.value = `Fiche signée pas jointe : ${erreursDeValidation(e).fichier ?? messageErreur(e)}`
  }
  finally {
    depot.value = false
  }
}
async function retirerFichier() {
  if (!pv.value) return
  depot.value = true
  try {
    const reponse = await api<{ data: ProcesVerbal, message: string }>(`/api/proces-verbaux/${pv.value.id}/fiche-signee`, { method: 'DELETE' })
    pv.value = reponse.data
    change.value = true
    toast.success(reponse.message)
  }
  catch (e) {
    toast.error(messageErreur(e))
  }
  finally {
    depot.value = false
  }
}

/* Fermeture : termine l'enregistrement, inscrit un doctorant admis, puis prévient la page */
const occupe = ref(false)
const change = ref(false)
const annulee = ref(false)
const confirmation = ref<'' | 'perdu' | 'echec' | 'annuler'>('')
const aInscrire = () => pv.value?.admis === true && auto.dejaEnregistre.value
/* D'après ce qui est enregistré, jamais une valeur refusée encore à l'écran */
const inscrire = () => api<{ message: string }>(`/api/proces-verbaux/${pv.value!.id}`, { method: 'PUT', body: depuisPv(pv.value!), keepalive: true })
let inscrit = false

async function terminer(volontaire = true) {
  if (occupe.value) return
  if (!pv.value && !formulaire.avis_comite) {
    if (volontaire) {
      avisManquant.value = true
      montrerErreur()
    }
    else if (commence.value) confirmation.value = 'perdu'
    else emit('ferme')
    return
  }
  occupe.value = true
  confirmation.value = ''
  try {
    await auto.enregistrer()
    await envoiFichier
    if (aCorriger.value || auto.nonEnregistre.value || fichier.value) {
      confirmation.value = volontaire && aCorriger.value ? '' : 'echec'
      montrerErreur()
      return
    }
    if (volontaire ? pv.value?.admis === true : aInscrire()) {
      const reponse = await inscrire()
      inscrit = true
      toast.success(reponse.message)
    }
    else if (auto.dejaEnregistre.value) toast.success('Évaluation enregistrée.')
    emit('ferme')
  }
  catch (e) {
    toast.error(messageErreur(e))
    confirmation.value = 'echec'
  }
  finally {
    occupe.value = false
  }
}
const fermer = () => { terminer(false) }
defineExpose({ fermer })

/* Page quittée ou onglet fermé sans passer par « Terminer » : l'inscription du doctorant admis part quand même */
const partir = () => {
  if (inscrit || annulee.value || !aInscrire()) return
  inscrit = true
  inscrire().catch(() => {})
}
useEventListener(window, 'pagehide', partir)
onBeforeUnmount(() => {
  partir()
  if (auto.dejaEnregistre.value || change.value || annulee.value) emit('enregistre')
})

async function annulerSaisie() {
  if (!pv.value) return
  occupe.value = true
  try {
    await auto.enregistrer()
    const { message } = await api<{ message: string }>(`/api/proces-verbaux/${pv.value.id}`, { method: 'DELETE' })
    annulee.value = true
    toast.success(message)
    emit('ferme')
  }
  catch (e) {
    toast.error(messageErreur(e))
  }
  finally {
    occupe.value = false
  }
}
function retablir() {
  Object.assign(formulaire, ouverture)
  auto.enregistrer()
}

const sousTitre = computed(() => [pv.value?.est_derogation ? 'Dérogation' : niveau.value, pv.value?.seance?.intitule].filter(Boolean).join(', ') || 'Recopiez la fiche signée par le comité.')
/* Décision du Conseil : trois cases, gardées dans « admis » et « ajourne » (ajourné vaut non admis pour l'inscription) */
type Decision = 'admis' | 'non_admis' | 'ajourne'
const DECISIONS: { valeur: Decision, libelle: string, teinte: 'positif' | 'negatif' | 'report' }[] = [
  { valeur: 'admis', libelle: 'Admis', teinte: 'positif' },
  { valeur: 'non_admis', libelle: 'Non admis', teinte: 'negatif' },
  { valeur: 'ajourne', libelle: 'Ajourné(e)', teinte: 'report' },
]
const decision = computed<Decision | null>({
  get: () => formulaire.ajourne ? 'ajourne' : formulaire.admis === null ? null : formulaire.admis ? 'admis' : 'non_admis',
  set: (valeur) => {
    formulaire.admis = valeur === null ? null : valeur === 'admis'
    formulaire.ajourne = valeur === 'ajourne'
  },
})
/* Champs de texte sur toute la largeur ; sur ordinateur, ils se partagent la hauteur restante (« extensible ») */
const zoneTexte = 'bg-white px-3.5 py-2 text-base leading-relaxed md:text-[0.95rem] lg:field-sizing-fixed lg:resize-none lg:[@media(max-height:42rem)]:py-1.5!'
const basse = 'lg:[@media(max-height:42rem)]:min-h-10!'
const extensible = 'gap-1.5! lg:min-h-0 lg:content-stretch! lg:grid-rows-[auto_minmax(0,1fr)]'
const nombreChamp = 'h-11 bg-white text-base tabular-nums md:text-[0.95rem] lg:h-10'
const section = 'flex flex-col gap-4 px-5 py-4 sm:px-6 lg:min-h-0 lg:gap-3 lg:py-3 lg:[@media(max-height:42rem)]:gap-2! lg:[@media(max-height:42rem)]:py-2!'
const titre = 'flex items-center gap-2.5 text-base font-semibold leading-snug text-slate-900'
const numero = 'flex size-6 flex-none items-center justify-center rounded-full bg-brand-100 text-xs font-bold tabular-nums text-brand-800'
</script>

<template>
  <!-- Le doctorant, puis la séance, la version de la fiche et la date -->
  <div class="flex flex-none flex-col gap-4 border-b border-gray-200 bg-gray-50 px-5 py-4 sm:px-6 lg:flex-row lg:items-center lg:justify-between lg:gap-6 lg:py-3 lg:pe-14">
    <DialogHeader class="min-w-0 gap-1 pe-8 text-start lg:pe-0">
      <DialogTitle class="leading-snug">PV d'évaluation de {{ nom }}</DialogTitle>
      <DialogDescription class="leading-snug">{{ sousTitre }}<span v-if="depart.pv?.notifie_le" class="font-medium text-sun-700">. Résultat déjà envoyé : une modification le remet en attente.</span></DialogDescription>
    </DialogHeader>
    <div class="grid gap-3 sm:grid-cols-2 lg:flex lg:flex-none">
      <ChampFormulaire v-if="depuisDossier" libelle="Séance" pour="pv-seance" :erreur="erreurs.passage_id" class="gap-1! sm:col-span-2 lg:w-60">
        <Select v-model="seanceChoisie" :disabled="!!pv">
          <SelectTrigger id="pv-seance" class="h-11! w-full bg-white lg:h-10!"><SelectValue /></SelectTrigger>
          <SelectContent>
            <SelectItem v-for="s in seances" :key="s.id" :value="String(s.id)">{{ s.intitule }}, {{ formaterDate(s.date) }}</SelectItem>
            <SelectItem :value="HORS_SEANCE">Hors séance</SelectItem>
          </SelectContent>
        </Select>
      </ChampFormulaire>
      <ChampFormulaire libelle="Version de la fiche" pour="pv-version" :erreur="erreurs.version" class="gap-1! lg:w-54 xl:w-56">
        <Select v-model="formulaire.version">
          <SelectTrigger id="pv-version" class="h-11! w-full bg-white lg:h-10!"><SelectValue /></SelectTrigger>
          <SelectContent>
            <SelectItem v-for="v in VERSIONS" :key="v.valeur" :value="v.valeur">{{ v.libelle }}</SelectItem>
          </SelectContent>
        </Select>
      </ChampFormulaire>
      <ChampFormulaire libelle="Date de l'évaluation" pour="pv-date" :erreur="erreurs.evalue_le" requis class="gap-1! lg:w-40 xl:w-44">
        <Input id="pv-date" v-model="formulaire.evalue_le" type="date" :class="nombreChamp" :aria-invalid="!!erreurs.evalue_le" />
      </ChampFormulaire>
      <!-- « L'audition s'est déroulée en », imprimé sur la fiche ; proposé d'après le lieu de la séance -->
      <ChampFormulaire libelle="Audition en" pour="pv-modalite" :erreur="erreurs.modalite_audition" class="gap-1! lg:w-38 xl:w-44">
        <Select v-model="formulaire.modalite_audition">
          <SelectTrigger id="pv-modalite" class="h-11! w-full bg-white lg:h-10!"><SelectValue placeholder="Non précisée" /></SelectTrigger>
          <SelectContent>
            <SelectItem v-for="m in MODALITES_AUDITION" :key="m.valeur" :value="m.valeur">{{ m.court }}</SelectItem>
          </SelectContent>
        </Select>
      </ChampFormulaire>
    </div>
  </div>

  <div ref="zone" class="min-h-0 flex-1 overflow-y-auto overscroll-contain max-lg:[scrollbar-width:none]">
    <form id="form-pv" class="grid lg:h-full lg:grid-cols-2 lg:grid-rows-[minmax(0,1fr)] lg:divide-x lg:divide-gray-200" novalidate @submit.prevent="terminer()" @focusout="auto.enregistrer()" @dragover.prevent="survol = true" @dragleave="survol = false" @drop.prevent="deposerFichier">
      <!-- Les deux tableaux de la fiche -->
      <div class="flex flex-col divide-y divide-gray-200 lg:min-h-0">
        <section :class="section" class="lg:flex-1" aria-labelledby="pv-titre-1">
          <h3 id="pv-titre-1" :class="titre"><span :class="numero" aria-hidden="true">1</span>{{ libelles.tableau_rapport }}</h3>
          <ChoixAvis v-model="formulaire.avis_rapport" ajourne nom="avis-rapport" :libelle="libelles.critere_rapport" :erreur="erreurs.avis_rapport" />
          <div class="grid grid-cols-2 gap-4">
            <ChampFormulaire libelle="Crédits accordés" pour="pv-credits" :erreur="erreurs.credits_accordes" class="gap-1.5!">
              <div class="relative">
                <Input id="pv-credits" v-model="formulaire.credits_accordes" type="number" min="0" max="150" inputmode="numeric" :class="nombreChamp" class="pe-14" :aria-invalid="!!erreurs.credits_accordes" @wheel="lacher" />
                <span class="pointer-events-none absolute right-3.5 top-1/2 -translate-y-1/2 text-sm text-slate-500">/ 150</span>
              </div>
            </ChampFormulaire>
            <ChampFormulaire libelle="Articles publiés" pour="pv-articles" :erreur="erreurs.articles_publies" class="gap-1.5!">
              <Input id="pv-articles" v-model="formulaire.articles_publies" type="number" min="0" max="50" inputmode="numeric" :class="nombreChamp" :aria-invalid="!!erreurs.articles_publies" @wheel="lacher" />
            </ChampFormulaire>
          </div>
          <ChampFormulaire libelle="Remarques et recommandations" pour="pv-remarques-rapport" :erreur="erreurs.remarques_rapport" :class="extensible" class="lg:flex-1">
            <Textarea id="pv-remarques-rapport" v-model="formulaire.remarques_rapport" rows="2" maxlength="3000" :class="[zoneTexte, basse]" class="min-h-20 lg:min-h-14" />
          </ChampFormulaire>
        </section>

        <section :class="section" class="lg:flex-[0.7]" aria-labelledby="pv-titre-2">
          <h3 id="pv-titre-2" :class="titre"><span :class="numero" aria-hidden="true">2</span>{{ libelles.tableau_document }}</h3>
          <ChoixAvis v-model="formulaire.avis_document" ajourne nom="avis-document" libelle="Avis" :erreur="erreurs.avis_document" />
          <div class="grid gap-4 sm:grid-cols-[8.5rem_minmax(0,1fr)] lg:min-h-0 lg:flex-1">
            <ChampFormulaire libelle="Formations suivies" pour="pv-formations" :erreur="erreurs.formations_suivies" class="gap-1.5!">
              <Input id="pv-formations" v-model="formulaire.formations_suivies" type="number" min="0" max="50" inputmode="numeric" :class="nombreChamp" :aria-invalid="!!erreurs.formations_suivies" @wheel="lacher" />
            </ChampFormulaire>
            <ChampFormulaire libelle="Remarques réservées à l'École doctorale" pour="pv-remarques-ecole" :erreur="erreurs.remarques_ecole" :class="extensible">
              <Textarea id="pv-remarques-ecole" v-model="formulaire.remarques_ecole" rows="2" maxlength="3000" placeholder="Jamais vues par le doctorant" :class="[zoneTexte, basse]" class="min-h-20 lg:min-h-14" />
            </ChampFormulaire>
          </div>
        </section>
      </div>

      <!-- Avis du comité et fiche signée -->
      <div class="flex flex-col divide-y divide-gray-200 lg:min-h-0 max-lg:border-t max-lg:border-gray-200">
        <section :class="section" class="lg:flex-1" aria-labelledby="pv-titre-3">
          <h3 id="pv-titre-3" :class="titre"><span :class="numero" aria-hidden="true">3</span>Avis du comité de suivi</h3>
          <ChoixAvis v-model="formulaire.avis_comite" ajourne nom="avis-comite" libelle="Avis du comité" requis :erreur="erreurs.avis_comite" />
          <ChampFormulaire libelle="Remarques et recommandations générales" pour="pv-remarques-generales" :erreur="erreurs.remarques_generales" :class="extensible" class="lg:flex-[1.6]">
            <Textarea id="pv-remarques-generales" v-model="formulaire.remarques_generales" rows="4" maxlength="3000" :class="[zoneTexte, basse]" class="min-h-28 lg:min-h-18" />
          </ChampFormulaire>
          <div class="relative grid lg:flex-1 lg:grid-rows-[minmax(0,1fr)]">
            <ChampFormulaire libelle="Observation" pour="pv-observation" :erreur="erreurs.observation_comite" :class="extensible">
              <Textarea id="pv-observation" v-model="formulaire.observation_comite" rows="2" maxlength="3000" placeholder="Par exemple : D3, dérogation 6 mois" :class="zoneTexte" class="min-h-20 lg:min-h-14 lg:[@media(max-height:42rem)]:min-h-15" />
            </ChampFormulaire>
            <!-- D3 : sur la ligne du libellé, pour ne pas prendre de hauteur -->
            <label v-if="concerneDerogation" class="flex cursor-pointer items-center justify-between gap-2 text-sm max-sm:mt-3 sm:absolute sm:end-0 sm:top-0 font-medium leading-none text-slate-700" for="pv-derogation">
              Demande de dérogation à déposer
              <Switch id="pv-derogation" v-model="formulaire.derogation_a_deposer" />
            </label>
          </div>
          <div class="grid gap-2 lg:[@media(max-height:42rem)]:gap-1.5">
            <ChoixUnique v-model="decision" nom="decision" libelle="Décision du Conseil de l'École Doctorale" :options="DECISIONS" :erreur="erreurs.admis ?? erreurs.ajourne" />
            <!-- Texte libre sur toute la largeur, pour l'écrire et le relire en entier -->
            <div class="grid gap-1.5 sm:grid-cols-[auto_minmax(0,1fr)] sm:items-center sm:gap-3">
              <Label for="pv-decision-texte" class="text-slate-700">Ou texte libre</Label>
              <Input id="pv-decision-texte" v-model="formulaire.decision_texte" maxlength="255" :placeholder="pv?.decision_conseil ?? 'Imprimé à la place de la case cochée'" :class="nombreChamp" :aria-invalid="!!erreurs.decision_texte" />
              <p v-if="erreurs.decision_texte" data-erreur class="text-sm text-destructive sm:col-span-2">{{ erreurs.decision_texte }}</p>
            </div>
          </div>
          <p v-if="!concerneDerogation" class="-mt-1 text-xs leading-snug text-slate-500 lg:[@media(max-height:42rem)]:hidden">« Admis » inscrit un D1 ou un D2 au niveau supérieur l'année suivante, avec ses frais, à la fermeture de cette fenêtre.</p>
          <p v-else-if="formulaire.derogation_a_deposer || pv?.decision_imprimee === false" class="-mt-1 text-xs leading-snug text-slate-500 lg:[@media(max-height:42rem)]:hidden">Dérogation : la décision n'est pas imprimée sur la fiche.</p>
        </section>

        <section class="flex flex-none flex-wrap items-center gap-x-4 gap-y-2 px-5 py-4 sm:px-6 lg:py-3 lg:[@media(max-height:42rem)]:py-2!" aria-labelledby="pv-titre-4">
          <h3 id="pv-titre-4" :class="titre"><span :class="numero" aria-hidden="true">4</span>Fiche signée</h3>
          <div v-if="fichier" class="flex h-10 min-w-0 flex-1 items-center gap-2 rounded-lg border border-leaf-600 bg-leaf-50 ps-3 pe-1 text-sm" :title="pv ? undefined : 'Jointe dès que l\'avis du comité est coché'">
            <Loader2 v-if="depot" class="size-4 flex-none animate-spin text-leaf-600" aria-hidden="true" /><FileCheck2 v-else class="size-4 flex-none text-leaf-600" aria-hidden="true" />
            <span class="min-w-0 flex-1 truncate font-medium text-slate-800">{{ fichier.name }} <span class="font-normal text-slate-500">({{ formaterTaille(fichier.size) }})</span></span>
            <Button type="button" variant="ghost" size="icon-sm" class="text-slate-500 hover:text-destructive" aria-label="Ne pas joindre ce fichier" title="Ne pas joindre" :disabled="depot" @click="() => { fichier = null; erreurFichier = '' }"><X /></Button>
          </div>
          <div v-else-if="pv?.fiche_signee" class="flex h-10 min-w-0 flex-1 items-center gap-0.5 rounded-lg border border-gray-300 ps-3 pe-1 text-sm">
            <FileCheck2 class="me-1.5 size-4 flex-none text-brand-700" aria-hidden="true" />
            <span class="min-w-0 flex-1 truncate font-medium text-slate-800">{{ pv.fiche_signee.nom }} <span class="font-normal text-slate-500">({{ formaterTaille(pv.fiche_signee.taille) }})</span></span>
            <Button variant="ghost" size="icon-sm" class="text-slate-500 hover:text-brand-700" as-child>
              <a :href="pv.fiche_signee.url" target="_blank" rel="noopener" aria-label="Ouvrir la fiche signée" title="Ouvrir"><ExternalLink /></a>
            </Button>
            <Button type="button" variant="ghost" size="icon-sm" class="text-slate-500 hover:text-brand-700" aria-label="Remplacer la fiche signée" title="Remplacer" :disabled="depot" @click="champFichier?.click()"><FileUp /></Button>
            <Button type="button" variant="ghost" size="icon-sm" class="text-slate-500 hover:text-destructive" aria-label="Retirer la fiche signée" title="Retirer" :disabled="depot" @click="retirerFichier"><Trash2 /></Button>
          </div>
          <button
            v-else
            type="button"
            class="flex h-10 min-w-0 flex-1 items-center gap-2.5 rounded-lg border border-dashed px-3 text-start text-sm outline-none transition-colors focus-visible:ring-2 focus-visible:ring-brand-500"
            :class="survol ? 'border-brand-600 bg-brand-50' : erreurFichier ? 'border-destructive hover:bg-gray-50' : 'border-gray-400 hover:border-brand-500 hover:bg-gray-50'"
            @click="champFichier?.click()"
          >
            <FileUp class="size-4 flex-none text-slate-500" aria-hidden="true" />
            <span class="truncate"><span class="font-medium text-slate-800">Joindre le scan</span> <span class="text-xs text-slate-500">PDF, JPG ou PNG, 10 Mo au plus</span></span>
          </button>
          <input ref="champFichier" type="file" accept=".pdf,.jpg,.jpeg,.png" class="hidden" @change="choisirFichier">
          <p v-if="erreurFichier" data-erreur class="w-full text-sm text-destructive">{{ erreurFichier }}</p>
        </section>
      </div>
    </form>
  </div>

  <DialogFooter class="flex-none flex-row flex-wrap items-center justify-end gap-2 border-t border-gray-200 px-5 pb-[calc(0.75rem+var(--bas-securise,0px))] pt-3 sm:px-6">
    <template v-if="confirmation">
      <p class="me-auto text-sm font-medium text-slate-800 max-sm:w-full" role="alert">
        <template v-if="confirmation === 'perdu'">Rien n'est enregistré : l'avis du comité n'est pas coché.</template>
        <template v-else-if="confirmation === 'annuler'">Supprimer cette évaluation qui vient d'être saisie ?</template>
        <template v-else>{{ aCorriger ? 'Un champ à corriger n\'est pas enregistré.' : `Les dernières modifications ne sont pas enregistrées. ${auto.echec.value}` }}</template>
      </p>
      <Button variant="outline" class="h-10 max-sm:flex-1" :disabled="occupe" @click="confirmation = ''">Continuer la saisie</Button>
      <Button v-if="confirmation === 'annuler'" variant="outline" class="h-10 text-destructive hover:text-destructive max-sm:flex-1" :disabled="occupe" @click="annulerSaisie"><Loader2 v-if="occupe" class="animate-spin" /><Trash2 v-else /> Supprimer</Button>
      <Button v-else variant="outline" class="h-10 text-destructive hover:text-destructive max-sm:flex-1" :disabled="occupe" @click="emit('ferme')">Fermer sans enregistrer</Button>
    </template>
    <template v-else>
      <div class="me-auto flex min-w-0 items-center gap-1.5 text-sm max-sm:w-full" role="status">
        <template v-if="auto.enCours.value || depot"><Loader2 class="size-4 flex-none animate-spin text-slate-400" /><span class="text-slate-500">Enregistrement...</span></template>
        <button v-else-if="aCorriger" type="button" class="flex items-center gap-1.5 font-semibold text-destructive" @click="montrerErreur"><TriangleAlert class="size-4 flex-none" />{{ aCorriger > 1 ? `${aCorriger} champs à corriger` : 'Un champ à corriger' }}</button>
        <button v-else-if="auto.echec.value && auto.nonEnregistre.value" type="button" class="flex items-center gap-1.5 font-semibold text-destructive" :title="auto.echec.value" @click="auto.enregistrer()"><TriangleAlert class="size-4 flex-none" />Pas enregistré, réessayer</button>
        <span v-else-if="!pv" class="text-slate-600">Cochez l'avis du comité : tout s'enregistre ensuite automatiquement.</span>
        <span v-else-if="auto.nonEnregistre.value" class="text-slate-500">Saisie en cours</span>
        <template v-else><CloudCheck class="size-4 flex-none text-brand-600" /><span class="text-slate-600">{{ auto.dejaEnregistre.value ? 'Tout est enregistré' : 'Enregistrement automatique' }}</span></template>
      </div>
      <Button v-if="nouveau && pv" type="button" variant="ghost" class="h-10 text-slate-500 hover:text-destructive" :disabled="occupe" @click="confirmation = 'annuler'"><Trash2 /> Annuler cette saisie</Button>
      <Button v-else-if="!nouveau && auto.different.value" type="button" variant="ghost" class="h-10 text-slate-500" :disabled="occupe" @click="retablir"><Undo2 /> Annuler mes modifications</Button>
      <Button v-else-if="!pv" type="button" variant="outline" class="h-10 max-sm:flex-1" @click="fermer">Annuler</Button>
      <Button type="submit" form="form-pv" class="h-10 px-6 max-sm:flex-1" :disabled="occupe"><Loader2 v-if="occupe" class="animate-spin" /> Terminer</Button>
    </template>
  </DialogFooter>
</template>
