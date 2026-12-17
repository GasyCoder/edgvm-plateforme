<script setup lang="ts">
import { ArrowDown, ArrowUp, Download, ExternalLink, FileText, FileUp, Loader2, Pencil, Plus, Trash2 } from '@lucide/vue'
import { toast } from 'vue-sonner'
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from '@/components/ui/alert-dialog'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Switch } from '@/components/ui/switch'
import { Textarea } from '@/components/ui/textarea'
import type { DocumentEcole } from '~/types'

/**
 * Documents de l'École (page Documents de l'administration, et Paramètres) : pièces d'inscription par niveau
 * (D1 pour les nouveaux doctorants, D2, D3), charte de thèse, formulaires.
 * Un doctorant ne voit que les documents pour tous et ceux de son niveau. « Admission » : cité dans l'e-mail d'admission
 * (pour tous ou D1). « Visible » : téléchargeable dans le menu Documents.
 */
const api = useApi()
const route = useRoute()
const router = useRouter()
const { data, status, refresh } = useDonnees('documents-ecole', () => api<{ data: DocumentEcole[] }>('/api/documents-ecole'))
const documents = computed(() => data.value?.data ?? [])

const NIVEAUX = [
  { valeur: 'D1', libelle: 'D1, nouveaux doctorants' },
  { valeur: 'D2', libelle: 'D2' },
  { valeur: 'D3', libelle: 'D3' },
] as const
type Pour = 'tous' | 'commun' | 'D1' | 'D2' | 'D3'
const ONGLETS: ReadonlyArray<{ valeur: Pour, libelle: string }> = [
  { valeur: 'tous', libelle: 'Tous' },
  { valeur: 'commun', libelle: 'Pour tous les doctorants' },
  { valeur: 'D1', libelle: 'Nouveaux doctorants (D1)' },
  { valeur: 'D2', libelle: 'D2' },
  { valeur: 'D3', libelle: 'D3' },
]

const pour = computed<Pour>({
  get: () => ONGLETS.some(o => o.valeur === route.query.pour) ? route.query.pour as Pour : 'tous',
  set: valeur => router.replace({ query: { ...route.query, pour: valeur === 'tous' ? undefined : valeur } }),
})
const correspond = (d: DocumentEcole, filtre: Pour) => filtre === 'tous' || (filtre === 'commun' ? !d.niveaux.length : d.niveaux.includes(filtre))
const affiches = computed(() => documents.value.filter(d => correspond(d, pour.value)))
const compteurs = computed(() => Object.fromEntries(ONGLETS.map(o => [o.valeur, documents.value.filter(d => correspond(d, o.valeur)).length])))
const publicDe = (d: DocumentEcole) => d.niveaux.length ? d.niveaux.map(n => n === 'D1' ? 'D1, nouveaux doctorants' : n).join(' · ') : 'Pour tous'

/* Ajout ou modification, dans la même fenêtre */
const fenetre = ref(false)
const enCours = ref<DocumentEcole | null>(null)
const occupe = ref(false)
const formulaire = reactive({ titre: '', description: '', niveaux: [] as string[], joindre_admission: true, visible_doctorants: true })
const fichier = ref<File | null>(null)
const champFichier = ref<HTMLInputElement | null>(null)
const erreurs = ref<Record<string, string>>({})

function ouvrirAjout() {
  enCours.value = null
  const niveau = ['D1', 'D2', 'D3'].includes(pour.value) ? [pour.value] : []
  Object.assign(formulaire, { titre: '', description: '', niveaux: niveau, joindre_admission: niveau.length === 0 || niveau[0] === 'D1', visible_doctorants: true })
  fichier.value = null
  erreurs.value = {}
  fenetre.value = true
}

function ouvrirModification(document: DocumentEcole) {
  enCours.value = document
  Object.assign(formulaire, { titre: document.titre, description: document.description ?? '', niveaux: [...document.niveaux], joindre_admission: document.joindre_admission, visible_doctorants: document.visible_doctorants })
  fichier.value = null
  erreurs.value = {}
  fenetre.value = true
}

function basculerNiveau(niveau: string, coche: boolean | 'indeterminate') {
  formulaire.niveaux = coche === true
    ? NIVEAUX.map(n => n.valeur).filter(n => n === niveau || formulaire.niveaux.includes(n))
    : formulaire.niveaux.filter(n => n !== niveau)
}

function choisirFichier(evenement: Event) {
  const champ = evenement.target as HTMLInputElement
  fichier.value = champ.files?.[0] ?? null
  champ.value = ''
  if (fichier.value && !formulaire.titre) formulaire.titre = fichier.value.name.replace(/\.[^.]+$/, '').replace(/[_-]+/g, ' ').trim()
}

async function enregistrer() {
  const donnees = new FormData()
  donnees.append('titre', formulaire.titre)
  donnees.append('description', formulaire.description.trim())
  if (formulaire.niveaux.length) formulaire.niveaux.forEach(n => donnees.append('niveaux[]', n))
  else donnees.append('niveaux', '')
  donnees.append('joindre_admission', formulaire.joindre_admission ? '1' : '0')
  donnees.append('visible_doctorants', formulaire.visible_doctorants ? '1' : '0')
  if (fichier.value) donnees.append('fichier', fichier.value)
  const modification = enCours.value
  if (modification) donnees.append('_method', 'PUT')
  else donnees.append('ordre', String(documents.value.length))
  occupe.value = true
  erreurs.value = {}
  try {
    await api(modification ? `/api/documents-ecole/${modification.id}` : '/api/documents-ecole', { method: 'POST', body: donnees })
    toast.success(modification ? 'Document modifié.' : 'Document ajouté.')
    fenetre.value = false
    refresh()
  }
  catch (e) {
    erreurs.value = erreursDeValidation(e)
    if (!Object.keys(erreurs.value).length) toast.error(messageErreur(e))
  }
  finally {
    occupe.value = false
  }
}

/* Cases et ordre, enregistrés aussitôt */
async function modifier(document: DocumentEcole, valeurs: Partial<DocumentEcole>) {
  try {
    await api(`/api/documents-ecole/${document.id}`, { method: 'PUT', body: valeurs })
    refresh()
  }
  catch (e) {
    toast.error(messageErreur(e))
  }
}

/** Échange avec le voisin affiché (l'onglet peut masquer des documents), puis renumérote toute la liste. */
async function deplacer(index: number, sens: -1 | 1) {
  const a = affiches.value[index]
  const b = affiches.value[index + sens]
  if (!a || !b) return
  const liste = [...documents.value]
  const ia = liste.indexOf(a)
  const ib = liste.indexOf(b)
  ;[liste[ia], liste[ib]] = [b, a]
  try {
    await Promise.all(liste.map((d, i) => d.ordre === i ? null : api(`/api/documents-ecole/${d.id}`, { method: 'PUT', body: { ordre: i } })))
  }
  catch (e) {
    toast.error(messageErreur(e))
  }
  refresh()
}

/* Suppression : le document visé reste connu même si la fenêtre se ferme avant la suppression */
const aSupprimer = ref<DocumentEcole | null>(null)
const confirmation = ref(false)
function demanderSuppression(document: DocumentEcole) {
  aSupprimer.value = document
  confirmation.value = true
}
async function supprimer() {
  const document = aSupprimer.value
  if (!document) return
  try {
    await api(`/api/documents-ecole/${document.id}`, { method: 'DELETE' })
    toast.success('Document supprimé.')
    refresh()
  }
  catch (e) {
    toast.error(messageErreur(e))
  }
}
</script>

<template>
  <section class="rounded-md border border-gray-300 bg-white">
    <div class="flex flex-wrap items-start justify-between gap-3 border-b p-4 sm:p-5">
      <div>
        <h2 class="font-bold text-slate-800">Documents de l'École</h2>
        <p class="mt-1 max-w-2xl text-sm text-slate-500">
          Pièces d'inscription par niveau, charte de thèse, formulaires. Un doctorant voit les documents pour tous et ceux de son niveau (et du suivant, une fois admis) dans son menu Documents.
        </p>
      </div>
      <Button @click="ouvrirAjout"><Plus /> Ajouter un document</Button>
    </div>

    <OngletsCompteurs v-model="pour" :options="ONGLETS" :compteurs="compteurs" libelle="Pour qui" />

    <ul v-if="affiches.length" class="divide-y">
      <li v-for="(d, index) in affiches" :key="d.id" class="flex flex-col gap-3 px-4 py-3.5 sm:px-5 lg:flex-row lg:items-center">
        <div class="flex min-w-0 flex-1 items-start gap-3">
          <FileText class="mt-0.5 size-5 flex-none text-slate-400" />
          <div class="min-w-0">
            <button type="button" class="text-left font-medium text-slate-800 hover:text-brand-700 hover:underline" @click="ouvrirModification(d)">{{ d.titre }}</button>
            <p class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-slate-500">
              <span class="rounded-full px-2 py-0.5 font-medium" :class="d.niveaux.length ? 'bg-brand-50 text-brand-800' : 'bg-gray-100 text-slate-600'">{{ publicDe(d) }}</span>
              <span class="min-w-0 truncate">{{ d.nom_original }} · {{ formaterTaille(d.taille) }}</span>
            </p>
            <p v-if="d.description" class="mt-0.5 text-sm text-slate-500">{{ d.description }}</p>
          </div>
        </div>
        <div class="flex flex-wrap items-center gap-x-5 gap-y-2 text-sm">
          <label class="flex items-center gap-2">
            <Switch :model-value="d.joindre_admission" @update:model-value="v => modifier(d, { joindre_admission: v })" />
            Admission
          </label>
          <label class="flex items-center gap-2">
            <Switch :model-value="d.visible_doctorants" @update:model-value="v => modifier(d, { visible_doctorants: v })" />
            Visible
          </label>
          <div class="flex items-center">
            <Button variant="ghost" size="icon-sm" class="text-slate-400" :disabled="index === 0" aria-label="Monter" title="Monter" @click="deplacer(index, -1)"><ArrowUp /></Button>
            <Button variant="ghost" size="icon-sm" class="text-slate-400" :disabled="index === affiches.length - 1" aria-label="Descendre" title="Descendre" @click="deplacer(index, 1)"><ArrowDown /></Button>
            <Button v-if="d.affichable" variant="ghost" size="icon-sm" class="text-slate-400 hover:text-brand-700" as-child>
              <a :href="`${d.url}?afficher=1`" target="_blank" rel="noopener" :aria-label="`Ouvrir ${d.titre}`" title="Ouvrir"><ExternalLink /></a>
            </Button>
            <Button variant="ghost" size="icon-sm" class="text-slate-400 hover:text-brand-700" as-child>
              <a :href="d.url" :aria-label="`Télécharger ${d.titre}`" title="Télécharger"><Download /></a>
            </Button>
            <Button variant="ghost" size="icon-sm" class="text-slate-400 hover:text-brand-700" :aria-label="`Modifier ${d.titre}`" title="Modifier" @click="ouvrirModification(d)"><Pencil /></Button>
            <Button variant="ghost" size="icon-sm" class="text-slate-400 hover:text-destructive" :aria-label="`Supprimer ${d.titre}`" title="Supprimer" @click="demanderSuppression(d)"><Trash2 /></Button>
          </div>
        </div>
      </li>
    </ul>
    <p v-else-if="status !== 'pending' || documents.length" class="px-4 py-10 text-center text-sm text-slate-400 sm:px-5">
      {{ documents.length ? 'Aucun document dans cet onglet.' : 'Aucun document. Ajoutez la charte de thèse, les pièces d\'inscription...' }}
    </p>
    <div v-else class="divide-y">
      <div v-for="n in 3" :key="n" class="flex gap-3 px-4 py-4 sm:px-5">
        <div class="size-5 animate-pulse rounded bg-gray-200" />
        <div class="grid flex-1 gap-2"><div class="h-4 w-48 animate-pulse rounded bg-gray-200" /><div class="h-3 w-32 animate-pulse rounded bg-gray-100" /></div>
      </div>
    </div>

    <Dialog v-model:open="fenetre">
      <DialogContent class="gap-4 sm:max-w-lg">
        <DialogHeader>
          <DialogTitle>{{ enCours ? 'Modifier le document' : 'Ajouter un document' }}</DialogTitle>
          <DialogDescription>PDF, Word ou image, 10 Mo au plus.</DialogDescription>
        </DialogHeader>
        <form id="form-document-ecole" class="grid gap-4" @submit.prevent="enregistrer">
          <div class="grid gap-1.5">
            <span class="text-sm font-medium">Fichier</span>
            <div class="flex flex-wrap items-center gap-3">
              <input ref="champFichier" type="file" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png" class="sr-only" @change="choisirFichier">
              <Button type="button" variant="outline" size="sm" @click="champFichier?.click()"><FileUp /> {{ fichier || enCours ? 'Remplacer' : 'Choisir le fichier' }}</Button>
              <span v-if="fichier || enCours" class="min-w-0 flex-1 truncate text-sm text-slate-600">{{ fichier?.name ?? enCours?.nom_original }}</span>
            </div>
            <p v-if="erreurs.fichier" class="text-sm text-destructive">{{ erreurs.fichier }}</p>
          </div>
          <label class="grid gap-1.5 text-sm font-medium">
            Titre
            <Input v-model="formulaire.titre" maxlength="190" placeholder="Ex. : Pièces à fournir pour l'inscription en D2" />
            <span v-if="erreurs.titre" class="font-normal text-destructive">{{ erreurs.titre }}</span>
          </label>
          <label class="grid gap-1.5 text-sm font-medium">
            Description (facultatif)
            <Textarea v-model="formulaire.description" rows="2" maxlength="1000" placeholder="Ex. : à remplir et à déposer à la scolarité" class="font-normal" />
          </label>
          <fieldset class="grid gap-2">
            <legend class="mb-1.5 text-sm font-medium">Pour qui ?</legend>
            <div class="flex flex-wrap gap-x-5 gap-y-2">
              <label v-for="n in NIVEAUX" :key="n.valeur" class="flex items-center gap-2 text-sm">
                <Checkbox :model-value="formulaire.niveaux.includes(n.valeur)" @update:model-value="v => basculerNiveau(n.valeur, v)" />
                {{ n.libelle }}
              </label>
            </div>
            <p class="text-xs text-slate-500">{{ formulaire.niveaux.length ? 'Seuls les doctorants de ces niveaux le verront.' : 'Aucun niveau coché : pour tous les doctorants.' }}</p>
            <p v-if="erreurs.niveaux || erreurs['niveaux.0']" class="text-sm text-destructive">{{ erreurs.niveaux || erreurs['niveaux.0'] }}</p>
          </fieldset>
          <label class="flex items-center justify-between gap-4 text-sm font-medium">
            Citer dans l'e-mail d'admission
            <Switch v-model="formulaire.joindre_admission" />
          </label>
          <p v-if="formulaire.joindre_admission && formulaire.niveaux.length && !formulaire.niveaux.includes('D1')" class="-mt-3 text-xs text-slate-500">L'e-mail d'admission ne cite que les documents pour tous ou pour D1.</p>
          <label class="flex items-center justify-between gap-4 text-sm font-medium">
            Visible dans l'espace des doctorants
            <Switch v-model="formulaire.visible_doctorants" />
          </label>
        </form>
        <DialogFooter>
          <Button variant="outline" @click="fenetre = false">Annuler</Button>
          <Button type="submit" form="form-document-ecole" :disabled="occupe"><Loader2 v-if="occupe" class="animate-spin" /> {{ enCours ? 'Enregistrer' : 'Ajouter' }}</Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>

    <AlertDialog v-model:open="confirmation">
      <AlertDialogContent>
        <AlertDialogHeader>
          <AlertDialogTitle>Supprimer « {{ aSupprimer?.titre }} » ?</AlertDialogTitle>
          <AlertDialogDescription>Le fichier est effacé : il ne sera plus proposé aux doctorants ni cité dans les e-mails d'admission.</AlertDialogDescription>
        </AlertDialogHeader>
        <AlertDialogFooter>
          <AlertDialogCancel>Annuler</AlertDialogCancel>
          <AlertDialogAction class="bg-destructive text-white hover:bg-destructive/90" @click="supprimer">Supprimer</AlertDialogAction>
        </AlertDialogFooter>
      </AlertDialogContent>
    </AlertDialog>
  </section>
</template>
