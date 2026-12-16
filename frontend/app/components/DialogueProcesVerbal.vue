<script setup lang="ts">
import { ExternalLink, FileUp, Loader2, Trash2 } from '@lucide/vue'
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
 * de ses séances passées, ou hors séance) ; le dossier pour modifier un PV existant.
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
  { valeur: 'these', libelle: 'Document de thèse (D2 et suivants)' },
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

watch(ouvert, async (estOuvert) => {
  if (!estOuvert) return
  Object.assign(formulaire, vide())
  erreurs.value = {}
  fichier.value = null
  pv.value = props.procesVerbal ?? null
  seances.value = []
  seanceChoisie.value = HORS_SEANCE
  niveauPropose.value = props.passage?.doctorant.niveau ?? null
  if (pv.value) {
    remplir(pv.value)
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
    if (!Object.keys(erreurs.value).length) toast.error(messageErreur(e))
  }
  finally {
    occupe.value = false
  }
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

function choisirFichier(evenement: Event) {
  fichier.value = (evenement.target as HTMLInputElement).files?.[0] ?? null
  erreurs.value = { ...erreurs.value, fichier: '' }
}
</script>

<template>
  <Dialog v-model:open="ouvert">
    <DialogContent class="max-h-[96dvh] gap-4 overflow-y-auto sm:max-w-6xl">
      <DialogHeader>
        <DialogTitle>PV d'évaluation</DialogTitle>
        <DialogDescription>{{ nomDoctorant }}<template v-if="passage?.doctorant.niveau">, {{ passage.doctorant.niveau }}</template><template v-else-if="pv?.seance">, {{ pv.seance.intitule }}</template>. Recopiez la fiche signée par le comité.</DialogDescription>
      </DialogHeader>

      <div v-if="chargement" class="grid gap-4 lg:grid-cols-2" aria-busy="true">
        <div v-for="n in 4" :key="n" class="h-40 animate-pulse rounded-md bg-gray-100" />
      </div>

      <form v-else id="form-pv" class="grid gap-4" novalidate @submit.prevent="enregistrer">
        <!-- Séance, version de la fiche, date -->
        <div class="grid gap-4 sm:grid-cols-2" :class="depuisDossier ? 'lg:grid-cols-[2fr_1.4fr_1fr]' : 'lg:grid-cols-[1.4fr_1fr]'">
          <ChampFormulaire v-if="depuisDossier" libelle="Séance" pour="pv-seance" :erreur="erreurs.passage_id" class="sm:col-span-2 lg:col-span-1">
            <Select v-model="seanceChoisie">
              <SelectTrigger id="pv-seance" class="w-full"><SelectValue /></SelectTrigger>
              <SelectContent>
                <SelectItem v-for="s in seances" :key="s.id" :value="String(s.id)">{{ s.intitule }}, {{ formaterDate(s.date) }}</SelectItem>
                <SelectItem :value="HORS_SEANCE">Hors séance</SelectItem>
              </SelectContent>
            </Select>
          </ChampFormulaire>
          <ChampFormulaire libelle="Version de la fiche" pour="pv-version" :erreur="erreurs.version">
            <Select v-model="formulaire.version">
              <SelectTrigger id="pv-version" class="w-full"><SelectValue /></SelectTrigger>
              <SelectContent>
                <SelectItem v-for="v in VERSIONS" :key="v.valeur" :value="v.valeur">{{ v.libelle }}</SelectItem>
              </SelectContent>
            </Select>
          </ChampFormulaire>
          <ChampFormulaire libelle="Date de l'évaluation" pour="pv-date" :erreur="erreurs.evalue_le" requis>
            <Input id="pv-date" v-model="formulaire.evalue_le" type="date" />
          </ChampFormulaire>
        </div>

        <div class="grid gap-4 lg:grid-cols-2">
          <!-- Colonne de gauche : les deux tableaux de la fiche -->
          <div class="grid content-start gap-4">
            <section class="grid gap-3 rounded-md border border-gray-300 p-3">
              <h3 class="text-sm font-semibold text-slate-700">{{ libelles.tableau_rapport }}</h3>
              <ChoixAvis v-model="formulaire.avis_rapport" nom="avis-rapport" :libelle="libelles.critere_rapport" :erreur="erreurs.avis_rapport" />
              <div class="grid gap-3 sm:grid-cols-[7.5rem_7.5rem_1fr]">
                <ChampFormulaire libelle="Crédits (/150)" pour="pv-credits" :erreur="erreurs.credits_accordes">
                  <Input id="pv-credits" v-model="formulaire.credits_accordes" type="number" min="0" max="150" inputmode="numeric" />
                </ChampFormulaire>
                <ChampFormulaire libelle="Articles publiés" pour="pv-articles" :erreur="erreurs.articles_publies">
                  <Input id="pv-articles" v-model="formulaire.articles_publies" type="number" min="0" max="50" inputmode="numeric" />
                </ChampFormulaire>
                <ChampFormulaire libelle="Remarques et recommandations" pour="pv-remarques-rapport" :erreur="erreurs.remarques_rapport">
                  <Textarea id="pv-remarques-rapport" v-model="formulaire.remarques_rapport" rows="2" class="min-h-0 resize-y" />
                </ChampFormulaire>
              </div>
            </section>

            <section class="grid gap-3 rounded-md border border-gray-300 p-3">
              <h3 class="text-sm font-semibold text-slate-700">{{ libelles.tableau_document }}</h3>
              <ChoixAvis v-model="formulaire.avis_document" nom="avis-document" libelle="Avis" :erreur="erreurs.avis_document" />
              <div class="grid gap-3 sm:grid-cols-[9rem_1fr]">
                <ChampFormulaire libelle="Formations suivies" pour="pv-formations" :erreur="erreurs.formations_suivies">
                  <Input id="pv-formations" v-model="formulaire.formations_suivies" type="number" min="0" max="50" inputmode="numeric" />
                </ChampFormulaire>
                <ChampFormulaire libelle="Remarques réservées à l'École doctorale" pour="pv-remarques-ecole" :erreur="erreurs.remarques_ecole">
                  <Textarea id="pv-remarques-ecole" v-model="formulaire.remarques_ecole" rows="2" placeholder="Non visibles par le doctorant" class="min-h-0 resize-y" />
                </ChampFormulaire>
              </div>
            </section>
          </div>

          <!-- Colonne de droite : avis du comité et fiche signée -->
          <div class="grid content-start gap-4">
            <section class="grid gap-3 rounded-md border border-brand-200 bg-brand-50/40 p-3">
              <h3 class="text-sm font-semibold text-slate-700">Avis du comité de suivi sur le projet</h3>
              <ChoixAvis v-model="formulaire.avis_comite" nom="avis-comite" libelle="Avis du comité" requis :erreur="erreurs.avis_comite" />
              <ChampFormulaire libelle="Remarques et recommandations générales" pour="pv-remarques-generales" :erreur="erreurs.remarques_generales">
                <Textarea id="pv-remarques-generales" v-model="formulaire.remarques_generales" rows="2" class="min-h-0 resize-y bg-white" />
              </ChampFormulaire>
              <ChampFormulaire libelle="Observation" pour="pv-observation" :erreur="erreurs.observation_comite">
                <Textarea id="pv-observation" v-model="formulaire.observation_comite" rows="2" placeholder="Colonne libre de la fiche, par exemple : D3, dérogation 6 mois" class="min-h-0 resize-y bg-white" />
              </ChampFormulaire>
              <label v-if="concerneDerogation" class="flex items-center justify-between gap-4 text-sm font-medium" for="pv-derogation">
                Demande de dérogation à déposer
                <Switch id="pv-derogation" v-model="formulaire.derogation_a_deposer" />
              </label>
              <fieldset class="grid gap-1.5">
                <div class="flex items-center justify-between gap-4">
                  <legend class="text-sm font-medium">Admis</legend>
                  <div class="grid grid-cols-2 gap-2">
                    <Button
                      v-for="choix in [{ valeur: true, libelle: 'Oui' }, { valeur: false, libelle: 'Non' }]"
                      :key="choix.libelle"
                      type="button"
                      size="sm"
                      class="w-16"
                      :variant="formulaire.admis === choix.valeur ? 'default' : 'outline'"
                      :aria-pressed="formulaire.admis === choix.valeur"
                      @click="formulaire.admis = formulaire.admis === choix.valeur ? null : choix.valeur"
                    >
                      {{ choix.libelle }}
                    </Button>
                  </div>
                </div>
                <p class="text-xs text-muted-foreground">Oui : un D1 ou un D2 est inscrit l'année suivante au niveau supérieur, avec les frais obligatoires.</p>
                <p v-if="erreurs.admis" class="text-sm text-destructive">{{ erreurs.admis }}</p>
              </fieldset>
            </section>

            <section class="grid gap-2 rounded-md border border-gray-300 p-3">
              <h3 class="text-sm font-semibold text-slate-700">Fiche signée (scan)</h3>
              <div v-if="pv?.fiche_signee && !fichier" class="flex items-center gap-3 rounded-md bg-gray-50 px-3 py-1.5 text-sm">
                <span class="min-w-0 flex-1 truncate text-slate-700">{{ pv.fiche_signee.nom }} <span class="text-slate-400">({{ formaterTaille(pv.fiche_signee.taille) }})</span></span>
                <Button variant="ghost" size="icon-sm" class="text-slate-400 hover:text-brand-700" as-child>
                  <a :href="pv.fiche_signee.url" target="_blank" rel="noopener" aria-label="Ouvrir la fiche signée" title="Ouvrir"><ExternalLink /></a>
                </Button>
                <Button type="button" variant="ghost" size="icon-sm" class="text-slate-400 hover:text-destructive" aria-label="Retirer la fiche signée" title="Retirer" :disabled="occupe" @click="retirerFichier"><Trash2 /></Button>
              </div>
              <div class="flex flex-wrap items-center gap-3">
                <input ref="champFichier" type="file" accept=".pdf,.jpg,.jpeg,.png" class="sr-only" @change="choisirFichier">
                <Button type="button" variant="outline" size="sm" @click="champFichier?.click()"><FileUp /> {{ pv?.fiche_signee ? 'Remplacer' : 'Joindre la fiche signée' }}</Button>
                <span v-if="fichier" class="min-w-0 truncate text-sm text-slate-600">{{ fichier.name }}</span>
                <span v-else class="text-xs text-muted-foreground">PDF, JPG ou PNG, 10 Mo au plus.</span>
              </div>
              <p v-if="erreurs.fichier" class="text-sm text-destructive">{{ erreurs.fichier }}</p>
            </section>
          </div>
        </div>
      </form>

      <DialogFooter>
        <Button variant="outline" @click="ouvert = false">Annuler</Button>
        <Button type="submit" form="form-pv" :disabled="occupe || chargement"><Loader2 v-if="occupe" class="animate-spin" /> Enregistrer</Button>
      </DialogFooter>
    </DialogContent>
  </Dialog>
</template>
