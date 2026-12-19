<script setup lang="ts">
import { Archive, ArchiveRestore, ArrowDown, ArrowUp, Download, ExternalLink, EyeOff, FileUp, FolderOpen, Loader2, MoreHorizontal, Pencil, Plus, Search, Trash2 } from '@lucide/vue'
import { toast } from 'vue-sonner'
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from '@/components/ui/alert-dialog'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu'
import { Input } from '@/components/ui/input'
import { Skeleton } from '@/components/ui/skeleton'
import { Switch } from '@/components/ui/switch'
import { Textarea } from '@/components/ui/textarea'
import type { DocumentEcole } from '~/types'

/**
 * Menu « Documents » de l'administration : fichiers de l'École (charte de thèse, formulaires, pièces d'un niveau). Un doctorant ne voit
 * que les documents pour tous et ceux de son niveau ; « Visible » : affiché dans leur menu Documents. « Archiver » range un document qui
 * ne sert plus dans l'onglet « Archives » de leur menu, où il reste lisible.
 * La fiche d'inscription n'est pas un fichier déposé : elle se remplit seule (page « Fiches d'inscription »).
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
type Pour = 'tous' | 'commun' | 'D1' | 'D2' | 'D3' | 'archives'
const ONGLETS: ReadonlyArray<{ valeur: Pour, libelle: string }> = [
  { valeur: 'tous', libelle: 'En cours' },
  { valeur: 'commun', libelle: 'Pour tous les doctorants' },
  { valeur: 'D1', libelle: 'Nouveaux doctorants (D1)' },
  { valeur: 'D2', libelle: 'D2' },
  { valeur: 'D3', libelle: 'D3' },
  { valeur: 'archives', libelle: 'Archivés' },
]

const pour = computed<Pour>({
  get: () => ONGLETS.some(o => o.valeur === route.query.pour) ? route.query.pour as Pour : 'tous',
  set: valeur => router.replace({ query: { ...route.query, pour: valeur === 'tous' ? undefined : valeur } }),
})
function correspond(d: DocumentEcole, filtre: Pour): boolean {
  if (filtre === 'archives') return !!d.archive_le
  return !d.archive_le && (filtre === 'tous' || (filtre === 'commun' ? !d.niveaux.length : d.niveaux.includes(filtre)))
}
const recherche = ref('')
const affiches = computed(() => documents.value.filter(d => correspond(d, pour.value) && contientMots([d.titre, d.description, d.nom_original], recherche.value)))
const compteurs = computed(() => Object.fromEntries(ONGLETS.map(o => [o.valeur, documents.value.filter(d => correspond(d, o.valeur)).length])))
const extension = (d: DocumentEcole) => {
  const fin = d.nom_original.includes('.') ? d.nom_original.split('.').pop()!.toUpperCase() : ''
  return ['DOC', 'DOCX'].includes(fin) ? 'Word' : fin
}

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
  prendre(champ.files?.[0])
  champ.value = ''
}

/* Fichier choisi ou déposé sur la zone */
const survol = ref(false)
function deposer(evenement: DragEvent) {
  survol.value = false
  prendre(evenement.dataTransfer?.files[0])
}
function prendre(choisi?: File) {
  if (!choisi) return
  fichier.value = choisi
  erreurs.value.fichier = ''
  if (!formulaire.titre) formulaire.titre = choisi.name.replace(/\.[^.]+$/, '').replace(/[_-]+/g, ' ').trim()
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
    /* Un document ajouté est en cours : le montrer */
    if (!modification && pour.value === 'archives') pour.value = 'tous'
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

/** Range un document qui ne sert plus, ou le remet en cours ; « Annuler » revient en arrière. */
async function archiver(document: DocumentEcole, archive: boolean) {
  try {
    await api(`/api/documents-ecole/${document.id}`, { method: 'PUT', body: { archive } })
    toast.success(archive ? 'Document archivé.' : 'Document remis en cours.', { action: { label: 'Annuler', onClick: () => archiver(document, !archive) } })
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
  <div class="@container/page">
    <EnTetePage icone="documents" titre="Documents de l'École" description="Charte de thèse, formulaires et pièces par niveau : chaque doctorant voit ceux de son niveau.">
      <template #actions><Button @click="ouvrirAjout"><Plus /> Ajouter un document</Button></template>
    </EnTetePage>

    <section class="carte-app overflow-hidden" aria-label="Documents">
      <OngletsCompteurs v-model="pour" :options="ONGLETS" :compteurs="data ? compteurs : undefined" libelle="Pour qui" />
      <div class="border-b border-gray-200 p-4">
        <div class="relative @2xl/page:max-w-sm">
          <Search class="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" aria-hidden="true" />
          <Input v-model="recherche" type="search" placeholder="Titre ou nom du fichier" class="pl-9" aria-label="Rechercher un document" />
        </div>
      </div>

      <div v-if="status === 'pending' && !data" aria-busy="true" class="divide-y divide-gray-200">
        <div v-for="n in 3" :key="n" class="flex items-center gap-4 px-4 py-4"><Skeleton class="h-12 w-10 rounded" /><div class="grid flex-1 gap-2"><Skeleton class="h-4 w-56 max-w-full" /><Skeleton class="h-3 w-32" /></div><Skeleton class="h-6 w-20" /></div>
      </div>

      <template v-else-if="affiches.length">
        <div class="document-colonnes bandeau-app @max-4xl/page:hidden!" aria-hidden="true"><span>Document</span><span>Pour qui</span><span>Visible des doctorants</span><span /></div>
        <ul class="divide-y divide-gray-200">
          <li v-for="(d, index) in affiches" :key="d.id" class="document-colonnes py-3.5">
            <div class="flex min-w-0 items-center gap-3.5">
              <AppFichier :nom="d.nom_original" :type="d.type_mime" :pale="!d.visible_doctorants || !!d.archive_le" />
              <div class="min-w-0">
                <button type="button" class="text-left text-[0.95rem] font-medium leading-snug text-slate-800 hover:text-brand-700 hover:underline" @click="ouvrirModification(d)">{{ d.titre }}</button>
                <p v-if="d.description" class="mt-0.5 text-[0.85rem] leading-snug text-slate-600">{{ d.description }}</p>
                <p class="mt-0.5 text-[0.8rem] text-slate-500">{{ extension(d) }}, {{ formaterTaille(d.taille) }}<template v-if="d.archive_le">, archivé le {{ formaterDate(d.archive_le) }}</template><template v-else-if="d.ajoute_le">, ajouté le {{ formaterDate(d.ajoute_le) }}</template></p>
              </div>
            </div>
            <div class="flex flex-wrap gap-1.5">
              <span v-for="n in d.niveaux.length ? d.niveaux : ['Tous les doctorants']" :key="n" class="rounded-full px-2.5 py-0.5 text-xs font-medium" :class="d.niveaux.length ? 'bg-brand-50 text-brand-800' : 'bg-gray-100 text-slate-600'">{{ n }}</span>
            </div>
            <label class="flex items-center gap-2.5 text-sm text-slate-600">
              <Switch :model-value="d.visible_doctorants" :aria-label="`Montrer ${d.titre} aux doctorants`" @update:model-value="v => modifier(d, { visible_doctorants: v })" />
              <span v-if="d.visible_doctorants">Visible</span><span v-else class="inline-flex items-center gap-1 text-slate-500"><EyeOff class="size-4" aria-hidden="true" /> Caché</span>
            </label>
            <div class="flex items-center gap-1.5 @4xl/page:justify-end">
              <Button variant="outline" size="sm" class="bg-white" as-child>
                <a v-if="d.affichable" :href="`${d.url}?afficher=1`" target="_blank" rel="noopener" :aria-label="`Ouvrir ${d.titre}`"><ExternalLink /> Ouvrir</a>
                <a v-else :href="d.url" :aria-label="`Télécharger ${d.titre}`"><Download /> Télécharger</a>
              </Button>
              <DropdownMenu>
                <DropdownMenuTrigger as-child><Button variant="ghost" size="icon-sm" :aria-label="`Actions pour ${d.titre}`"><MoreHorizontal /></Button></DropdownMenuTrigger>
                <DropdownMenuContent align="end" class="w-52">
                  <DropdownMenuItem @select="ouvrirModification(d)"><Pencil /> Modifier ou remplacer</DropdownMenuItem>
                  <DropdownMenuItem v-if="d.affichable" as-child><a :href="d.url"><Download /> Télécharger</a></DropdownMenuItem>
                  <DropdownMenuItem :disabled="index === 0" @select="deplacer(index, -1)"><ArrowUp /> Monter</DropdownMenuItem>
                  <DropdownMenuItem :disabled="index === affiches.length - 1" @select="deplacer(index, 1)"><ArrowDown /> Descendre</DropdownMenuItem>
                  <DropdownMenuItem v-if="d.archive_le" @select="archiver(d, false)"><ArchiveRestore /> Remettre en cours</DropdownMenuItem>
                  <DropdownMenuItem v-else @select="archiver(d, true)"><Archive /> Archiver</DropdownMenuItem>
                  <DropdownMenuSeparator />
                  <DropdownMenuItem class="text-destructive" @select="demanderSuppression(d)"><Trash2 /> Supprimer</DropdownMenuItem>
                </DropdownMenuContent>
              </DropdownMenu>
            </div>
          </li>
        </ul>
      </template>

      <div v-else-if="data" class="p-6">
        <EtatVide :icone="FolderOpen" :titre="recherche ? 'Aucun document trouvé' : pour === 'archives' ? 'Aucun document archivé' : 'Aucun document'" :texte="recherche ? 'Essayez un autre mot, ou regardez dans les autres onglets.' : pour === 'archives' ? 'Archivez un document qui ne sert plus : les doctorants le retrouvent dans leurs archives.' : 'Ajoutez la charte de thèse, un formulaire...'" class="border-none" />
      </div>
    </section>

    <Dialog v-model:open="fenetre">
      <DialogContent class="gap-4 sm:max-w-lg">
        <DialogHeader>
          <DialogTitle>{{ enCours ? 'Modifier le document' : 'Ajouter un document' }}</DialogTitle>
          <DialogDescription>PDF, Word ou image, 10 Mo au plus.</DialogDescription>
        </DialogHeader>
        <form id="form-document-ecole" class="grid gap-4" @submit.prevent="enregistrer">
          <div class="grid gap-1.5">
            <span class="text-sm font-medium">Fichier</span>
            <input ref="champFichier" type="file" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png" class="sr-only" tabindex="-1" @change="choisirFichier">
            <button
              type="button"
              class="flex items-center gap-3.5 rounded-lg border border-dashed px-4 py-3.5 text-left outline-none transition-colors hover:border-brand-500 focus-visible:ring-2 focus-visible:ring-brand-500"
              :class="survol ? 'border-brand-600 bg-brand-50' : 'border-gray-300'"
              @click="champFichier?.click()"
              @dragover.prevent="survol = true"
              @dragleave="survol = false"
              @drop.prevent="deposer"
            >
              <AppFichier v-if="fichier || enCours" :nom="fichier?.name ?? enCours?.nom_original" />
              <FileUp v-else class="size-7 flex-none text-slate-400" :stroke-width="1.6" aria-hidden="true" />
              <span class="min-w-0 flex-1">
                <span class="block truncate text-sm font-medium text-slate-800">{{ fichier?.name ?? enCours?.nom_original ?? 'Choisir un fichier' }}</span>
                <span class="block text-xs text-slate-500">{{ fichier || enCours ? 'Toucher pour le remplacer' : 'ou le déposer ici' }}</span>
              </span>
            </button>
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
          <AlertDialogDescription>Le fichier est effacé : les doctorants ne le verront plus. Pour le garder à leur disposition, archivez-le.</AlertDialogDescription>
        </AlertDialogHeader>
        <AlertDialogFooter>
          <AlertDialogCancel>Annuler</AlertDialogCancel>
          <AlertDialogAction class="bg-destructive text-white hover:bg-destructive/90" @click="supprimer">Supprimer</AlertDialogAction>
        </AlertDialogFooter>
      </AlertDialogContent>
    </AlertDialog>
  </div>
</template>

<style scoped>
.document-colonnes {
  display: grid;
  gap: 0.75rem;
  padding-inline: 1rem;
}

/* Même seuil que « @4xl/page » : en colonnes */
@container page (min-width: 56rem) {
  .document-colonnes {
    grid-template-columns: minmax(0, 1fr) 12rem 11rem 11rem;
    align-items: center;
    gap: 1.25rem;
  }
}
</style>
