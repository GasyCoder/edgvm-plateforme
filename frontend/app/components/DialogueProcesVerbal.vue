<script setup lang="ts">
import { ExternalLink, FileCheck2, FileUp, Loader2, Trash2, X } from '@lucide/vue'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Switch } from '@/components/ui/switch'
import { Textarea } from '@/components/ui/textarea'
import type { AvisEvaluation, PassageSeance, ProcesVerbal, VersionFicheEvaluation } from '~/types'

/**
 * Saisie du PV, dans l'ordre de la fiche d'évaluation papier signée par le comité, avec le scan de la fiche signée.
 * Trois entrées : un passage de la page séance ; le dossier du doctorant pour un nouveau PV (rattaché à l'une
 * de ses séances passées, ou hors séance) ; le dossier ou la page Évaluations pour modifier un PV existant.
 * Sur ordinateur, tout tient à l'écran sans barre de défilement (demandé par l'utilisateur) : les champs de texte prennent la place restante.
 * Une saisie non enregistrée ne se perd pas d'un clic à côté de la fenêtre.
 */
const props = defineProps<{
  passage?: PassageSeance | null
  doctorant?: { id: string, nom_complet: string } | null
  procesVerbal?: ProcesVerbal | null
}>()
const emit = defineEmits<{ enregistre: [] }>()
const ouvert = defineModel<boolean>('open', { default: false })

const api = useApi()
/* Un PV enregistré ou modifié change le nombre de résultats à envoyer (pastille du menu) */
const { rafraichir: rafraichirEvaluations } = useEvaluations()
const chargement = ref(false)
const occupe = ref(false)
const pv = ref<ProcesVerbal | null>(null)
const erreurs = ref<Record<string, string>>({})
const fichier = ref<File | null>(null)
const champFichier = ref<HTMLInputElement | null>(null)

/* Dossier, nouveau PV : séances passées du doctorant encore sans PV ; « aucune » = hors séance */
const HORS_SEANCE = 'aucune'
const seances = ref<{ id: number, intitule: string, date: string, version: VersionFicheEvaluation, niveau: string | null }[]>([])
const seanceChoisie = ref<string>(HORS_SEANCE)
const depuisDossier = computed(() => !props.passage && !pv.value)
const nomDoctorant = computed(() => props.passage?.doctorant.nom_complet ?? props.doctorant?.nom_complet ?? '')
/* Niveau du doctorant pour ce PV : celui du PV enregistré, de la séance choisie, sinon de son inscription */
const niveauPropose = ref<string | null>(null)
const niveau = computed(() => {
  if (pv.value) return pv.value.niveau
  if (depuisDossier.value && seanceChoisie.value !== HORS_SEANCE) return seances.value.find(s => String(s.id) === seanceChoisie.value)?.niveau ?? null
  return niveauPropose.value
})
/** « Demande de dérogation à déposer » ne concerne que le D3 */
const concerneDerogation = computed(() => niveau.value === 'D3')
watch(concerneDerogation, (concerne) => {
  if (!concerne) formulaire.derogation_a_deposer = false
})

watch(seanceChoisie, (id) => {
  const seance = seances.value.find(s => String(s.id) === id)
  if (seance) Object.assign(formulaire, { version: seance.version, evalue_le: seance.date })
})

const VERSIONS: { valeur: VersionFicheEvaluation, libelle: string }[] = [
  { valeur: 'projet_these', libelle: 'Projet de thèse (D1)' },
  { valeur: 'these', libelle: 'Thèse (D2 et suivants)' },
]
const LIBELLES: Record<VersionFicheEvaluation, ProcesVerbal['libelles']> = {
  projet_these: {
    tableau_rapport: 'Évaluation du document de projet de thèse',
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

const vide = () => ({
  version: 'these' as VersionFicheEvaluation,
  avis_rapport: null as AvisEvaluation | null,
  remarques_rapport: '',
  credits_accordes: '' as number | string,
  articles_publies: '' as number | string,
  avis_document: null as AvisEvaluation | null,
  remarques_ecole: '',
  formations_suivies: '' as number | string,
  avis_comite: null as AvisEvaluation | null,
  remarques_generales: '',
  observation_comite: '',
  derogation_a_deposer: false,
  admis: null as boolean | null,
  evalue_le: '',
})
const formulaire = reactive(vide())
const libelles = computed(() => LIBELLES[formulaire.version])

/* Un champ corrigé n'est plus signalé en erreur */
watch(() => ({ ...formulaire }), (apres, avant) => {
  for (const champ of Object.keys(apres) as (keyof typeof apres)[]) {
    if (apres[champ] !== avant[champ] && erreurs.value[champ]) erreurs.value = { ...erreurs.value, [champ]: '' }
  }
})

function remplir(d: ProcesVerbal) {
  Object.assign(formulaire, {
    version: d.version,
    avis_rapport: d.avis_rapport,
    remarques_rapport: d.remarques_rapport ?? '',
    credits_accordes: d.credits_accordes ?? '',
    articles_publies: d.articles_publies ?? '',
    avis_document: d.avis_document,
    remarques_ecole: d.remarques_ecole ?? '',
    formations_suivies: d.formations_suivies ?? '',
    avis_comite: d.avis_comite,
    remarques_generales: d.remarques_generales ?? '',
    observation_comite: d.observation_comite ?? '',
    derogation_a_deposer: d.derogation_a_deposer,
    admis: d.admis,
    evalue_le: d.evalue_le,
  })
}

/* Saisie en cours : fermer demande confirmation */
const initial = ref('')
const etat = () => JSON.stringify([formulaire, seanceChoisie.value])
const modifie = computed(() => !!initial.value && (!!fichier.value || etat() !== initial.value))
const confirmerFermeture = ref(false)
async function retenirEtat() {
  await nextTick()
  initial.value = etat()
}
function fermer() {
  if (occupe.value) return
  if (modifie.value) confirmerFermeture.value = true
  else ouvert.value = false
}

watch(ouvert, async (estOuvert) => {
  if (!estOuvert) return
  initial.value = ''
  confirmerFermeture.value = false
  Object.assign(formulaire, vide())
  erreurs.value = {}
  fichier.value = null
  pv.value = props.procesVerbal ?? null
  seances.value = []
  seanceChoisie.value = HORS_SEANCE
  niveauPropose.value = props.passage?.doctorant.niveau ?? null
  if (pv.value) {
    remplir(pv.value)
    await retenirEtat()
    return
  }
  chargement.value = true
  try {
    if (props.passage) {
      const reponse = await api<{ data: ProcesVerbal | null, proposition: { version: VersionFicheEvaluation, niveau: string | null, evalue_le: string } | null }>(`/api/passages/${props.passage.id}/proces-verbal`)
      pv.value = reponse.data
      if (reponse.data) remplir(reponse.data)
      else if (reponse.proposition) {
        Object.assign(formulaire, { version: reponse.proposition.version, evalue_le: reponse.proposition.evalue_le })
        niveauPropose.value = reponse.proposition.niveau
      }
    }
    else if (props.doctorant) {
      const reponse = await api<{ proposition: { version: VersionFicheEvaluation, niveau: string | null, evalue_le: string }, passages: typeof seances.value }>(`/api/doctorants/${props.doctorant.id}/proces-verbaux/nouveau`)
      seances.value = reponse.passages
      niveauPropose.value = reponse.proposition.niveau
      Object.assign(formulaire, { version: reponse.proposition.version, evalue_le: reponse.proposition.evalue_le })
      if (reponse.passages[0]) seanceChoisie.value = String(reponse.passages[0].id)
    }
  }
  catch (e) {
    toast.error(messageErreur(e))
    ouvert.value = false
  }
  finally {
    chargement.value = false
  }
  await retenirEtat()
})

const nombre = (valeur: number | string) => valeur === '' ? null : Number(valeur)
const texte = (valeur: string) => valeur.trim() || null

/* Modifier un PV existant, compléter celui d'un passage, ou créer depuis le dossier */
function adresse(): { chemin: string, methode: 'PUT' | 'POST' } {
  if (pv.value) return { chemin: `/api/proces-verbaux/${pv.value.id}`, methode: 'PUT' }
  if (props.passage) return { chemin: `/api/passages/${props.passage.id}/proces-verbal`, methode: 'PUT' }
  return { chemin: `/api/doctorants/${props.doctorant!.id}/proces-verbaux`, methode: 'POST' }
}

async function enregistrer() {
  if (!props.passage && !props.doctorant && !pv.value) return
  occupe.value = true
  erreurs.value = {}
  confirmerFermeture.value = false
  try {
    const f = formulaire
    const { chemin, methode } = adresse()
    const reponse = await api<{ data: ProcesVerbal, message: string, avertissement?: string }>(chemin, {
      method: methode,
      body: {
        ...f,
        passage_id: depuisDossier.value && seanceChoisie.value !== HORS_SEANCE ? Number(seanceChoisie.value) : null,
        remarques_rapport: texte(f.remarques_rapport),
        remarques_ecole: texte(f.remarques_ecole),
        remarques_generales: texte(f.remarques_generales),
        observation_comite: texte(f.observation_comite),
        credits_accordes: nombre(f.credits_accordes),
        articles_publies: nombre(f.articles_publies),
        formations_suivies: nombre(f.formations_suivies),
      },
    })
    pv.value = reponse.data
    if (reponse.avertissement) toast.warning(reponse.avertissement, { duration: 15000 })
    if (fichier.value && !(await envoyerFichier())) {
      await retenirEtat()
      emit('enregistre')
      rafraichirEvaluations()
      return
    }
    toast.success(reponse.message)
    emit('enregistre')
    rafraichirEvaluations()
    ouvert.value = false
  }
  catch (e) {
    erreurs.value = erreursDeValidation(e)
    if (Object.keys(erreurs.value).length) montrerErreur()
    else toast.error(messageErreur(e))
  }
  finally {
    occupe.value = false
  }
}

/** Amène à l'écran le premier champ à corriger. */
const zone = ref<HTMLElement | null>(null)
async function montrerErreur() {
  await nextTick()
  zone.value?.querySelector('[data-erreur]')?.scrollIntoView({ block: 'center', behavior: 'smooth' })
}

/** Joint le scan choisi au PV enregistré ; en cas d'échec, le PV reste enregistré et la fenêtre reste ouverte. */
async function envoyerFichier(): Promise<boolean> {
  if (!pv.value || !fichier.value) return true
  const donnees = new FormData()
  donnees.append('fichier', fichier.value)
  try {
    const reponse = await api<{ data: ProcesVerbal }>(`/api/proces-verbaux/${pv.value.id}/fiche-signee`, { method: 'POST', body: donnees })
    pv.value = reponse.data
    fichier.value = null
    return true
  }
  catch (e) {
    const message = erreursDeValidation(e).fichier ?? messageErreur(e)
    erreurs.value = { fichier: message }
    toast.error(`PV enregistré, mais la fiche signée n'a pas été jointe : ${message}`)
    return false
  }
}

async function retirerFichier() {
  if (!pv.value) return
  occupe.value = true
  try {
    const reponse = await api<{ data: ProcesVerbal, message: string }>(`/api/proces-verbaux/${pv.value.id}/fiche-signee`, { method: 'DELETE' })
    pv.value = reponse.data
    toast.success(reponse.message)
    emit('enregistre')
    rafraichirEvaluations()
  }
  catch (e) {
    toast.error(messageErreur(e))
  }
  finally {
    occupe.value = false
  }
}

const TAILLE_MAX = 10 * 1024 * 1024
const survol = ref(false)
function retenirFichier(choisi?: File) {
  if (!choisi) return
  const erreur = !/\.(pdf|jpe?g|png)$/i.test(choisi.name) ? 'Choisissez un fichier PDF, JPG ou PNG.' : choisi.size > TAILLE_MAX ? 'Ce fichier dépasse 10 Mo.' : ''
  erreurs.value = { ...erreurs.value, fichier: erreur }
  if (!erreur) fichier.value = choisi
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

const seanceAffichee = computed(() => pv.value?.seance?.intitule ?? null)
const ADMIS = [{ valeur: true, libelle: 'Oui', teinte: 'positif' as const }, { valeur: false, libelle: 'Non', teinte: 'negatif' as const }]
/* Champs de texte sur toute la largeur ; sur ordinateur, ils se partagent la hauteur restante (« extensible ») */
const zoneTexte = 'bg-white px-3.5 py-2 text-base leading-relaxed md:text-[0.95rem] lg:field-sizing-fixed lg:resize-none lg:[@media(max-height:42rem)]:min-h-10! lg:[@media(max-height:42rem)]:py-1.5!'
const extensible = 'gap-1.5! lg:min-h-0 lg:content-stretch! lg:grid-rows-[auto_minmax(0,1fr)]'
const nombreChamp = 'h-11 bg-white text-base tabular-nums md:text-[0.95rem] lg:h-10'
const section = 'flex flex-col gap-4 px-5 py-4 sm:px-6 lg:min-h-0 lg:gap-3 lg:py-3 lg:[@media(max-height:42rem)]:gap-2! lg:[@media(max-height:42rem)]:py-2!'
const titre = 'flex items-center gap-2.5 text-base font-semibold leading-snug text-slate-900'
const numero = 'flex size-6 flex-none items-center justify-center rounded-full bg-brand-100 text-xs font-bold tabular-nums text-brand-800'
</script>

<template>
  <Dialog :open="ouvert" @update:open="etatVoulu => etatVoulu ? (ouvert = true) : fermer()">
    <DialogContent class="flex! max-h-[96dvh]! flex-col gap-0! overflow-hidden! p-0! max-sm:max-w-[calc(100%-1rem)]! sm:max-w-2xl lg:h-[min(96dvh,52rem)] lg:max-w-[min(80rem,calc(100%-2rem))]">
      <!-- Le doctorant, puis la séance, la version de la fiche et la date -->
      <div class="flex flex-none flex-col gap-4 border-b border-gray-200 bg-gray-50 px-5 py-4 sm:px-6 lg:flex-row lg:items-center lg:justify-between lg:gap-6 lg:py-3 lg:pe-14">
        <DialogHeader class="min-w-0 gap-1 pe-8 text-start lg:pe-0">
          <DialogTitle class="leading-snug">PV d'évaluation de {{ nomDoctorant }}</DialogTitle>
          <DialogDescription class="leading-snug">{{ [pv?.est_derogation ? 'Dérogation' : niveau, seanceAffichee].filter(Boolean).join(', ') || 'Recopiez la fiche signée par le comité.' }}</DialogDescription>
        </DialogHeader>
        <div v-if="!chargement" class="grid gap-3 sm:grid-cols-2 lg:flex lg:flex-none">
          <ChampFormulaire v-if="depuisDossier" libelle="Séance" pour="pv-seance" :erreur="erreurs.passage_id" class="gap-1! sm:col-span-2 lg:w-60">
            <Select v-model="seanceChoisie">
              <SelectTrigger id="pv-seance" class="h-11! w-full bg-white lg:h-10!"><SelectValue /></SelectTrigger>
              <SelectContent>
                <SelectItem v-for="s in seances" :key="s.id" :value="String(s.id)">{{ s.intitule }}, {{ formaterDate(s.date) }}</SelectItem>
                <SelectItem :value="HORS_SEANCE">Hors séance</SelectItem>
              </SelectContent>
            </Select>
          </ChampFormulaire>
          <ChampFormulaire libelle="Version de la fiche" pour="pv-version" :erreur="erreurs.version" class="gap-1! lg:w-56">
            <Select v-model="formulaire.version">
              <SelectTrigger id="pv-version" class="h-11! w-full bg-white lg:h-10!"><SelectValue /></SelectTrigger>
              <SelectContent>
                <SelectItem v-for="v in VERSIONS" :key="v.valeur" :value="v.valeur">{{ v.libelle }}</SelectItem>
              </SelectContent>
            </Select>
          </ChampFormulaire>
          <ChampFormulaire libelle="Date de l'évaluation" pour="pv-date" :erreur="erreurs.evalue_le" requis class="gap-1! lg:w-44">
            <Input id="pv-date" v-model="formulaire.evalue_le" type="date" :class="nombreChamp" :aria-invalid="!!erreurs.evalue_le" />
          </ChampFormulaire>
        </div>
      </div>

      <div ref="zone" class="min-h-0 flex-1 overflow-y-auto overscroll-contain max-lg:[scrollbar-width:none]">
        <div v-if="chargement" class="grid gap-6 px-5 py-5 sm:px-6 lg:grid-cols-2" aria-busy="true">
          <div v-for="n in 4" :key="n" class="h-44 animate-pulse rounded-lg bg-gray-100" />
        </div>

        <form v-else id="form-pv" class="grid lg:h-full lg:grid-cols-2 lg:divide-x lg:divide-gray-200" novalidate @submit.prevent="enregistrer" @dragover.prevent="survol = true" @dragleave="survol = false" @drop.prevent="deposerFichier">
          <!-- Les deux tableaux de la fiche -->
          <div class="flex flex-col divide-y divide-gray-200">
            <section :class="section" class="lg:flex-1" aria-labelledby="pv-titre-1">
              <h3 id="pv-titre-1" :class="titre"><span :class="numero" aria-hidden="true">1</span>{{ libelles.tableau_rapport }}</h3>
              <ChoixAvis v-model="formulaire.avis_rapport" nom="avis-rapport" :libelle="libelles.critere_rapport" :erreur="erreurs.avis_rapport" />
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
                <Textarea id="pv-remarques-rapport" v-model="formulaire.remarques_rapport" rows="2" maxlength="3000" :class="zoneTexte" class="min-h-20 lg:min-h-14" />
              </ChampFormulaire>
            </section>

            <section :class="section" class="lg:flex-[0.7]" aria-labelledby="pv-titre-2">
              <h3 id="pv-titre-2" :class="titre"><span :class="numero" aria-hidden="true">2</span>{{ libelles.tableau_document }}</h3>
              <ChoixAvis v-model="formulaire.avis_document" nom="avis-document" libelle="Avis" :erreur="erreurs.avis_document" />
              <div class="grid gap-4 sm:grid-cols-[8.5rem_minmax(0,1fr)] lg:min-h-0 lg:flex-1">
                <ChampFormulaire libelle="Formations suivies" pour="pv-formations" :erreur="erreurs.formations_suivies" class="gap-1.5!">
                  <Input id="pv-formations" v-model="formulaire.formations_suivies" type="number" min="0" max="50" inputmode="numeric" :class="nombreChamp" :aria-invalid="!!erreurs.formations_suivies" @wheel="lacher" />
                </ChampFormulaire>
                <ChampFormulaire libelle="Remarques réservées à l'École doctorale" pour="pv-remarques-ecole" :erreur="erreurs.remarques_ecole" :class="extensible">
                  <Textarea id="pv-remarques-ecole" v-model="formulaire.remarques_ecole" rows="2" maxlength="3000" placeholder="Jamais vues par le doctorant" :class="zoneTexte" class="min-h-20 lg:min-h-14" />
                </ChampFormulaire>
              </div>
            </section>
          </div>

          <!-- Avis du comité et fiche signée -->
          <div class="flex flex-col divide-y divide-gray-200 max-lg:border-t max-lg:border-gray-200">
            <section :class="section" class="lg:flex-1" aria-labelledby="pv-titre-3">
              <h3 id="pv-titre-3" :class="titre"><span :class="numero" aria-hidden="true">3</span>Avis du comité de suivi</h3>
              <ChoixAvis v-model="formulaire.avis_comite" nom="avis-comite" libelle="Avis du comité" requis :erreur="erreurs.avis_comite" />
              <ChampFormulaire libelle="Remarques et recommandations générales" pour="pv-remarques-generales" :erreur="erreurs.remarques_generales" :class="extensible" class="lg:flex-[1.6]">
                <Textarea id="pv-remarques-generales" v-model="formulaire.remarques_generales" rows="4" maxlength="3000" :class="zoneTexte" class="min-h-28 lg:min-h-18" />
              </ChampFormulaire>
              <ChampFormulaire libelle="Observation" pour="pv-observation" :erreur="erreurs.observation_comite" :class="extensible" class="lg:flex-1">
                <Textarea id="pv-observation" v-model="formulaire.observation_comite" rows="2" maxlength="3000" placeholder="Par exemple : D3, dérogation 6 mois" :class="zoneTexte" class="min-h-20 lg:min-h-14" />
              </ChampFormulaire>
              <div class="grid items-end gap-x-4 gap-y-3 sm:grid-cols-2">
                <ChoixUnique v-model="formulaire.admis" nom="admis" libelle="Admis" :options="ADMIS" :erreur="erreurs.admis" />
                <label v-if="concerneDerogation" class="flex min-h-11 cursor-pointer items-center justify-between gap-3 rounded-lg border border-gray-300 px-3 py-1.5 text-sm font-medium leading-tight text-slate-700 lg:min-h-10" for="pv-derogation">
                  Demande de dérogation à déposer
                  <Switch id="pv-derogation" v-model="formulaire.derogation_a_deposer" />
                </label>
                <p v-else class="text-xs leading-snug text-slate-500 sm:pb-1">« Oui » inscrit un D1 ou un D2 au niveau supérieur l'année suivante, avec les frais obligatoires.</p>
              </div>
            </section>

            <section class="flex flex-none flex-wrap items-center gap-x-4 gap-y-2 px-5 py-4 sm:px-6 lg:py-3 lg:[@media(max-height:42rem)]:py-2!" aria-labelledby="pv-titre-4">
              <h3 id="pv-titre-4" :class="titre"><span :class="numero" aria-hidden="true">4</span>Fiche signée</h3>
              <div v-if="fichier" class="flex h-10 min-w-0 flex-1 items-center gap-2 rounded-lg border border-leaf-600 bg-leaf-50 ps-3 pe-1 text-sm" title="Jointe en cliquant sur « Enregistrer »">
                <FileCheck2 class="size-4 flex-none text-leaf-600" aria-hidden="true" />
                <span class="min-w-0 flex-1 truncate font-medium text-slate-800">{{ fichier.name }} <span class="font-normal text-slate-500">({{ formaterTaille(fichier.size) }})</span></span>
                <Button type="button" variant="ghost" size="icon-sm" class="text-slate-500 hover:text-destructive" aria-label="Ne pas joindre ce fichier" title="Ne pas joindre" @click="fichier = null"><X /></Button>
              </div>
              <div v-else-if="pv?.fiche_signee" class="flex h-10 min-w-0 flex-1 items-center gap-0.5 rounded-lg border border-gray-300 ps-3 pe-1 text-sm">
                <FileCheck2 class="me-1.5 size-4 flex-none text-brand-700" aria-hidden="true" />
                <span class="min-w-0 flex-1 truncate font-medium text-slate-800">{{ pv.fiche_signee.nom }} <span class="font-normal text-slate-500">({{ formaterTaille(pv.fiche_signee.taille) }})</span></span>
                <Button variant="ghost" size="icon-sm" class="text-slate-500 hover:text-brand-700" as-child>
                  <a :href="pv.fiche_signee.url" target="_blank" rel="noopener" aria-label="Ouvrir la fiche signée" title="Ouvrir"><ExternalLink /></a>
                </Button>
                <Button type="button" variant="ghost" size="icon-sm" class="text-slate-500 hover:text-brand-700" aria-label="Remplacer la fiche signée" title="Remplacer" :disabled="occupe" @click="champFichier?.click()"><FileUp /></Button>
                <Button type="button" variant="ghost" size="icon-sm" class="text-slate-500 hover:text-destructive" aria-label="Retirer la fiche signée" title="Retirer" :disabled="occupe" @click="retirerFichier"><Trash2 /></Button>
              </div>
              <button
                v-else
                type="button"
                class="flex h-10 min-w-0 flex-1 items-center gap-2.5 rounded-lg border border-dashed px-3 text-start text-sm outline-none transition-colors focus-visible:ring-2 focus-visible:ring-brand-500"
                :class="survol ? 'border-brand-600 bg-brand-50' : erreurs.fichier ? 'border-destructive hover:bg-gray-50' : 'border-gray-400 hover:border-brand-500 hover:bg-gray-50'"
                @click="champFichier?.click()"
              >
                <FileUp class="size-4 flex-none text-slate-500" aria-hidden="true" />
                <span class="truncate"><span class="font-medium text-slate-800">Joindre le scan</span> <span class="text-xs text-slate-500">PDF, JPG ou PNG, 10 Mo au plus</span></span>
              </button>
              <input ref="champFichier" type="file" accept=".pdf,.jpg,.jpeg,.png" class="hidden" @change="choisirFichier">
              <p v-if="erreurs.fichier" data-erreur class="w-full text-sm text-destructive">{{ erreurs.fichier }}</p>
            </section>
          </div>
        </form>
      </div>

      <DialogFooter class="flex-none flex-row flex-wrap items-center justify-end gap-2 border-t border-gray-200 px-5 pb-[calc(0.75rem+var(--bas-securise,0px))] pt-3 sm:px-6">
        <template v-if="confirmerFermeture">
          <p class="me-auto text-sm font-medium text-slate-800 max-sm:w-full" role="alert">Votre saisie n'est pas enregistrée.</p>
          <Button variant="outline" class="text-destructive hover:text-destructive max-sm:flex-1" @click="ouvert = false">Fermer sans enregistrer</Button>
          <Button class="max-sm:flex-1" @click="confirmerFermeture = false">Continuer</Button>
        </template>
        <template v-else>
          <Button variant="outline" class="h-10 max-sm:flex-1" :disabled="occupe" @click="fermer">Annuler</Button>
          <Button type="submit" form="form-pv" class="h-10 px-6 max-sm:flex-1" :disabled="occupe || chargement"><Loader2 v-if="occupe" class="animate-spin" /> Enregistrer</Button>
        </template>
      </DialogFooter>
    </DialogContent>
  </Dialog>
</template>
