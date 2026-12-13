<script setup lang="ts">
import { CopyPlus, Eye, FilePen, Loader2, Mail, MoreHorizontal, Paperclip, Pencil, PenLine, Search, Send, Trash2, X } from '@lucide/vue'
import { useDebounceFn } from '@vueuse/core'
import { toast } from 'vue-sonner'
import { AlertDialog, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from '@/components/ui/alert-dialog'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu'
import { Input } from '@/components/ui/input'
import { Skeleton } from '@/components/ui/skeleton'
import type { Diffusion, Pagine, Ressource } from '~/types'

/*
 * E-mails de l'École : ceux qui sont partis (avec le suivi des envois) et les brouillons.
 * Cases à cocher pour supprimer plusieurs e-mails ; chaque ligne peut être ouverte, réutilisée ou supprimée.
 */
definePageMeta({ roles: ['super_admin'] })
useHead({ title: 'E-mails et SMS' })

const route = useRoute()
const router = useRouter()
const api = useApi()

const ONGLETS = [
  { valeur: 'envoyes', libelle: 'Envoyés', icone: Send },
  { valeur: 'brouillons', libelle: 'Brouillons', icone: FilePen },
]
const onglet = computed({ get: () => (route.query.onglet as string) || 'envoyes', set: v => changer({ onglet: v }) })
const page = computed(() => Number(route.query.page) || 1)
const terme = computed(() => (route.query.recherche as string) || '')
const recherche = ref(terme.value)
watch(recherche, useDebounceFn((valeur: string) => changer({ recherche: valeur.trim() }), 350))

const { data, status, refresh } = useDonnees('diffusions', () => api<Pagine<Diffusion> & { compteurs: Record<string, number> }>('/api/diffusions', {
  query: { onglet: onglet.value, page: page.value, recherche: terme.value || undefined },
}), { watch: [() => route.query] })
const onglets = computed(() => ONGLETS.map(o => ({ ...o, libelle: data.value ? `${o.libelle} (${data.value.compteurs[o.valeur] ?? 0})` : o.libelle })))
const diffusions = computed(() => data.value?.data ?? [])

function changer(valeurs: Record<string, string | number | undefined>) {
  const query = Object.fromEntries(Object.entries({ ...route.query, page: undefined, ...valeurs })
    .filter(([cle, v]) => v !== undefined && v !== '' && !(cle === 'onglet' && v === 'envoyes'))
    .map(([k, v]) => [k, String(v)]))
  router.replace({ query })
}

const lien = (d: Diffusion) => d.statut === 'brouillon' ? `/messages/ecrire?brouillon=${d.id}` : `/messages/${d.id}`
const filtres = (d: Diffusion) => [d.equipe, d.niveau === 'derogation' ? 'dérogation' : d.niveau].filter(Boolean).join(', ')

/* Sélection : propre à l'onglet et à la page affichés */
const selection = ref<number[]>([])
watch(() => route.query, () => { selection.value = [] })
const pageCochee = computed(() => diffusions.value.length > 0 && diffusions.value.every(d => selection.value.includes(d.id)))
const etatEntete = computed<boolean | 'indeterminate'>(() => pageCochee.value ? true : diffusions.value.some(d => selection.value.includes(d.id)) ? 'indeterminate' : false)
function basculer(ids: number[], coche: boolean | 'indeterminate') {
  selection.value = coche === true ? [...new Set([...selection.value, ...ids])] : selection.value.filter(id => !ids.includes(id))
}

/* Suppression d'un ou plusieurs e-mails, confirmée */
const aSupprimer = ref<number[]>([])
const suppression = ref(false)
const occupe = ref(false)
const envoyesASupprimer = computed(() => diffusions.value.filter(d => aSupprimer.value.includes(d.id) && d.statut === 'envoyee').length)
function demanderSuppression(ids: number[]) {
  aSupprimer.value = ids
  suppression.value = true
}
async function supprimer() {
  occupe.value = true
  try {
    const { message } = await api<{ message: string }>('/api/diffusions/supprimer', { method: 'POST', body: { ids: aSupprimer.value } })
    toast.success(message)
    selection.value = selection.value.filter(id => !aSupprimer.value.includes(id))
    suppression.value = false
    refresh()
  }
  catch (e) {
    toast.error(messageErreur(e))
  }
  finally {
    occupe.value = false
  }
}

/* Réutiliser : un nouveau brouillon reprend l'e-mail et ses pièces jointes */
async function reutiliser(d: Diffusion) {
  try {
    const { data: copie } = await api<Ressource<Diffusion>>(`/api/diffusions/${d.id}/dupliquer`, { method: 'POST' })
    toast.success('Copie enregistrée en brouillon.')
    await navigateTo(`/messages/ecrire?brouillon=${copie.id}`)
  }
  catch (e) {
    toast.error(messageErreur(e))
  }
}
</script>

<template>
  <div class="@container/page">
    <EnTetePage icone="messages" titre="E-mails et SMS" description="Informations de l'École aux doctorants et aux membres des équipes d'accueil.">
      <template #actions>
        <Button as-child><NuxtLink to="/messages/ecrire"><PenLine /> Écrire un message</NuxtLink></Button>
      </template>
    </EnTetePage>

    <AppSegments v-model="onglet" :options="onglets" libelle="Messages" class="sans-barre mb-5 overflow-x-auto overflow-y-hidden" />

    <div class="carte-app overflow-hidden" :class="status === 'pending' && data ? 'opacity-60' : ''">
      <!-- Recherche, remplacée par les actions quand des e-mails sont cochés -->
      <div class="flex min-h-[4.5rem] flex-wrap items-center gap-3 border-b border-gray-200 p-4">
        <template v-if="selection.length">
          <p class="text-sm font-semibold text-slate-700" aria-live="polite">{{ selection.length }} sélectionné{{ selection.length > 1 ? 's' : '' }}</p>
          <Button size="sm" variant="outline" class="bg-white text-destructive hover:text-destructive" @click="demanderSuppression(selection)"><Trash2 /> Supprimer</Button>
          <Button size="sm" variant="ghost" class="text-slate-500" @click="selection = []"><X /> Désélectionner</Button>
        </template>
        <div v-else class="relative w-full @2xl/page:max-w-sm">
          <Search class="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" aria-hidden="true" />
          <Input v-model="recherche" type="search" placeholder="Objet ou texte du SMS" class="pl-9" aria-label="Rechercher un e-mail" />
        </div>
      </div>

      <template v-if="diffusions.length">
        <div class="bandeau-app flex items-center gap-3 px-4">
          <Checkbox :model-value="etatEntete" aria-label="Tout sélectionner sur cette page" @update:model-value="coche => basculer(diffusions.map(d => d.id), coche)" />
          <span class="@3xl/page:grid @3xl/page:flex-1 @3xl/page:grid-cols-[minmax(0,1fr)_14rem_9rem] @3xl/page:gap-6">
            <span>Message</span>
            <span class="max-@3xl/page:hidden">Destinataires</span>
            <span class="max-@3xl/page:hidden text-end">{{ onglet === 'brouillons' ? 'Modifié' : 'Envoi' }}</span>
          </span>
          <span class="w-8 flex-none" aria-hidden="true" />
        </div>
        <ul class="divide-y divide-gray-200">
          <li v-for="d in diffusions" :key="d.id" class="bord-gauche flex items-start gap-3 px-4 py-4 transition-colors" :class="[d.suivi?.echecs ? 'etat-alerte' : '', selection.includes(d.id) ? 'bg-brand-50/60' : 'hover:bg-gray-50']">
            <Checkbox class="mt-0.5" :model-value="selection.includes(d.id)" :aria-label="`Sélectionner ${d.objet || 'cet e-mail'}`" @update:model-value="coche => basculer([d.id], coche)" />
            <NuxtLink :to="lien(d)" class="grid min-w-0 flex-1 gap-2 @3xl/page:grid-cols-[minmax(0,1fr)_14rem_9rem] @3xl/page:items-center @3xl/page:gap-6">
              <div class="min-w-0">
                <p class="flex items-center gap-2 text-[0.95rem] font-medium leading-snug text-slate-800">
                  <span class="truncate">{{ d.objet || (d.canal === 'sms' ? 'SMS' : 'Sans objet') }}</span>
                  <Paperclip v-if="d.pieces?.length" class="size-3.5 flex-none text-slate-400" :aria-label="`${d.pieces.length} pièce(s) jointe(s)`" />
                </p>
                <p v-if="d.extrait" class="mt-0.5 truncate text-[0.85rem] text-slate-500">{{ d.extrait }}</p>
                <p class="mt-1.5 flex flex-wrap gap-1.5">
                  <span class="rounded-full bg-brand-50 px-2 py-0.5 text-xs font-medium text-brand-800">{{ d.sujet_libelle }}</span>
                  <span v-if="d.canal !== 'email'" class="rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-slate-600">{{ d.canal_libelle }}</span>
                </p>
              </div>
              <div class="text-[0.85rem] text-slate-600">
                <p class="font-medium text-slate-700">{{ d.cible_libelle }}</p>
                <p v-if="filtres(d)" class="text-slate-500">{{ filtres(d) }}</p>
              </div>
              <div class="text-[0.85rem] @3xl/page:text-end">
                <template v-if="d.statut === 'envoyee' && d.suivi">
                  <p class="text-slate-700"><span class="font-medium tabular-nums">{{ d.suivi.envoyes }}</span> / {{ d.suivi.envois }} envoyés</p>
                  <p v-if="d.suivi.echecs" class="text-destructive">{{ d.suivi.echecs }} échec{{ d.suivi.echecs > 1 ? 's' : '' }}</p>
                  <p class="text-slate-500">{{ formaterDate(d.envoyee_le) }}</p>
                </template>
                <p v-else class="text-slate-500">{{ formaterDelai(d.modifiee_le ?? '') }}</p>
              </div>
            </NuxtLink>
            <DropdownMenu>
              <DropdownMenuTrigger as-child>
                <Button variant="ghost" size="icon-sm" class="flex-none text-slate-400" :aria-label="`Actions pour ${d.objet || 'cet e-mail'}`"><MoreHorizontal /></Button>
              </DropdownMenuTrigger>
              <DropdownMenuContent align="end">
                <DropdownMenuItem as-child>
                  <NuxtLink :to="lien(d)"><component :is="d.statut === 'brouillon' ? Pencil : Eye" /> {{ d.statut === 'brouillon' ? 'Continuer' : 'Voir le suivi' }}</NuxtLink>
                </DropdownMenuItem>
                <DropdownMenuItem @select="reutiliser(d)"><CopyPlus /> Réutiliser</DropdownMenuItem>
                <DropdownMenuSeparator />
                <DropdownMenuItem class="text-destructive" @select="demanderSuppression([d.id])"><Trash2 /> Supprimer</DropdownMenuItem>
              </DropdownMenuContent>
            </DropdownMenu>
          </li>
        </ul>
      </template>

      <div v-else-if="data" class="p-6">
        <EtatVide
          :icone="Mail"
          :titre="terme ? 'Aucun e-mail trouvé' : onglet === 'brouillons' ? 'Aucun brouillon' : 'Aucun e-mail envoyé'"
          :texte="terme ? 'Essayez un autre mot de l\'objet.' : 'Écrivez aux doctorants, aux membres des équipes, ou aux deux.'"
          class="border-none"
        />
        <div v-if="!terme" class="-mt-6 flex justify-center pb-4">
          <Button as-child><NuxtLink to="/messages/ecrire"><PenLine /> Écrire un message</NuxtLink></Button>
        </div>
      </div>

      <div v-else aria-busy="true">
        <div v-for="n in 4" :key="n" class="flex items-center gap-4 border-b border-gray-200 px-4 py-5 last:border-b-0">
          <Skeleton class="size-4 rounded" />
          <div class="grid flex-1 gap-2"><Skeleton class="h-4 w-64 max-w-full" /><Skeleton class="h-3 w-80 max-w-full" /></div>
          <Skeleton class="hidden h-8 w-28 sm:block" />
        </div>
      </div>
    </div>

    <PaginationSimple v-if="data" :meta="data.meta" @page="p => changer({ page: p })" />

    <AlertDialog :open="suppression" @update:open="o => { if (!o && !occupe) suppression = false }">
      <AlertDialogContent>
        <AlertDialogHeader>
          <AlertDialogTitle>Supprimer {{ aSupprimer.length > 1 ? `ces ${aSupprimer.length} e-mails` : 'cet e-mail' }} ?</AlertDialogTitle>
          <AlertDialogDescription>
            Le texte, les pièces jointes<template v-if="envoyesASupprimer"> et le suivi des envois</template> sont effacés.
            <template v-if="envoyesASupprimer">Les personnes qui ont reçu l'e-mail le gardent dans leur messagerie.</template>
          </AlertDialogDescription>
        </AlertDialogHeader>
        <AlertDialogFooter>
          <AlertDialogCancel :disabled="occupe">Annuler</AlertDialogCancel>
          <Button class="bg-destructive text-white hover:bg-destructive/90" :disabled="occupe" @click="supprimer"><Loader2 v-if="occupe" class="animate-spin" /><Trash2 v-else /> Supprimer</Button>
        </AlertDialogFooter>
      </AlertDialogContent>
    </AlertDialog>
  </div>
</template>
