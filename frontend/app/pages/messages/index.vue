<script setup lang="ts">
import { FilePen, Mail, Paperclip, PenLine, Search, Send } from '@lucide/vue'
import { useDebounceFn } from '@vueuse/core'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Skeleton } from '@/components/ui/skeleton'
import type { Diffusion, Pagine } from '~/types'

/*
 * E-mails de l'École : ceux qui sont partis (avec le suivi des envois) et les brouillons.
 */
definePageMeta({ roles: ['super_admin'] })
useHead({ title: 'E-mails' })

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

const { data, status } = useDonnees('diffusions', () => api<Pagine<Diffusion> & { compteurs: Record<string, number> }>('/api/diffusions', {
  query: { onglet: onglet.value, page: page.value, recherche: terme.value || undefined },
}), { watch: [() => route.query] })
const onglets = computed(() => ONGLETS.map(o => ({ ...o, libelle: data.value ? `${o.libelle} (${data.value.compteurs[o.valeur] ?? 0})` : o.libelle })))

function changer(valeurs: Record<string, string | number | undefined>) {
  const query = Object.fromEntries(Object.entries({ ...route.query, page: undefined, ...valeurs })
    .filter(([cle, v]) => v !== undefined && v !== '' && !(cle === 'onglet' && v === 'envoyes'))
    .map(([k, v]) => [k, String(v)]))
  router.replace({ query })
}

const lien = (d: Diffusion) => d.statut === 'brouillon' ? `/messages/ecrire?brouillon=${d.id}` : `/messages/${d.id}`
const filtres = (d: Diffusion) => [d.equipe, d.niveau === 'derogation' ? 'dérogation' : d.niveau].filter(Boolean).join(', ')
</script>

<template>
  <div class="@container/page">
    <EnTetePage icone="messages" titre="E-mails" description="Informations de l'École aux doctorants et aux membres des équipes d'accueil.">
      <template #actions>
        <Button as-child><NuxtLink to="/messages/ecrire"><PenLine /> Écrire un e-mail</NuxtLink></Button>
      </template>
    </EnTetePage>

    <AppSegments v-model="onglet" :options="onglets" libelle="E-mails" class="sans-barre mb-5 overflow-x-auto overflow-y-hidden" />

    <div class="carte-app overflow-hidden" :class="status === 'pending' && data ? 'opacity-60' : ''">
      <div class="border-b border-gray-200 p-4">
        <div class="relative @2xl/page:max-w-sm">
          <Search class="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" aria-hidden="true" />
          <Input v-model="recherche" type="search" placeholder="Objet de l'e-mail" class="pl-9" aria-label="Rechercher un e-mail" />
        </div>
      </div>

      <ul v-if="data?.data.length" class="divide-y divide-gray-200">
        <li v-for="d in data.data" :key="d.id" class="bord-gauche" :class="d.suivi?.echecs ? 'etat-alerte' : ''">
          <NuxtLink :to="lien(d)" class="grid gap-2 px-4 py-4 hover:bg-gray-50 @3xl/page:grid-cols-[minmax(0,1fr)_14rem_9rem] @3xl/page:items-center @3xl/page:gap-6">
            <div class="min-w-0">
              <p class="flex items-center gap-2 text-[0.95rem] font-medium leading-snug text-slate-800">
                <span class="truncate">{{ d.objet || 'Sans objet' }}</span>
                <Paperclip v-if="d.pieces?.length" class="size-3.5 flex-none text-slate-400" :aria-label="`${d.pieces.length} pièce(s) jointe(s)`" />
              </p>
              <p v-if="d.extrait" class="mt-0.5 truncate text-[0.85rem] text-slate-500">{{ d.extrait }}</p>
              <p class="mt-1.5 flex flex-wrap gap-1.5">
                <span class="rounded-full bg-brand-50 px-2 py-0.5 text-xs font-medium text-brand-800">{{ d.sujet_libelle }}</span>
              </p>
            </div>
            <div class="text-[0.85rem] text-slate-600">
              <p class="font-medium text-slate-700">{{ d.cible_libelle }}</p>
              <p v-if="filtres(d)" class="text-slate-500">{{ filtres(d) }}</p>
            </div>
            <div class="text-[0.85rem] @3xl/page:text-end">
              <template v-if="d.statut === 'envoyee' && d.suivi">
                <p class="text-slate-700"><span class="font-medium tabular-nums">{{ d.suivi.envoyes }}</span> / {{ d.suivi.total }} envoyés</p>
                <p v-if="d.suivi.echecs" class="text-destructive">{{ d.suivi.echecs }} échec{{ d.suivi.echecs > 1 ? 's' : '' }}</p>
                <p class="text-slate-500">{{ formaterDate(d.envoyee_le) }}</p>
              </template>
              <p v-else class="text-slate-500">Modifié {{ formaterDelai(d.modifiee_le ?? '').toLowerCase() }}</p>
            </div>
          </NuxtLink>
        </li>
      </ul>

      <div v-else-if="data" class="p-6">
        <EtatVide
          :icone="Mail"
          :titre="terme ? 'Aucun e-mail trouvé' : onglet === 'brouillons' ? 'Aucun brouillon' : 'Aucun e-mail envoyé'"
          :texte="terme ? 'Essayez un autre mot de l\'objet.' : 'Écrivez aux doctorants, aux membres des équipes, ou aux deux.'"
          class="border-none"
        />
        <div v-if="!terme" class="-mt-6 flex justify-center pb-4">
          <Button as-child><NuxtLink to="/messages/ecrire"><PenLine /> Écrire un e-mail</NuxtLink></Button>
        </div>
      </div>

      <div v-else aria-busy="true">
        <div v-for="n in 4" :key="n" class="flex items-center gap-4 border-b border-gray-200 px-4 py-5 last:border-b-0">
          <div class="grid flex-1 gap-2"><Skeleton class="h-4 w-64 max-w-full" /><Skeleton class="h-3 w-80 max-w-full" /></div>
          <Skeleton class="hidden h-8 w-28 sm:block" />
        </div>
      </div>
    </div>

    <PaginationSimple v-if="data" :meta="data.meta" @page="p => changer({ page: p })" />
  </div>
</template>
