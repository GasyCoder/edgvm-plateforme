<script setup lang="ts">
import { CircleCheck, CircleX, FileText, Inbox, Loader2, Paperclip, Search, TriangleAlert } from '@lucide/vue'
import { useDebounceFn } from '@vueuse/core'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Skeleton } from '@/components/ui/skeleton'
import { Textarea } from '@/components/ui/textarea'
import type { DeclarationVersement, Finances, FraisDoctorant, Pagine } from '~/types'

/**
 * Reçus envoyés par les doctorants : la scolarité compare avec la photo, puis valide (le paiement est enregistré)
 * ou refuse avec un motif (le doctorant corrige et renvoie).
 */
const emit = defineEmits<{ change: [] }>()
const api = useApi()
const { route, valeur, filtrer } = useFiltresUrl()
const { rafraichir: rafraichirPastille } = useVersements()

const ONGLETS = [
  { valeur: 'a_verifier', libelle: 'À vérifier', icone: Inbox },
  { valeur: 'valides', libelle: 'Validés', icone: CircleCheck },
  { valeur: 'refuses', libelle: 'Refusés', icone: CircleX },
]
const statut = computed({ get: () => valeur('statut', 'a_verifier').value, set: v => filtrer({ statut: v === 'a_verifier' ? undefined : v }) })
const terme = valeur('recherche')
const recherche = ref(terme.value)
watch(recherche, useDebounceFn((t: string) => filtrer({ recherche: t.trim() || undefined }), 350))

const { data, status, refresh } = useDonnees('versements-declares', () => api<Pagine<DeclarationVersement> & { compteurs: Record<string, number>, doublons: Record<string, string> }>('/api/declarations-versements', {
  query: { statut: statut.value, page: Number(route.query.page) || 1, recherche: terme.value || undefined },
}), { watch: [() => [route.query.statut, route.query.page, route.query.recherche]] })
const onglets = computed(() => ONGLETS.map(o => ({ ...o, libelle: data.value ? `${o.libelle} (${data.value.compteurs[o.valeur] ?? 0})` : o.libelle })))
const apresChangement = () => { refresh(); rafraichirPastille(); emit('change') }
onMounted(rafraichirPastille)

/* Vérifier : la fenêtre d'encaissement, préremplie avec ce que le doctorant a envoyé */
const aValider = ref<{ declaration: DeclarationVersement, frais: FraisDoctorant[] } | null>(null)
const verification = ref(false)
const preparation = ref<number | null>(null)
async function verifier(declaration: DeclarationVersement) {
  preparation.value = declaration.id
  try {
    const finances = await api<{ data: Finances }>(`/api/doctorants/${declaration.doctorant!.id}/finances`)
    aValider.value = { declaration, frais: finances.data.frais }
    verification.value = true
  }
  catch (e) {
    toast.error(messageErreur(e))
  }
  finally {
    preparation.value = null
  }
}

/* Refuser avec un motif */
const MOTIFS = ['Le reçu est illisible.', 'Le montant ne correspond pas au reçu.', 'Le numéro ou la référence ne correspond pas au reçu.', 'Le versement n\'apparaît pas sur le compte de l\'École.']
const aRefuser = ref<DeclarationVersement | null>(null)
const refus = ref(false)
const motif = ref('')
const erreurMotif = ref('')
const envoi = ref(false)
function demanderRefus(declaration: DeclarationVersement) {
  aRefuser.value = declaration
  motif.value = ''
  erreurMotif.value = ''
  refus.value = true
}
async function refuser() {
  if (!aRefuser.value) return
  envoi.value = true
  try {
    await api(`/api/declarations-versements/${aRefuser.value.id}/refuser`, { method: 'POST', body: { motif: motif.value } })
    toast.success('Versement refusé, le doctorant est prévenu.')
    refus.value = false
    apresChangement()
  }
  catch (e) {
    const recues = erreursDeValidation(e)
    erreurMotif.value = recues.motif ?? ''
    if (!erreurMotif.value) toast.error(recues.declaration ?? messageErreur(e))
  }
  finally {
    envoi.value = false
  }
}
</script>

<template>
  <div class="@container/page">
    <AppSegments v-model="statut" :options="onglets" libelle="Reçus envoyés" class="sans-barre mb-4 overflow-x-auto overflow-y-hidden" />

    <div class="carte-app overflow-hidden" :class="status === 'pending' && data ? 'opacity-60' : ''">
      <div class="border-b border-gray-200 p-4">
        <div class="relative @2xl/page:max-w-sm">
          <Search class="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" aria-hidden="true" />
          <Input v-model="recherche" type="search" placeholder="Nom, matricule, n° de reçu ou référence" class="pl-9" aria-label="Rechercher un versement" />
        </div>
      </div>

      <template v-if="data?.data.length">
        <div class="versement-colonnes bandeau-app @max-4xl/page:hidden!" aria-hidden="true">
          <span>Doctorant</span><span>Versement</span><span>Reçu</span><span>{{ statut === 'a_verifier' ? 'À faire' : 'Suite' }}</span>
        </div>
        <ul class="divide-y divide-gray-200">
          <li v-for="d in data.data" :key="d.id" class="versement-colonnes py-4" :class="d.statut === 'en_attente' ? 'bord-gauche etat-attention' : ''">
            <div class="flex items-start gap-3">
              <AvatarCompte :nom="d.doctorant?.nom_complet ?? ''" class="size-10 text-sm" />
              <div class="min-w-0">
                <NuxtLink v-if="d.doctorant" :to="`/doctorants/${d.doctorant.id}?section=paiements`" class="block text-[0.95rem] font-medium leading-snug text-slate-800 hover:text-brand-700 hover:underline">{{ d.doctorant.nom_complet }}</NuxtLink>
                <p class="mt-0.5 text-[0.8rem] text-slate-500">{{ d.doctorant?.matricule }}</p>
              </div>
            </div>

            <div class="min-w-0">
              <p class="text-base font-semibold tabular-nums text-slate-800">{{ formaterMontant(d.montant) }}</p>
              <p class="mt-0.5 text-[0.85rem] leading-snug text-slate-700">{{ d.objet }}</p>
              <p class="mt-0.5 text-[0.8rem] text-slate-500">{{ d.mode_libelle }}, versé le {{ formaterDate(d.date_versement) }}</p>
              <p v-if="d.message" class="mt-2 border-s-2 border-gray-200 ps-2.5 text-[0.8rem] leading-relaxed text-slate-600">{{ d.message }}</p>
              <p v-if="data.doublons[d.id]" class="mt-2 flex items-start gap-1.5 text-[0.8rem] font-medium leading-snug text-destructive"><TriangleAlert class="mt-px size-4 flex-none" aria-hidden="true" />{{ data.doublons[d.id] }}</p>
            </div>

            <div class="min-w-0 text-[0.85rem] leading-relaxed text-slate-700">
              <p v-if="d.numero_recu">N° {{ d.numero_recu }}</p>
              <p>Réf. {{ d.reference }}</p>
              <p class="text-[0.8rem] text-slate-500">Payeur : {{ d.nom_payeur }}</p>
              <a :href="d.justificatif.url" target="_blank" rel="noopener" class="mt-1 inline-flex items-center gap-1.5 font-medium text-brand-800 underline-offset-2 hover:underline"><Paperclip class="size-4" aria-hidden="true" /> Voir le reçu</a>
            </div>

            <div v-if="d.statut === 'en_attente'" class="flex items-center gap-2 @4xl/page:flex-col @4xl/page:items-stretch">
              <Button size="sm" class="max-sm:flex-1" :disabled="preparation !== null" @click="verifier(d)"><Loader2 v-if="preparation === d.id" class="animate-spin" /><CircleCheck v-else /> Vérifier et valider</Button>
              <Button variant="outline" size="sm" class="bg-white text-slate-600 hover:text-destructive" @click="demanderRefus(d)">Refuser</Button>
              <p class="text-[0.8rem] text-slate-500 max-sm:hidden">Envoyé : {{ formaterDelai(d.envoyee_le).toLowerCase() }}</p>
            </div>
            <div v-else class="min-w-0 text-[0.8rem] leading-relaxed text-slate-500">
              <span class="rounded-full px-2.5 py-0.5 text-xs font-medium" :class="classeStatutVersement(d.statut)">{{ d.statut_libelle }}</span>
              <p class="mt-1.5">{{ [d.traitee_le ? `Le ${formaterDate(d.traitee_le)}` : '', d.traitee_par ? `par ${d.traitee_par}` : ''].filter(Boolean).join(', ') }}</p>
              <p v-if="d.motif_refus" class="text-destructive">Motif : {{ d.motif_refus }}</p>
              <a v-if="d.paiement" :href="d.paiement.url_recu" target="_blank" rel="noopener" class="inline-flex items-center gap-1.5 font-medium text-brand-800 underline-offset-2 hover:underline"><FileText class="size-4" aria-hidden="true" /> {{ d.paiement.numero_recu }}{{ d.paiement.annule ? ' (annulé)' : '' }}</a>
            </div>
          </li>
        </ul>
      </template>

      <div v-else-if="data" class="p-6">
        <EtatVide
          :icone="Inbox"
          :titre="terme ? 'Aucun versement trouvé' : statut === 'a_verifier' ? 'Aucun reçu à vérifier' : statut === 'valides' ? 'Aucun versement validé' : 'Aucun versement refusé'"
          :texte="terme ? 'Essayez un autre numéro, ou regardez dans les autres onglets.' : statut === 'a_verifier' ? 'Les reçus envoyés par les doctorants arrivent ici et dans la cloche.' : undefined"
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

    <PaginationSimple v-if="data" :meta="data.meta" @page="p => filtrer({ page: p })" />

    <DialoguePaiement v-if="aValider" :key="aValider.declaration.id" v-model:open="verification" :doctorant-id="aValider.declaration.doctorant!.id" :nom-complet="aValider.declaration.doctorant!.nom_complet" :frais="aValider.frais" :declaration="aValider.declaration" @enregistre="apresChangement" />

    <Dialog v-model:open="refus">
      <DialogContent class="gap-4 sm:max-w-md">
        <DialogHeader>
          <DialogTitle>Refuser le versement</DialogTitle>
          <DialogDescription>{{ formaterMontant(aRefuser?.montant) }} de {{ aRefuser?.doctorant?.nom_complet }}. Le doctorant reçoit le motif et peut corriger.</DialogDescription>
        </DialogHeader>
        <form id="form-refus-versement" class="grid gap-2" @submit.prevent="refuser">
          <label for="motif-refus-versement" class="text-sm font-medium">Motif</label>
          <div class="flex flex-wrap gap-1.5">
            <button v-for="m in MOTIFS" :key="m" type="button" class="rounded-full border px-2.5 py-1 text-start text-xs transition-colors" :class="motif === m ? 'border-brand-700 bg-brand-50 text-brand-800' : 'border-gray-300 text-slate-600 hover:border-brand-400'" @click="motif = m">{{ m }}</button>
          </div>
          <Textarea id="motif-refus-versement" v-model="motif" rows="3" maxlength="500" />
          <p v-if="erreurMotif" class="text-sm text-destructive">{{ erreurMotif }}</p>
        </form>
        <DialogFooter>
          <Button variant="outline" @click="refus = false">Annuler</Button>
          <Button type="submit" form="form-refus-versement" variant="destructive" :disabled="envoi"><Loader2 v-if="envoi" class="animate-spin" /> Refuser</Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  </div>
</template>

<style scoped>
/* Doctorant, versement, reçu, actions : quatre colonnes séparées quand la place le permet, empilées sinon */
.versement-colonnes {
  display: grid;
  gap: 0.875rem;
  padding-inline: 1rem;
}

@container page (min-width: 56rem) {
  .versement-colonnes {
    grid-template-columns: minmax(0, 15rem) minmax(0, 1fr) minmax(0, 14rem) 13rem;
    gap: 0;
    padding-inline: 0;
  }

  .versement-colonnes > * {
    border-inline-start: 1px solid var(--color-gray-200);
    padding-inline: 1rem;
  }

  .versement-colonnes > *:first-child {
    border-inline-start: 0;
  }
}
</style>
