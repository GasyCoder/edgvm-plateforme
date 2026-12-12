<script setup lang="ts">
import { Banknote, CalendarClock, ChartPie, Check, Paperclip, ReceiptText, School, TriangleAlert, X } from '@lucide/vue'
import { Skeleton } from '@/components/ui/skeleton'
import type { Finances, FraisDoctorant } from '~/types'

/** « Mes paiements » : solde en grand, ce qui reste à régler, versements avec leur reçu. Consultation seulement. */
const props = defineProps<{ doctorantId: string }>()

const api = useApi()
const { data: finances, status, error } = useAsyncData(
  () => `finances-${props.doctorantId}`,
  () => api<{ data: Finances }>(`/api/doctorants/${props.doctorantId}/finances`).then(r => r.data),
  { lazy: true },
)

const situation = computed(() => finances.value?.situation)
const part = computed(() => situation.value?.du ? Math.min(100, Math.round(situation.value.paye / situation.value.du * 100)) : 0)

const onglet = ref<'frais' | 'versements' | 'suivi'>('frais')
const ONGLETS = [{ valeur: 'frais', libelle: 'Frais', icone: ReceiptText }, { valeur: 'versements', libelle: 'Versements', icone: Banknote }, { valeur: 'suivi', libelle: 'Graphiques', icone: ChartPie }] as const

/* À régler d'abord (échéance la plus proche en tête), puis ce qui est soldé ou annulé */
const aRegler = computed(() => (finances.value?.frais ?? []).filter(f => !f.annule_le && f.reste > 0).sort((a, b) => (a.echeance ?? '9').localeCompare(b.echeance ?? '9')))
const regles = computed(() => (finances.value?.frais ?? []).filter(f => f.annule_le || f.reste <= 0))

const icone = (f: FraisDoctorant) => f.annule_le ? X : f.situation === 'solde' ? Check : f.situation === 'en_retard' ? TriangleAlert : CalendarClock
const teinte = (f: FraisDoctorant) => f.annule_le ? 'neutre' as const : f.situation === 'solde' ? 'positif' as const : f.situation === 'en_retard' ? 'alerte' as const : 'neutre' as const
const couleur = (f: FraisDoctorant) => ({ solde: 'text-leaf-600', partiel: 'text-sun-700', en_retard: 'text-destructive' } as Record<string, string>)[f.situation] ?? 'text-slate-500'
</script>

<template>
  <div>
    <AppTitre icone="paiements" titre="Mes paiements" texte="Vos frais, vos versements et vos reçus." />

    <div v-if="status === 'pending' && !finances" class="grid gap-5" aria-busy="true"><Skeleton class="h-48 rounded-xl" /><Skeleton class="h-11 rounded-full" /><Skeleton class="h-56 rounded-xl" /></div>
    <p v-else-if="error" class="px-1 text-sm text-destructive">{{ messageErreur(error) }}</p>

    <div v-else-if="finances && situation" class="grid gap-6 @4xl/page:grid-cols-[minmax(0,24rem)_minmax(0,1fr)] @4xl/page:items-start @4xl/page:gap-7 @6xl/page:grid-cols-[minmax(0,27rem)_minmax(0,1fr)] @6xl/page:gap-8">
      <div class="grid gap-5 @4xl/page:sticky @4xl/page:top-24">
        <!-- Solde -->
        <section class="carte-app p-4 sm:p-5" :class="situation.en_retard ? 'bord-gauche etat-alerte' : situation.reste ? 'bord-gauche etat-attention' : ''" aria-label="Solde">
          <div class="flex items-center justify-between gap-3">
            <p class="text-sm text-slate-500">Reste à payer</p>
            <span class="rounded-full px-3 py-1 text-xs font-medium" :class="situation.en_retard ? 'bg-red-50 text-destructive' : situation.reste ? 'bg-gray-100 text-slate-600' : 'bg-leaf-50 text-leaf-600'">{{ situation.statut_libelle }}</span>
          </div>
          <p class="mt-1 text-2xl font-semibold leading-tight tabular-nums text-slate-800">{{ formaterMontant(situation.reste) }}</p>
          <p v-if="situation.en_retard" class="mt-1 text-sm font-medium text-destructive">dont {{ formaterMontant(situation.en_retard) }} en retard</p>
          <template v-if="situation.du">
            <div class="mt-4 h-1.5 overflow-hidden rounded-full bg-gray-200" role="progressbar" :aria-valuenow="part" aria-valuemin="0" aria-valuemax="100" aria-label="Part déjà payée">
              <div class="h-full rounded-full bg-brand-600" :style="{ width: `${part}%` }" />
            </div>
            <div class="mt-2 flex flex-wrap justify-between gap-x-3 text-[0.8rem] tabular-nums text-slate-500">
              <span>Payé : {{ formaterMontant(situation.paye) }}</span><span>Total : {{ formaterMontant(situation.du) }}</span>
            </div>
          </template>
        </section>
        <AppGroupe>
          <AppLigne :icone="School" titre="Comment payer ?" detail="Adressez-vous à la scolarité de l'École. Votre reçu apparaît ici dès l'enregistrement du versement." />
        </AppGroupe>
      </div>

      <div class="grid gap-6">
        <AppSegments v-model="onglet" :options="[...ONGLETS]" libelle="Affichage" />

        <template v-if="onglet === 'frais'">
          <AppVide v-if="!finances.frais.length" icone="paiements" titre="Aucun frais" texte="Vos droits d'inscription s'afficheront ici." />
          <div v-else class="grid gap-6 @6xl/page:grid-cols-2 @6xl/page:items-start">
            <AppGroupe v-for="groupe in [{ titre: 'À régler', icone: CalendarClock, frais: aRegler }, { titre: 'Réglés', icone: Check, frais: regles }].filter(g => g.frais.length)" :key="groupe.titre" :titre="groupe.titre" :icone="groupe.icone">
              <AppLigne v-for="f in groupe.frais" :key="f.id" :icone="icone(f)" :teinte="teinte(f)" :class="f.annule_le ? 'opacity-60' : ''">
                <span class="block text-[0.95rem] font-semibold leading-snug text-slate-800" :class="f.annule_le ? 'line-through' : ''">{{ f.libelle }}</span>
                <span class="mt-0.5 block text-[0.8rem] leading-snug text-slate-500">{{ [f.annee, f.echeance && f.reste > 0 ? `avant le ${formaterDate(f.echeance)}` : '', f.motif_ajustement, f.motif_annulation].filter(Boolean).join(', ') }}</span>
                <template #apres>
                  <span class="flex-none text-end text-sm tabular-nums">
                    <span class="block font-semibold text-slate-800">{{ formaterMontant(f.annule_le || f.reste <= 0 ? f.montant : f.reste) }}</span>
                    <span class="block text-xs font-semibold" :class="couleur(f)">{{ f.situation_libelle }}</span>
                    <span v-if="f.paye && f.reste > 0" class="block text-xs text-slate-500">sur {{ formaterMontant(f.montant) }}</span>
                  </span>
                </template>
              </AppLigne>
            </AppGroupe>
          </div>
        </template>

        <template v-else-if="onglet === 'versements'">
          <AppVide v-if="!finances.paiements.length" icone="paiements" titre="Aucun versement" texte="Vos versements et leurs reçus s'afficheront ici." />
          <AppGroupe v-else note="Touchez un versement pour ouvrir son reçu.">
            <template v-for="p in finances.paiements" :key="p.id">
              <AppLigne :href="p.url_recu" :class="p.annule_le ? 'opacity-60' : ''" :aria-label="`Ouvrir le reçu ${p.numero_recu}`">
                <template #avant><AppPastille :icone="ReceiptText" :teinte="p.annule_le ? 'neutre' : 'positif'" /></template>
                <span class="block text-base font-semibold tabular-nums text-slate-800" :class="p.annule_le ? 'line-through' : ''">{{ formaterMontant(p.montant) }}</span>
                <span class="mt-0.5 block text-[0.8rem] leading-snug text-slate-500">{{ formaterDate(p.date_paiement) }}, {{ p.mode_libelle.toLowerCase() }}{{ p.reference ? `, réf. ${p.reference}` : '' }}</span>
                <span v-if="p.imputations?.length" class="block text-[0.8rem] leading-snug text-slate-500">{{ p.imputations.map(i => i.libelle).filter(Boolean).join(', ') }}</span>
                <span v-if="p.annule_le" class="block text-[0.8rem] text-destructive">Annulé : {{ p.motif_annulation }}</span>
                <template #apres><span class="hidden flex-none text-xs text-slate-500 sm:block">{{ p.numero_recu }}</span></template>
              </AppLigne>
              <AppLigne v-if="p.justificatif" :href="p.justificatif.url" titre="Reçu de versement joint">
                <template #avant><AppPastille :icone="Paperclip" /></template>
              </AppLigne>
            </template>
          </AppGroupe>
        </template>

        <template v-else>
          <GraphiquesPaiements v-if="situation.du" :finances="finances" class="carte-app p-5" />
          <AppGroupe v-else><AppLigne :icone="ChartPie" titre="Rien à afficher" detail="Les graphiques apparaissent avec vos premiers frais." /></AppGroupe>
        </template>
      </div>
    </div>
  </div>
</template>
