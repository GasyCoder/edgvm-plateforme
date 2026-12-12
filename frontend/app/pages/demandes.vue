<script setup lang="ts">
import { CheckCheck, FileCheck2, FileText, Inbox, Loader2, PackageCheck, Search, Stamp } from '@lucide/vue'
import { useDebounceFn } from '@vueuse/core'
import { toast } from 'vue-sonner'
import { AlertDialog, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from '@/components/ui/alert-dialog'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Skeleton } from '@/components/ui/skeleton'
import { Textarea } from '@/components/ui/textarea'
import type { DemandeDocument, Pagine, StatutDemande } from '~/types'
import type { Teinte } from '~/components/app/Pastille.vue'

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
  { valeur: 'en_attente', libelle: 'En attente', icone: Inbox },
  { valeur: 'pretes', libelle: 'Prêtes à retirer', icone: PackageCheck },
  { valeur: 'traitees', libelle: 'Traitées', icone: CheckCheck },
]
const onglet = computed({ get: () => (route.query.onglet as string) || 'en_attente', set: v => changer({ onglet: v }) })
const page = computed(() => Number(route.query.page) || 1)
const terme = computed(() => (route.query.recherche as string) || '')
const recherche = ref(terme.value)
watch(recherche, useDebounceFn((valeur: string) => changer({ recherche: valeur.trim() }), 350))
const TEINTES: Record<StatutDemande, Teinte> = { en_attente: 'attention', prete: 'marque', delivree: 'positif', remise: 'positif', refusee: 'alerte', annulee: 'neutre' }

const { data, status, refresh } = useAsyncData('demandes', () => api<Pagine<DemandeDocument> & { compteurs: Record<string, number> }>('/api/demandes-documents', {
  query: { onglet: onglet.value, page: page.value, recherche: terme.value || undefined },
}), { lazy: true, watch: [() => route.query] })
onMounted(rafraichirPastille)
const onglets = computed(() => ONGLETS.map(o => ({ ...o, libelle: data.value ? `${o.libelle} (${data.value.compteurs[o.valeur] ?? 0})` : o.libelle })))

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

/* Délivrer crée un acte numéroté et signé : on le confirme */
const aDelivrer = ref<DemandeDocument | null>(null)
async function delivrer() {
  if (!aDelivrer.value) return
  await action(aDelivrer.value, 'delivrer', 'Acte délivré, le doctorant est prévenu.')
  aDelivrer.value = null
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
  <div class="@container/page">
    <EnTetePage icone="documents" titre="Demandes de documents" description="Attestations demandées par les doctorants, en PDF ou en original papier avec cachet." />

    <AppSegments v-model="onglet" :options="onglets" libelle="Demandes" class="sans-barre mb-5 overflow-x-auto overflow-y-hidden" />

    <div class="carte-app overflow-hidden" :class="status === 'pending' && data ? 'opacity-60' : ''">
      <div class="border-b border-gray-200 p-4">
        <div class="relative @2xl/page:max-w-sm">
          <Search class="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" aria-hidden="true" />
          <Input v-model="recherche" type="search" placeholder="Nom, matricule ou document" class="pl-9" aria-label="Rechercher une demande" />
        </div>
      </div>

      <template v-if="data?.data.length">
        <div class="demande-colonnes bandeau-app @max-4xl/page:hidden!" aria-hidden="true">
          <span>Doctorant</span><span>Document demandé</span><span>Suivi</span><span>{{ onglet === 'traitees' ? 'Acte délivré' : 'À faire' }}</span>
        </div>
        <ul class="divide-y divide-gray-200">
          <li v-for="d in data.data" :key="d.id" class="demande-colonnes bord-gauche py-4" :class="`etat-${TEINTES[d.statut]}`">
            <div class="flex items-start gap-3">
              <AvatarCompte :nom="d.doctorant?.nom_complet ?? ''" class="size-10 text-sm" />
              <div class="min-w-0">
                <NuxtLink v-if="d.doctorant" :to="`/doctorants/${d.doctorant.id}`" class="block text-[0.95rem] font-medium leading-snug text-slate-800 hover:text-brand-700 hover:underline">{{ d.doctorant.nom_complet }}</NuxtLink>
                <p v-if="d.doctorant?.matricule" class="mt-0.5 text-[0.8rem] text-slate-500">{{ d.doctorant.matricule }}</p>
              </div>
            </div>

            <div class="min-w-0">
              <p class="text-[0.95rem] font-medium leading-snug text-slate-800">{{ d.document }}</p>
              <p class="mt-1 flex items-center gap-1.5 text-[0.8rem] text-slate-600">
                <component :is="d.format === 'papier' ? Stamp : FileText" class="size-4 flex-none text-slate-400" aria-hidden="true" />
                {{ d.format_libelle }}<template v-if="d.format === 'papier' && d.exemplaires > 1">, {{ d.exemplaires }} exemplaires</template>
              </p>
              <p v-if="d.message" class="mt-2 border-s-2 border-gray-200 ps-2.5 text-[0.8rem] leading-relaxed text-slate-600">{{ d.message }}</p>
            </div>

            <div class="min-w-0">
              <template v-if="d.statut === 'refusee' || d.statut === 'annulee'">
                <span class="rounded-full px-2.5 py-0.5 text-xs font-medium" :class="classeStatutDemande(d.statut)">{{ d.statut_libelle }}</span>
                <p class="mt-1.5 text-[0.8rem] text-slate-500">Demandée le {{ formaterDate(d.demandee_le) }}</p>
                <p v-if="d.motif_refus" class="mt-0.5 text-[0.8rem] text-destructive">Motif : {{ d.motif_refus }}</p>
              </template>
              <template v-else>
                <EtapesDemande :demande="d" dates />
                <p v-if="d.statut === 'en_attente' && d.demandee_le" class="mt-2 text-[0.8rem] text-slate-500">Reçue : {{ formaterDelai(d.demandee_le).toLowerCase() }}</p>
              </template>
            </div>

            <div class="flex items-center gap-2 @4xl/page:flex-col @4xl/page:items-stretch">
              <Button v-if="d.statut === 'en_attente' && d.format === 'pdf'" size="sm" class="max-sm:flex-1" :disabled="occupe === d.id" @click="aDelivrer = d"><FileCheck2 /> Délivrer le PDF</Button>
              <Button v-if="d.statut === 'en_attente' && d.format === 'papier'" size="sm" class="max-sm:flex-1" :disabled="occupe === d.id" @click="action(d, 'prete', 'Le doctorant est prévenu : document à retirer.')"><PackageCheck /> Prête à retirer</Button>
              <Button v-if="d.statut === 'prete'" size="sm" class="max-sm:flex-1" :disabled="occupe === d.id" @click="action(d, 'remise', 'Remise enregistrée.')"><CheckCheck /> Remise en main propre</Button>
              <Button v-if="d.statut === 'en_attente' || d.statut === 'prete'" variant="outline" size="sm" class="bg-white text-slate-600 hover:text-destructive" :disabled="occupe === d.id" @click="demanderRefus(d)">Refuser</Button>
              <Button v-if="d.acte" variant="outline" size="sm" class="bg-white" as-child><a :href="d.acte.pdf_url" target="_blank" rel="noopener"><FileText /> Voir l'acte</a></Button>
            </div>
          </li>
        </ul>
      </template>

      <div v-else-if="data" class="p-6">
        <EtatVide
          :icone="Inbox"
          :titre="terme ? 'Aucune demande trouvée' : onglet === 'en_attente' ? 'Aucune demande en attente' : onglet === 'pretes' ? 'Aucun document à retirer' : 'Aucune demande traitée'"
          :texte="terme ? 'Essayez un autre nom, ou regardez dans les autres onglets.' : onglet === 'en_attente' ? 'Les nouvelles demandes arrivent ici et dans la cloche.' : undefined"
          class="border-none"
        />
      </div>

      <div v-else aria-busy="true">
        <div v-for="n in 4" :key="n" class="flex items-center gap-4 border-b border-gray-200 px-4 py-5 last:border-b-0">
          <Skeleton class="size-10 rounded-full" />
          <div class="grid flex-1 gap-2"><Skeleton class="h-4 w-48" /><Skeleton class="h-3 w-64 max-w-full" /></div>
          <Skeleton class="hidden h-8 w-36 sm:block" />
        </div>
      </div>
    </div>

    <PaginationSimple v-if="data" :meta="data.meta" @page="p => changer({ page: p })" />

    <AlertDialog :open="!!aDelivrer" @update:open="o => { if (!o && occupe === null) aDelivrer = null }">
      <AlertDialogContent>
        <AlertDialogHeader>
          <AlertDialogTitle>Délivrer ce document ?</AlertDialogTitle>
          <AlertDialogDescription>« {{ aDelivrer?.document }} » pour {{ aDelivrer?.doctorant?.nom_complet }}. L'acte reçoit son numéro et la signature de l'École, et le doctorant est prévenu.</AlertDialogDescription>
        </AlertDialogHeader>
        <AlertDialogFooter>
          <AlertDialogCancel>Annuler</AlertDialogCancel>
          <Button :disabled="occupe !== null" @click="delivrer"><Loader2 v-if="occupe !== null" class="animate-spin" /><FileCheck2 v-else /> Délivrer le PDF</Button>
        </AlertDialogFooter>
      </AlertDialogContent>
    </AlertDialog>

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

<style scoped>
/* Doctorant, document, suivi, actions : quatre colonnes séparées quand la place le permet, empilées sinon */
.demande-colonnes {
  display: grid;
  gap: 0.875rem;
  padding-inline: 1rem;
}

@container page (min-width: 56rem) {
  .demande-colonnes {
    grid-template-columns: minmax(0, 15rem) minmax(0, 1fr) minmax(0, 15rem) 13rem;
    gap: 0;
    padding-inline: 0;
  }

  .demande-colonnes > * {
    border-inline-start: 1px solid var(--color-gray-200);
    padding-inline: 1rem;
  }

  .demande-colonnes > *:first-child {
    border-inline-start: 0;
  }
}
</style>
