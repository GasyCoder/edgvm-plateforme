<script setup lang="ts">
import { Search, Wrench, X } from '@lucide/vue'
import { toast } from 'vue-sonner'
import { useDebounceFn } from '@vueuse/core'
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from '@/components/ui/alert-dialog'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import type { Anomalie, Pagine } from '~/types'

/*
 * Anomalies des dossiers : valeurs de tableur, espaces en trop, doublons, écarts d'import...
 * Détectées à chaque saisie, à chaque import et chaque nuit. On les répare, on choisit, on fusionne ou on les ignore.
 */
definePageMeta({ roles: ['super_admin'] })
useHead({ title: 'Anomalies' })

const route = useRoute()
const router = useRouter()
const api = useApi()
const { automatiques, rafraichir } = useAnomalies()

const STATUTS = [
  { valeur: 'a_traiter', libelle: 'À traiter' },
  { valeur: 'reparee', libelle: 'Réparées' },
  { valeur: 'ignoree', libelle: 'Ignorées' },
  { valeur: 'tous', libelle: 'Toutes' },
]

const filtres = computed(() => ({
  statut: (route.query.statut as string) || 'a_traiter',
  type: (route.query.type as string) || 'tous',
  recherche: (route.query.recherche as string) || '',
  page: Number(route.query.page) || 1,
}))
const { data, status, refresh } = useAsyncData('anomalies', () => api<Pagine<Anomalie>>('/api/anomalies', {
  query: {
    statut: filtres.value.statut,
    type: filtres.value.type !== 'tous' ? filtres.value.type : undefined,
    recherche: filtres.value.recherche || undefined,
    page: filtres.value.page,
  },
}), { lazy: true, watch: [() => route.query] })

function filtrer(valeurs: Record<string, string | number | undefined>) {
  const fusion: Record<string, unknown> = { ...route.query, page: undefined, ...valeurs }
  const query = Object.fromEntries(Object.entries(fusion)
    .filter(([cle, v]) => v !== undefined && v !== '' && !(cle === 'type' && v === 'tous') && !(cle === 'statut' && v === 'a_traiter'))
    .map(([k, v]) => [k, String(v)]))
  router.replace({ query })
}

const recherche = ref(filtres.value.recherche)
watch(recherche, useDebounceFn((terme: string) => filtrer({ recherche: terme.trim() || undefined }), 350))

const filtresActifs = computed(() => Object.keys(route.query).some(cle => cle !== 'page'))
function effacer() {
  recherche.value = ''
  router.replace({ query: {} })
}

onMounted(rafraichir)

/* « Tout réparer » : seulement les anomalies réparables sans choix (valeurs de tableur, espaces, type d'inscription) */
const confirmation = ref(false)
const reparation = ref(false)
async function reparerTout() {
  reparation.value = true
  try {
    const reponse = await api<{ data: { reparees: number } }>('/api/anomalies/reparer-tout', { method: 'POST' })
    toast.success(reponse.data.reparees > 1 ? `${reponse.data.reparees} anomalies réparées.` : `${reponse.data.reparees} anomalie réparée.`)
    await Promise.all([refresh(), rafraichir()])
  }
  catch (e) {
    toast.error(messageErreur(e))
  }
  finally {
    reparation.value = false
  }
}
const apresAction = () => refresh()
</script>

<template>
  <div>
    <EnTetePage icone="anomalies" titre="Anomalies" description="Problèmes repérés dans les dossiers, à chaque saisie, à chaque import et chaque nuit.">
      <template #actions>
        <Button v-if="automatiques > 0" :disabled="reparation" @click="confirmation = true">
          <Wrench /> Tout réparer ({{ automatiques }})
        </Button>
      </template>
    </EnTetePage>

    <AlertDialog v-model:open="confirmation">
      <AlertDialogContent>
        <AlertDialogHeader>
          <AlertDialogTitle>Réparer {{ automatiques }} anomalie{{ automatiques > 1 ? 's' : '' }} ?</AlertDialogTitle>
          <AlertDialogDescription>
            Les valeurs d'erreur de tableur (#REF!, #N/A...) sont vidées, les espaces en trop retirés et le type d'inscription corrigé.
            Les doublons et les écarts d'import restent à traiter un par un.
          </AlertDialogDescription>
        </AlertDialogHeader>
        <AlertDialogFooter>
          <AlertDialogCancel>Annuler</AlertDialogCancel>
          <AlertDialogAction @click="reparerTout">Réparer</AlertDialogAction>
        </AlertDialogFooter>
      </AlertDialogContent>
    </AlertDialog>

    <div class="-mx-3 border-y border-gray-300 bg-white sm:mx-0 sm:rounded-md sm:border-x">
      <div class="flex flex-col gap-3 border-b p-4 sm:p-5 lg:flex-row lg:items-center">
        <div class="relative flex-1 lg:max-w-sm">
          <Search class="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" />
          <Input v-model="recherche" type="search" placeholder="Nom, matricule ou valeur" class="pl-9" aria-label="Rechercher une anomalie" />
        </div>
        <div class="grid grid-cols-2 gap-2 sm:flex lg:ms-auto">
          <Select :model-value="filtres.statut" @update:model-value="v => filtrer({ statut: String(v) })">
            <SelectTrigger class="w-full sm:w-40" aria-label="Statut"><SelectValue /></SelectTrigger>
            <SelectContent>
              <SelectItem v-for="s in STATUTS" :key="s.valeur" :value="s.valeur">{{ s.libelle }}</SelectItem>
            </SelectContent>
          </Select>
          <Select :model-value="filtres.type" @update:model-value="v => filtrer({ type: String(v) })">
            <SelectTrigger class="w-full sm:w-56" aria-label="Type d'anomalie"><SelectValue /></SelectTrigger>
            <SelectContent>
              <SelectItem value="tous">Tous les types</SelectItem>
              <SelectItem v-for="t in TYPES_ANOMALIES" :key="t.valeur" :value="t.valeur">{{ t.libelle }}</SelectItem>
            </SelectContent>
          </Select>
          <Button v-if="filtresActifs" variant="ghost" class="text-slate-500" @click="effacer"><X /> Effacer</Button>
        </div>
      </div>

      <div class="px-4 sm:px-6" :class="status === 'pending' && data ? 'opacity-60' : ''">
        <ListeAnomalies v-if="data?.data.length" :anomalies="data.data" @change="apresAction" />
        <p v-else-if="data" class="py-12 text-center text-sm text-slate-400">
          {{ filtres.statut === 'a_traiter' && !filtresActifs ? 'Aucune anomalie à traiter : les dossiers sont en ordre.' : 'Aucune anomalie pour ces filtres.' }}
        </p>
        <div v-else class="divide-y">
          <div v-for="n in 6" :key="n" class="flex flex-col gap-2 py-4">
            <div class="h-4 w-48 animate-pulse rounded bg-gray-200" />
            <div class="h-4 w-full max-w-xl animate-pulse rounded bg-gray-100" />
          </div>
        </div>
      </div>
    </div>

    <PaginationSimple v-if="data" :meta="data.meta" @page="p => filtrer({ page: p })" />
  </div>
</template>
