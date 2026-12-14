<script setup lang="ts">
import { BookOpen, ChevronRight, GraduationCap, Network, Pencil, Plus, Search, Trash2, UserRound, UserRoundX, Users, X } from '@lucide/vue'
import { useDebounceFn } from '@vueuse/core'
import { Input } from '@/components/ui/input'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from '@/components/ui/alert-dialog'
import type { Equipe, Ressource } from '~/types'

definePageMeta({ roles: ['super_admin', 'membre_ead'] })
useHead({ title: "Équipes d'accueil" })

const api = useApi()
const { estSuperAdmin } = useAuth()
const { data: equipes, refresh } = useDonnees('equipes', () => api<Ressource<Equipe[]>>('/api/equipes').then(r => r.data))

const dialogue = ref(false)
const modifiee = ref<Equipe | null>(null)
function ouvrir(equipe: Equipe | null = null) {
  modifiee.value = equipe
  dialogue.value = true
}

const aSupprimer = ref<Equipe | null>(null)
const confirmation = ref(false)
function demanderSuppression(equipe: Equipe) {
  aSupprimer.value = equipe
  confirmation.value = true
}
async function supprimer() {
  const equipe = aSupprimer.value
  if (!equipe) return
  try {
    await api(`/api/equipes/${equipe.id}`, { method: 'DELETE' })
    toast.success('Équipe supprimée.')
    clearNuxtData('ref-equipes')
    await refresh()
  }
  catch (e) {
    toast.error(messageErreur(e))
  }
  finally {
    confirmation.value = false
  }
}

const pluriel = (nombre: number | undefined, mot: string) => `${nombre ?? 0} ${mot}${(nombre ?? 0) > 1 ? 's' : ''}`

/* Recherche et onglet dans l'adresse : le retour depuis une fiche garde la liste */
const route = useRoute()
const router = useRouter()
type Onglet = 'toutes' | 'sans_responsable'
const ONGLETS = [
  { valeur: 'toutes', libelle: 'Toutes les équipes', icone: Network },
  { valeur: 'sans_responsable', libelle: 'Sans responsable', icone: UserRoundX },
] as const
const onglet = computed<Onglet>({
  get: () => route.query.onglet === 'sans_responsable' ? 'sans_responsable' : 'toutes',
  set: valeur => router.replace({ query: { ...route.query, onglet: valeur === 'toutes' ? undefined : valeur } }),
})
const recherche = ref((route.query.recherche as string) || '')
watch(recherche, useDebounceFn((terme: string) => router.replace({ query: { ...route.query, recherche: terme.trim() || undefined } }), 250))
const sansAccents = (texte: string) => texte.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase()

const compteurs = computed(() => ({ toutes: equipes.value?.length ?? 0, sans_responsable: equipes.value?.filter(e => !e.responsable).length ?? 0 }))
const liste = computed(() => {
  const terme = sansAccents(((route.query.recherche as string) || '').trim())
  return (equipes.value ?? [])
    .filter(e => onglet.value === 'toutes' || !e.responsable)
    .filter(e => !terme || sansAccents([e.sigle, e.nom, e.domaine, e.responsable?.nom, ...(e.programmes ?? []).map(p => p.nom)].filter(Boolean).join(' ')).includes(terme))
})
const filtresActifs = computed(() => Boolean(route.query.recherche) || onglet.value !== 'toutes')
function effacer() {
  recherche.value = ''
  router.replace({ query: {} })
}
const totaux = computed(() => {
  const e = equipes.value ?? []
  return `${pluriel(e.length, 'équipe')}, ${pluriel(e.reduce((t, x) => t + (x.doctorants_count ?? 0), 0), 'doctorant')}`
})

/* Équipe sans responsable : à traiter par l'administration */
const aDesigner = (equipe: Equipe) => estSuperAdmin.value && !equipe.responsable

/* Colonnes quand la carte est large ; en dessous, chaque équipe devient une fiche */
const COLONNES = '@4xl/liste:grid-cols-[minmax(0,2.4fr)_minmax(0,1.3fr)_minmax(0,0.6fr)_minmax(0,0.6fr)_minmax(0,0.6fr)_auto]'
</script>

<template>
  <div>
    <EnTetePage icone="equipes" titre="Équipes d'accueil" :description="estSuperAdmin ? 'Programmes, responsable, encadrants et membres de chaque équipe. Les sigles sont les mêmes que sur le site de l\'École.' : 'Les équipes dont vous êtes membre.'">
      <template v-if="estSuperAdmin" #actions>
        <Button @click="ouvrir()"><Plus /> Nouvelle équipe</Button>
      </template>
    </EnTetePage>

    <section class="carte-app @container/liste overflow-hidden">
      <OngletsCompteurs v-if="estSuperAdmin" v-model="onglet" :options="ONGLETS" :compteurs="equipes ? compteurs : undefined" :attention="['sans_responsable']" libelle="Équipes" />

      <div class="flex flex-wrap items-center gap-2 border-b border-gray-200 px-4 py-3 sm:px-5">
        <div class="relative min-w-0 flex-1 sm:max-w-xs">
          <Search class="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" aria-hidden="true" />
          <Input v-model="recherche" type="search" placeholder="Sigle, nom, domaine ou programme" class="pl-9" aria-label="Rechercher une équipe" />
        </div>
        <Button v-if="filtresActifs" variant="ghost" class="text-slate-500" @click="effacer"><X /> Effacer</Button>
        <p v-if="equipes" class="ms-auto hidden text-sm text-slate-500 sm:block">{{ totaux }}</p>
      </div>

      <!-- Tableau : une ligne par équipe, en fiche quand la place manque -->
      <template v-if="liste.length">
        <div class="bandeau-app hidden gap-x-5 px-5 @4xl/liste:grid" :class="COLONNES">
          <span>Équipe</span>
          <span>Responsable</span>
          <span>Programmes</span>
          <span>Membres</span>
          <span>Doctorants</span>
          <span class="w-[4.5rem]" />
        </div>
        <ul>
          <li
            v-for="equipe in liste"
            :key="equipe.id"
            class="group relative grid grid-cols-[minmax(0,1fr)_auto] gap-x-3 gap-y-1.5 border-gray-200 px-4 py-3.5 transition-colors not-last:border-b hover:bg-gray-50/70 sm:px-5 @4xl/liste:items-center @4xl/liste:gap-x-5"
            :class="[COLONNES, aDesigner(equipe) ? 'bord-gauche etat-attention' : '']"
          >
            <div class="min-w-0">
              <p class="@4xl/liste:flex @4xl/liste:items-baseline @4xl/liste:gap-2">
                <span class="me-2 inline-block flex-none rounded bg-brand-50 px-1.5 py-0.5 align-[0.1em] text-xs font-bold text-brand-800 @4xl/liste:me-0">{{ equipe.sigle }}</span>
                <NuxtLink :to="`/equipes/${equipe.id}`" class="font-semibold leading-snug text-slate-800 after:absolute after:inset-0 group-hover:text-brand-800">{{ equipe.nom }}</NuxtLink>
              </p>
              <p v-if="equipe.domaine" class="mt-0.5 truncate text-xs text-slate-500">{{ equipe.domaine }}</p>
            </div>
            <p class="col-span-2 flex min-w-0 items-center gap-1.5 text-sm @4xl/liste:col-span-1" :class="equipe.responsable ? 'text-slate-700' : aDesigner(equipe) ? 'font-medium text-sun-800' : 'text-slate-500'">
              <UserRound v-if="equipe.responsable" class="size-4 flex-none text-slate-400 @4xl/liste:hidden" aria-hidden="true" />
              <UserRoundX v-else class="size-4 flex-none" aria-hidden="true" />
              <span class="truncate">{{ equipe.responsable?.nom_avec_titre ?? (estSuperAdmin ? 'Responsable à désigner' : 'Responsable non renseigné') }}</span>
            </p>
            <!-- Fiche : les trois nombres sur une ligne -->
            <p class="col-span-2 flex flex-wrap gap-x-4 gap-y-0.5 text-xs text-slate-500 @4xl/liste:hidden">
              <span class="inline-flex items-center gap-1"><BookOpen class="size-3.5 text-slate-400" aria-hidden="true" />{{ pluriel(equipe.programmes_count, 'programme') }}</span>
              <span class="inline-flex items-center gap-1"><Users class="size-3.5 text-slate-400" aria-hidden="true" />{{ pluriel(equipe.personnes_count, 'membre') }}</span>
              <span class="inline-flex items-center gap-1"><GraduationCap class="size-3.5 text-slate-400" aria-hidden="true" />{{ pluriel(equipe.doctorants_count, 'doctorant') }}</span>
            </p>
            <p class="hidden text-sm tabular-nums text-slate-600 @4xl/liste:block" :title="equipe.programmes?.map(p => p.nom).join('\n')">{{ equipe.programmes_count ?? 0 }}</p>
            <p class="hidden text-sm tabular-nums text-slate-600 @4xl/liste:block">{{ equipe.personnes_count ?? 0 }}</p>
            <p class="hidden text-sm font-semibold tabular-nums text-slate-800 @4xl/liste:block">{{ equipe.doctorants_count ?? 0 }}</p>
            <div class="relative z-10 col-start-2 row-start-1 -me-2 -mt-1 flex w-[4.5rem] items-start justify-end @4xl/liste:col-start-auto @4xl/liste:row-start-auto @4xl/liste:m-0 @4xl/liste:items-center">
              <template v-if="estSuperAdmin">
                <Button variant="ghost" size="icon-sm" class="text-slate-400 hover:text-brand-700" :aria-label="`Modifier ${equipe.sigle}`" title="Modifier" @click="ouvrir(equipe)"><Pencil /></Button>
                <Button v-if="!equipe.doctorants_count" variant="ghost" size="icon-sm" class="text-slate-400 hover:text-destructive" :aria-label="`Supprimer ${equipe.sigle}`" title="Supprimer" @click="demanderSuppression(equipe)"><Trash2 /></Button>
                <ChevronRight v-else class="m-2 size-4 text-slate-300 group-hover:text-brand-600" aria-hidden="true" />
              </template>
              <ChevronRight v-else class="m-2 size-4 text-slate-300 group-hover:text-brand-600" aria-hidden="true" />
            </div>
          </li>
        </ul>
      </template>

      <EtatVide v-else-if="equipes && filtresActifs" :icone="Search" titre="Aucune équipe pour ces filtres" class="rounded-none border-none">
        <Button variant="outline" size="sm" class="mt-1" @click="effacer"><X /> Effacer les filtres</Button>
      </EtatVide>
      <EtatVide v-else-if="equipes" :icone="Network" titre="Aucune équipe" :texte="estSuperAdmin ? 'Créez les équipes d\'accueil avec leur sigle, le même que sur le site de l\'École.' : 'Vous n\'êtes rattaché à aucune équipe pour le moment.'" class="rounded-none border-none">
        <Button v-if="estSuperAdmin" size="sm" class="mt-1" @click="ouvrir()"><Plus /> Nouvelle équipe</Button>
      </EtatVide>
      <div v-else class="divide-y divide-gray-200" aria-busy="true">
        <div v-for="n in 6" :key="n" class="flex items-center gap-3 px-4 py-4 sm:px-5">
          <div class="h-5 w-12 animate-pulse rounded bg-gray-200" />
          <div class="grid flex-1 gap-2">
            <div class="h-4 w-80 max-w-full animate-pulse rounded bg-gray-200" />
            <div class="h-3 w-48 animate-pulse rounded bg-gray-100" />
          </div>
          <div class="hidden h-3 w-40 animate-pulse rounded bg-gray-100 sm:block" />
        </div>
      </div>
    </section>

    <DialogueEquipe v-model:open="dialogue" :equipe="modifiee" @enregistre="refresh()" />

    <AlertDialog v-model:open="confirmation">
      <AlertDialogContent>
        <AlertDialogHeader>
          <AlertDialogTitle>Supprimer {{ aSupprimer?.sigle }} ?</AlertDialogTitle>
          <AlertDialogDescription>Ses programmes et la liste de ses membres seront supprimés aussi. Les comptes des membres restent.</AlertDialogDescription>
        </AlertDialogHeader>
        <AlertDialogFooter>
          <AlertDialogCancel>Annuler</AlertDialogCancel>
          <AlertDialogAction class="bg-destructive text-white hover:bg-destructive/90" @click="supprimer">Supprimer</AlertDialogAction>
        </AlertDialogFooter>
      </AlertDialogContent>
    </AlertDialog>
  </div>
</template>
