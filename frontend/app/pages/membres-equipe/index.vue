<script setup lang="ts">
import { Contact, Download, FileDown, FileSpreadsheet, FileText, Mail, MoreHorizontal, Pencil, Phone, Plus, Search, Trash2, Upload, X } from '@lucide/vue'
import { useDebounceFn } from '@vueuse/core'
import { toast } from 'vue-sonner'
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from '@/components/ui/alert-dialog'
import { Button } from '@/components/ui/button'
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu'
import { Input } from '@/components/ui/input'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import type { MembreEquipe, Pagine } from '~/types'

/**
 * Membres d'équipe : répertoire des responsables, encadrants, membres et personnes extérieures,
 * réutilisé pour les fiches des équipes, les modérateurs et les jurys des séances.
 */
definePageMeta({ roles: ['super_admin'] })
useHead({ title: "Membres d'équipe" })

const route = useRoute()
const router = useRouter()
const api = useApi()
const { equipes } = useReferentiels()

/* Les filtres vivent dans l'adresse : le retour arrière et l'export gardent la liste. */
const filtres = computed(() => ({
  recherche: (route.query.recherche as string) || '',
  equipe: (route.query.equipe as string) || 'toutes',
  fonction: (route.query.fonction as string) || 'toutes',
  page: Number(route.query.page) || 1,
}))
const parametresApi = computed(() => ({
  recherche: filtres.value.recherche || undefined,
  equipe: filtres.value.equipe !== 'toutes' ? filtres.value.equipe : undefined,
  fonction: filtres.value.fonction !== 'toutes' ? filtres.value.fonction : undefined,
}))

const { data, status, refresh } = useAsyncData(
  'membres-equipe',
  () => api<Pagine<MembreEquipe>>('/api/membres-equipe', { query: { ...parametresApi.value, page: filtres.value.page } }),
  { lazy: true, watch: [() => route.query] },
)
const membres = computed(() => data.value?.data ?? [])

function filtrer(valeurs: Record<string, string | number | undefined>) {
  const query: Record<string, unknown> = { ...route.query, page: undefined, ...valeurs }
  const nettoyee = Object.fromEntries(Object.entries(query).filter(([, valeur]) => ![undefined, '', 'toutes'].includes(valeur as string)))
  router.replace({ query: nettoyee as Record<string, string> })
}
const recherche = ref(filtres.value.recherche)
watch(recherche, useDebounceFn((terme: string) => filtrer({ recherche: terme.trim() || undefined }), 350))
const filtresActifs = computed(() => Object.keys(route.query).some(cle => cle !== 'page'))
const effacer = () => {
  recherche.value = ''
  router.replace({ query: {} })
}

function exporter(format: 'xlsx' | 'csv') {
  const query = new URLSearchParams()
  for (const [cle, valeur] of Object.entries(parametresApi.value)) {
    if (valeur !== undefined) query.append(cle, String(valeur))
  }
  window.location.href = `/telechargements/membres-equipe.${format}?${query.toString()}`
  toast.success('Export en cours de téléchargement.')
}

/* Ajout, modification, import */
const dialogue = ref(false)
const modifie = ref<MembreEquipe | null>(null)
const importOuvert = ref(false)
function ouvrir(membre: MembreEquipe | null = null) {
  modifie.value = membre
  dialogue.value = true
}

/* Suppression confirmée (refusée par l'API si la personne est programmée dans une séance) */
const aSupprimer = ref<MembreEquipe | null>(null)
const confirmation = ref(false)
function demanderSuppression(membre: MembreEquipe) {
  aSupprimer.value = membre
  confirmation.value = true
}
async function supprimer() {
  const cible = aSupprimer.value
  if (!cible) return
  try {
    await api(`/api/membres-equipe/${cible.id}`, { method: 'DELETE' })
    toast.success('Membre d\'équipe supprimé.')
    await refresh()
  }
  catch (e) {
    toast.error(messageErreur(e))
  }
  finally {
    confirmation.value = false
  }
}

const description = computed(() => {
  if (!data.value) return 'Chargement de la liste...'
  const total = data.value.meta.total
  return `${total} personne${total > 1 ? 's' : ''}${filtresActifs.value ? ' correspondant aux filtres' : ''}. Réutilisables comme modérateurs ou membres du jury.`
})
const th = 'border-y border-gray-300 px-2 py-2.5 text-start text-sm font-normal text-slate-400 first:ps-6 last:pe-6'
const td = 'border-b border-gray-200 px-2 py-3.5 align-top first:ps-6 last:pe-6'
</script>

<template>
  <div>
    <EnTetePage titre="Membres d'équipe" :description="description">
      <template #actions>
        <DropdownMenu>
          <DropdownMenuTrigger as-child>
            <Button variant="outline" class="bg-white"><Download /> Exporter</Button>
          </DropdownMenuTrigger>
          <DropdownMenuContent align="end" class="w-64">
            <DropdownMenuItem @select="exporter('xlsx')"><FileSpreadsheet /> {{ filtresActifs ? `La liste filtrée (${data?.meta.total ?? 0})` : 'Toute la liste' }} en Excel</DropdownMenuItem>
            <DropdownMenuItem @select="exporter('csv')"><FileDown /> {{ filtresActifs ? 'La liste filtrée' : 'Toute la liste' }} en CSV</DropdownMenuItem>
            <DropdownMenuSeparator />
            <DropdownMenuLabel class="text-xs font-normal text-slate-400">Pour importer</DropdownMenuLabel>
            <DropdownMenuItem as-child>
              <a href="/telechargements/modele-import-membres-equipe.csv"><FileText /> Modèle de fichier à remplir</a>
            </DropdownMenuItem>
          </DropdownMenuContent>
        </DropdownMenu>
        <Button variant="outline" class="bg-white" @click="importOuvert = true"><Upload /> Importer</Button>
        <Button @click="ouvrir()"><Plus /> Ajouter</Button>
      </template>
    </EnTetePage>

    <div class="-mx-3 border-y border-gray-300 bg-white sm:mx-0 sm:rounded-md sm:border-x">
      <!-- Recherche et filtres -->
      <div class="flex flex-col gap-3 p-4 sm:p-5 lg:flex-row lg:items-center">
        <div class="relative flex-1 lg:max-w-sm">
          <Search class="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" />
          <Input v-model="recherche" type="search" placeholder="Nom, e-mail ou spécialité" class="pl-9" aria-label="Rechercher un membre d'équipe" />
        </div>
        <div class="grid grid-cols-2 gap-2 sm:flex sm:flex-wrap lg:ms-auto">
          <Select :model-value="filtres.equipe" @update:model-value="valeur => filtrer({ equipe: String(valeur) })">
            <SelectTrigger class="w-full sm:w-48" aria-label="Équipe d'accueil"><SelectValue /></SelectTrigger>
            <SelectContent>
              <SelectItem value="toutes">Toutes les équipes</SelectItem>
              <SelectItem value="sans">Personnes extérieures</SelectItem>
              <SelectItem v-for="equipe in equipes" :key="equipe.id" :value="String(equipe.id)">{{ equipe.sigle }}</SelectItem>
            </SelectContent>
          </Select>
          <Select :model-value="filtres.fonction" @update:model-value="valeur => filtrer({ fonction: String(valeur) })">
            <SelectTrigger class="w-full sm:w-44" aria-label="Fonction"><SelectValue /></SelectTrigger>
            <SelectContent>
              <SelectItem value="toutes">Toutes fonctions</SelectItem>
              <SelectItem value="responsable">Responsables</SelectItem>
              <SelectItem value="encadrant">Encadrants</SelectItem>
              <SelectItem value="membre">Membres</SelectItem>
            </SelectContent>
          </Select>
          <Button v-if="filtresActifs" variant="ghost" class="text-slate-500" @click="effacer"><X /> Effacer</Button>
        </div>
      </div>

      <SqueletteListe v-if="!data && status === 'pending'" class="mx-4 mb-4 sm:mx-5" />
      <EtatVide
        v-else-if="data && !membres.length"
        :icone="Contact"
        :titre="filtresActifs ? 'Aucun membre d\'équipe trouvé' : 'Aucun membre d\'équipe'"
        :texte="filtresActifs ? 'Modifiez la recherche ou les filtres.' : 'Ajoutez les responsables, encadrants et membres, ou importez-les depuis un fichier.'"
        class="pb-8"
      />
      <template v-else-if="data">
        <!-- Cartes sur mobile -->
        <ul class="divide-y border-t md:hidden" :class="status === 'pending' ? 'opacity-60' : ''">
          <li v-for="m in membres" :key="m.id" class="flex items-start gap-3 px-4 py-3">
            <div class="min-w-0 flex-1">
              <p class="font-semibold text-slate-700">{{ m.nom_avec_titre }}</p>
              <p class="text-sm text-slate-500">{{ m.fonction_libelle }}, {{ m.equipe?.sigle ?? 'extérieur' }}</p>
              <p v-if="m.email" class="truncate text-sm text-slate-400">{{ m.email }}</p>
            </div>
            <DropdownMenu>
              <DropdownMenuTrigger as-child>
                <Button variant="ghost" size="icon" :aria-label="`Actions pour ${m.nom_avec_titre}`"><MoreHorizontal /></Button>
              </DropdownMenuTrigger>
              <DropdownMenuContent align="end">
                <DropdownMenuItem @select="ouvrir(m)"><Pencil /> Modifier</DropdownMenuItem>
                <DropdownMenuItem class="text-destructive" @select="demanderSuppression(m)"><Trash2 /> Supprimer</DropdownMenuItem>
              </DropdownMenuContent>
            </DropdownMenu>
          </li>
        </ul>

        <!-- Tableau à partir de md -->
        <table class="hidden w-full border-collapse md:table" :class="status === 'pending' ? 'opacity-60' : ''">
          <thead>
            <tr>
              <th :class="th">Nom</th>
              <th :class="th">Fonction</th>
              <th :class="th">Équipe</th>
              <th :class="th" class="hidden lg:table-cell">Contact</th>
              <th :class="th" class="hidden xl:table-cell">Séances</th>
              <th :class="th" class="text-end"><span class="sr-only">Actions</span></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="m in membres" :key="m.id" class="hover:bg-gray-50/60">
              <td :class="td">
                <p class="font-semibold text-slate-700">{{ m.nom_avec_titre }}</p>
                <p class="text-sm text-slate-400">{{ [m.specialite, m.etablissement].filter(Boolean).join(', ') }}</p>
              </td>
              <td :class="td" class="text-sm text-slate-600">{{ m.fonction_libelle }}</td>
              <td :class="td" class="text-sm">
                <span v-if="m.equipe" class="rounded bg-brand-50 px-1.5 py-0.5 text-xs font-bold text-brand-800">{{ m.equipe.sigle }}</span>
                <span v-else class="text-slate-400">Extérieur</span>
              </td>
              <td :class="td" class="hidden text-sm lg:table-cell">
                <p v-if="m.email" class="flex items-center gap-1.5 text-slate-600"><Mail class="size-3.5 text-slate-400" />{{ m.email }}</p>
                <p v-if="m.telephone" class="flex items-center gap-1.5 text-slate-500"><Phone class="size-3.5 text-slate-400" />{{ m.telephone }}</p>
                <p v-if="!m.email" class="text-xs text-sun-700">Sans e-mail : pas de convocation possible.</p>
              </td>
              <td :class="td" class="hidden text-sm tabular-nums text-slate-500 xl:table-cell">{{ m.passages_count ? `${m.passages_count} passage${m.passages_count > 1 ? 's' : ''}` : '' }}</td>
              <td :class="td" class="text-end">
                <DropdownMenu>
                  <DropdownMenuTrigger as-child>
                    <Button variant="ghost" size="icon" :aria-label="`Actions pour ${m.nom_avec_titre}`"><MoreHorizontal /></Button>
                  </DropdownMenuTrigger>
                  <DropdownMenuContent align="end">
                    <DropdownMenuItem @select="ouvrir(m)"><Pencil /> Modifier</DropdownMenuItem>
                    <DropdownMenuItem class="text-destructive" @select="demanderSuppression(m)"><Trash2 /> Supprimer</DropdownMenuItem>
                  </DropdownMenuContent>
                </DropdownMenu>
              </td>
            </tr>
          </tbody>
        </table>
      </template>
    </div>
    <PaginationSimple v-if="data" :meta="data.meta" @page="numero => router.replace({ query: { ...route.query, page: String(numero) } })" />

    <DialogueMembreEquipe v-model:open="dialogue" :membre="modifie" @enregistre="refresh()" />
    <DialogueImportMembres v-model:open="importOuvert" @importe="refresh()" />

    <AlertDialog v-model:open="confirmation">
      <AlertDialogContent>
        <AlertDialogHeader>
          <AlertDialogTitle>Supprimer ce membre d'équipe ?</AlertDialogTitle>
          <AlertDialogDescription>{{ aSupprimer?.nom_avec_titre }}. Impossible tant que la personne est programmée dans une séance.</AlertDialogDescription>
        </AlertDialogHeader>
        <AlertDialogFooter>
          <AlertDialogCancel>Annuler</AlertDialogCancel>
          <AlertDialogAction class="bg-destructive text-white hover:bg-destructive/90" @click="supprimer">Supprimer</AlertDialogAction>
        </AlertDialogFooter>
      </AlertDialogContent>
    </AlertDialog>
  </div>
</template>
