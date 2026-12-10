<script setup lang="ts">
import { CheckCheck, FileCheck2, FolderOpen, PackageCheck, X } from '@lucide/vue'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Textarea } from '@/components/ui/textarea'
import type { DemandeDocument, Pagine } from '~/types'

/*
 * Demandes de documents des doctorants : version électronique (délivrer l'acte) ou original papier avec cachet
 * (préparer, prévenir, remettre). Chaque étape prévient le doctorant (cloche et e-mail).
 */
definePageMeta({ roles: ['super_admin'] })
useHead({ title: 'Demandes de documents' })

const route = useRoute()
const router = useRouter()
const api = useApi()
const { rafraichir: rafraichirPastille } = useDemandes()

const ONGLETS = [
  { valeur: 'en_attente', libelle: 'En attente' },
  { valeur: 'pretes', libelle: 'Prêtes à retirer' },
  { valeur: 'traitees', libelle: 'Traitées' },
] as const
const onglet = computed(() => (route.query.onglet as string) || 'en_attente')
const page = computed(() => Number(route.query.page) || 1)

const { data, status, refresh } = useAsyncData('demandes', () => api<Pagine<DemandeDocument> & { compteurs: Record<string, number> }>('/api/demandes-documents', {
  query: { onglet: onglet.value, page: page.value },
}), { lazy: true, watch: [() => route.query] })
onMounted(rafraichirPastille)

function changer(valeurs: Record<string, string | number | undefined>) {
  const query = Object.fromEntries(Object.entries({ ...route.query, page: undefined, ...valeurs })
    .filter(([cle, v]) => v !== undefined && v !== '' && !(cle === 'onglet' && v === 'en_attente'))
    .map(([k, v]) => [k, String(v)]))
  router.replace({ query })
}

const occupe = ref<number | null>(null)
async function action(demande: DemandeDocument, quoi: 'delivrer' | 'prete' | 'remise', message: string) {
  occupe.value = demande.id
  try {
    await api(`/api/demandes-documents/${demande.id}/${quoi}`, { method: 'POST' })
    toast.success(message)
    refresh()
    rafraichirPastille()
  }
  catch (e) {
    const texte = erreursDeValidation(e).demande ?? messageErreur(e)
    toast.error(texte, demande.doctorant && texte.includes('fiche du doctorant')
      ? { action: { label: 'Ouvrir la fiche', onClick: () => navigateTo(`/doctorants/${demande.doctorant!.id}`) } }
      : undefined)
  }
  finally {
    occupe.value = null
  }
}

/* Refus avec motif */
const aRefuser = ref<DemandeDocument | null>(null)
const refus = ref(false)
const motif = ref('')
const erreurMotif = ref('')
function demanderRefus(demande: DemandeDocument) {
  aRefuser.value = demande
  motif.value = ''
  erreurMotif.value = ''
  refus.value = true
}
async function refuser() {
  const demande = aRefuser.value
  if (!demande) return
  try {
    await api(`/api/demandes-documents/${demande.id}/refuser`, { method: 'POST', body: { motif: motif.value } })
    toast.success('Demande refusée, le doctorant est prévenu.')
    refus.value = false
    refresh()
    rafraichirPastille()
  }
  catch (e) {
    erreurMotif.value = erreursDeValidation(e).motif ?? ''
    if (!erreurMotif.value) toast.error(erreursDeValidation(e).demande ?? messageErreur(e))
  }
}
</script>

<template>
  <div>
    <EnTetePage titre="Demandes de documents" description="Attestations demandées par les doctorants, en PDF ou en original papier avec cachet." />

    <div class="mb-4 flex gap-1 overflow-x-auto overflow-y-hidden border-b border-gray-300 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden" role="tablist" aria-label="Demandes">
      <button
        v-for="o in ONGLETS"
        :key="o.valeur"
        type="button"
        role="tab"
        class="flex flex-none items-center gap-2 border-b-2 px-3 py-2.5 text-sm font-medium transition-colors"
        :class="onglet === o.valeur ? 'border-brand-700 text-brand-800' : 'border-transparent text-slate-500 hover:text-slate-800'"
        :aria-selected="onglet === o.valeur"
        @click="changer({ onglet: o.valeur })"
      >
        {{ o.libelle }}
        <span v-if="data?.compteurs" class="rounded-full px-1.5 text-xs tabular-nums" :class="onglet === o.valeur ? 'bg-brand-100 text-brand-800' : 'bg-gray-100 text-slate-500'">{{ data.compteurs[o.valeur] }}</span>
      </button>
    </div>

    <div class="-mx-3 border-y border-gray-300 bg-white sm:mx-0 sm:rounded-md sm:border-x" :class="status === 'pending' && data ? 'opacity-60' : ''">
      <ul v-if="data?.data.length" class="divide-y">
        <li v-for="d in data.data" :key="d.id" class="grid gap-x-6 gap-y-3 px-4 py-4 sm:px-6 lg:grid-cols-[1fr_auto]">
          <div class="min-w-0">
            <p class="flex flex-wrap items-baseline gap-x-2">
              <NuxtLink v-if="d.doctorant" :to="`/doctorants/${d.doctorant.id}`" class="font-semibold text-slate-800 hover:text-brand-700 hover:underline">{{ d.doctorant.nom_complet }}</NuxtLink>
              <span v-if="d.doctorant?.matricule" class="text-xs text-slate-500">{{ d.doctorant.matricule }}</span>
            </p>
            <p class="mt-1 text-sm text-slate-700">
              <span class="font-medium">{{ d.document }}</span> · {{ d.format_libelle }}<template v-if="d.format === 'papier' && d.exemplaires > 1">, {{ d.exemplaires }} exemplaires</template>
            </p>
            <p v-if="d.message" class="mt-1 text-sm text-slate-500">« {{ d.message }} »</p>
            <p class="mt-1.5 flex flex-wrap items-center gap-2 text-xs text-slate-500">
              <span class="rounded px-2 py-0.5 font-semibold" :class="classeStatutDemande(d.statut)">{{ d.statut_libelle }}</span>
              Demandée le {{ formaterDate(d.demandee_le) }}
              <template v-if="d.prete_le"> · prête le {{ formaterDate(d.prete_le) }}</template>
              <template v-if="d.remise_le"> · remise le {{ formaterDate(d.remise_le) }}</template>
              <template v-if="d.statut === 'refusee' && d.motif_refus"> · motif : {{ d.motif_refus }}</template>
            </p>
          </div>
          <div class="flex flex-wrap items-center gap-2 lg:justify-end">
            <Button v-if="d.acte" variant="ghost" size="sm" class="text-slate-500" as-child>
              <a :href="d.acte.pdf_url" target="_blank" rel="noopener">Voir l'acte</a>
            </Button>
            <Button v-if="d.doctorant" variant="ghost" size="icon-sm" class="text-slate-500" as-child>
              <NuxtLink :to="`/doctorants/${d.doctorant.id}`" :aria-label="`Dossier de ${d.doctorant.nom_complet}`" title="Dossier"><FolderOpen /></NuxtLink>
            </Button>
            <Button v-if="d.statut === 'en_attente' && d.format === 'pdf'" size="sm" :disabled="occupe === d.id" @click="action(d, 'delivrer', 'Acte délivré, le doctorant est prévenu.')"><FileCheck2 /> Délivrer</Button>
            <Button v-if="d.statut === 'en_attente' && d.format === 'papier'" size="sm" :disabled="occupe === d.id" @click="action(d, 'prete', 'Le doctorant est prévenu : document à retirer.')"><PackageCheck /> Prête à retirer</Button>
            <Button v-if="d.statut === 'prete'" size="sm" :disabled="occupe === d.id" @click="action(d, 'remise', 'Remise enregistrée.')"><CheckCheck /> Remise</Button>
            <Button v-if="d.statut === 'en_attente' || d.statut === 'prete'" variant="ghost" size="sm" class="text-slate-500 hover:text-destructive" @click="demanderRefus(d)"><X /> Refuser</Button>
          </div>
        </li>
      </ul>
      <p v-else-if="data" class="px-4 py-12 text-center text-sm text-slate-400">
        {{ onglet === 'en_attente' ? 'Aucune demande en attente.' : onglet === 'pretes' ? 'Aucun document à retirer.' : 'Aucune demande traitée pour le moment.' }}
      </p>
      <div v-else class="divide-y">
        <div v-for="n in 4" :key="n" class="grid gap-2 px-4 py-4 sm:px-6">
          <div class="h-4 w-48 animate-pulse rounded bg-gray-200" />
          <div class="h-3 w-72 animate-pulse rounded bg-gray-100" />
        </div>
      </div>
    </div>

    <PaginationSimple v-if="data" :meta="data.meta" @page="p => changer({ page: p })" />

    <Dialog v-model:open="refus">
      <DialogContent class="gap-4 sm:max-w-md">
        <DialogHeader>
          <DialogTitle>Refuser la demande</DialogTitle>
          <DialogDescription>{{ aRefuser?.document }} pour {{ aRefuser?.doctorant?.nom_complet }}. Le doctorant reçoit le motif.</DialogDescription>
        </DialogHeader>
        <form id="form-refus" class="grid gap-1.5" @submit.prevent="refuser">
          <label for="motif-refus" class="text-sm font-medium">Motif</label>
          <Textarea id="motif-refus" v-model="motif" rows="3" maxlength="500" placeholder="Ex. : droits d'inscription 2025-2026 à régler" />
          <p v-if="erreurMotif" class="text-sm text-destructive">{{ erreurMotif }}</p>
        </form>
        <DialogFooter>
          <Button variant="outline" @click="refus = false">Annuler</Button>
          <Button type="submit" form="form-refus" class="bg-destructive text-white hover:bg-destructive/90">Refuser</Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  </div>
</template>
