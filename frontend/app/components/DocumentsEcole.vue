<script setup lang="ts">
import { ArrowDown, ArrowUp, Download, ExternalLink, FileText, FileUp, Loader2, Plus, Trash2 } from '@lucide/vue'
import { toast } from 'vue-sonner'
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from '@/components/ui/alert-dialog'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Switch } from '@/components/ui/switch'
import { Textarea } from '@/components/ui/textarea'
import type { DocumentEcole } from '~/types'

/**
 * Documents de l'École (Paramètres) : charte de thèse, fiche d'inscription, formulaires.
 * « Admission » : cité dans l'e-mail d'admission (sans pièce jointe). « Visible » : téléchargeable dans le menu Documents des doctorants et des membres d'équipe.
 */
const api = useApi()
const { data, status, refresh } = useAsyncData('documents-ecole', () => api<{ data: DocumentEcole[] }>('/api/documents-ecole'), { lazy: true })
const documents = computed(() => data.value?.data ?? [])

/* Ajout */
const ajout = ref(false)
const occupe = ref(false)
const formulaire = reactive({ titre: '', description: '', joindre_admission: true, visible_doctorants: true })
const fichier = ref<File | null>(null)
const champFichier = ref<HTMLInputElement | null>(null)
const erreurs = ref<Record<string, string>>({})

function ouvrirAjout() {
  Object.assign(formulaire, { titre: '', description: '', joindre_admission: true, visible_doctorants: true })
  fichier.value = null
  erreurs.value = {}
  ajout.value = true
}

function choisirFichier(evenement: Event) {
  const champ = evenement.target as HTMLInputElement
  fichier.value = champ.files?.[0] ?? null
  champ.value = ''
  if (fichier.value && !formulaire.titre) formulaire.titre = fichier.value.name.replace(/\.[^.]+$/, '').replace(/[_-]+/g, ' ').trim()
}

async function ajouter() {
  const donnees = new FormData()
  donnees.append('titre', formulaire.titre)
  if (formulaire.description.trim()) donnees.append('description', formulaire.description.trim())
  donnees.append('joindre_admission', formulaire.joindre_admission ? '1' : '0')
  donnees.append('visible_doctorants', formulaire.visible_doctorants ? '1' : '0')
  donnees.append('ordre', String(documents.value.length))
  if (fichier.value) donnees.append('fichier', fichier.value)
  occupe.value = true
  erreurs.value = {}
  try {
    await api('/api/documents-ecole', { method: 'POST', body: donnees })
    toast.success('Document ajouté.')
    ajout.value = false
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

async function deplacer(index: number, sens: -1 | 1) {
  const liste = [...documents.value]
  const cible = index + sens
  if (cible < 0 || cible >= liste.length) return
  ;[liste[index], liste[cible]] = [liste[cible]!, liste[index]!]
  await Promise.all(liste.map((d, i) => d.ordre === i ? null : api(`/api/documents-ecole/${d.id}`, { method: 'PUT', body: { ordre: i } })))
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
          Charte de thèse, fiche d'inscription, formulaires. Les documents visibles se téléchargent dans le menu Documents des doctorants et des membres d'équipe ; ceux cochés « admission » sont cités dans l'e-mail d'admission.
        </p>
      </div>
      <Button @click="ouvrirAjout"><Plus /> Ajouter un document</Button>
    </div>

    <ul v-if="documents.length" class="divide-y">
      <li v-for="(d, index) in documents" :key="d.id" class="flex flex-col gap-3 px-4 py-3.5 sm:px-5 lg:flex-row lg:items-center">
        <div class="flex min-w-0 flex-1 items-start gap-3">
          <FileText class="mt-0.5 size-5 flex-none text-slate-400" />
          <div class="min-w-0">
            <p class="font-medium text-slate-800">{{ d.titre }}</p>
            <p class="truncate text-xs text-slate-500">{{ d.nom_original }} · {{ formaterTaille(d.taille) }}</p>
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
            <Button variant="ghost" size="icon-sm" class="text-slate-400" :disabled="index === documents.length - 1" aria-label="Descendre" title="Descendre" @click="deplacer(index, 1)"><ArrowDown /></Button>
            <Button v-if="d.affichable" variant="ghost" size="icon-sm" class="text-slate-400 hover:text-brand-700" as-child>
              <a :href="`${d.url}?afficher=1`" target="_blank" rel="noopener" :aria-label="`Ouvrir ${d.titre}`" title="Ouvrir"><ExternalLink /></a>
            </Button>
            <Button variant="ghost" size="icon-sm" class="text-slate-400 hover:text-brand-700" as-child>
              <a :href="d.url" :aria-label="`Télécharger ${d.titre}`" title="Télécharger"><Download /></a>
            </Button>
            <Button variant="ghost" size="icon-sm" class="text-slate-400 hover:text-destructive" :aria-label="`Supprimer ${d.titre}`" title="Supprimer" @click="demanderSuppression(d)"><Trash2 /></Button>
          </div>
        </div>
      </li>
    </ul>
    <p v-else-if="status !== 'pending'" class="px-4 py-10 text-center text-sm text-slate-400 sm:px-5">Aucun document. Ajoutez la charte de thèse, la fiche d'inscription...</p>
    <div v-else class="divide-y">
      <div v-for="n in 3" :key="n" class="flex gap-3 px-4 py-4 sm:px-5">
        <div class="size-5 animate-pulse rounded bg-gray-200" />
        <div class="grid flex-1 gap-2"><div class="h-4 w-48 animate-pulse rounded bg-gray-200" /><div class="h-3 w-32 animate-pulse rounded bg-gray-100" /></div>
      </div>
    </div>

    <Dialog v-model:open="ajout">
      <DialogContent class="gap-4 sm:max-w-lg">
        <DialogHeader>
          <DialogTitle>Ajouter un document</DialogTitle>
          <DialogDescription>PDF, Word ou image, 10 Mo au plus.</DialogDescription>
        </DialogHeader>
        <form id="form-document-ecole" class="grid gap-4" @submit.prevent="ajouter">
          <div class="grid gap-1.5">
            <span class="text-sm font-medium">Fichier</span>
            <div class="flex flex-wrap items-center gap-3">
              <input ref="champFichier" type="file" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png" class="sr-only" @change="choisirFichier">
              <Button type="button" variant="outline" size="sm" @click="champFichier?.click()"><FileUp /> {{ fichier ? 'Changer' : 'Choisir le fichier' }}</Button>
              <span v-if="fichier" class="min-w-0 flex-1 truncate text-sm text-slate-600">{{ fichier.name }}</span>
            </div>
            <p v-if="erreurs.fichier" class="text-sm text-destructive">{{ erreurs.fichier }}</p>
          </div>
          <label class="grid gap-1.5 text-sm font-medium">
            Titre
            <Input v-model="formulaire.titre" maxlength="190" placeholder="Ex. : Charte de thèse" />
            <span v-if="erreurs.titre" class="font-normal text-destructive">{{ erreurs.titre }}</span>
          </label>
          <label class="grid gap-1.5 text-sm font-medium">
            Description (facultatif)
            <Textarea v-model="formulaire.description" rows="2" maxlength="1000" placeholder="Ex. : à imprimer en couleur et à lire attentivement" class="font-normal" />
          </label>
          <label class="flex items-center justify-between gap-4 text-sm font-medium">
            Citer dans l'e-mail d'admission
            <Switch v-model="formulaire.joindre_admission" />
          </label>
          <label class="flex items-center justify-between gap-4 text-sm font-medium">
            Visible dans l'espace des doctorants
            <Switch v-model="formulaire.visible_doctorants" />
          </label>
        </form>
        <DialogFooter>
          <Button variant="outline" @click="ajout = false">Annuler</Button>
          <Button type="submit" form="form-document-ecole" :disabled="occupe"><Loader2 v-if="occupe" class="animate-spin" /> Ajouter</Button>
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
