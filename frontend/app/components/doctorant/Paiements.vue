<script setup lang="ts">
import { Banknote, CalendarClock, ChartPie, Check, Paperclip, ReceiptText, Send, TriangleAlert, X } from '@lucide/vue'
import { Button } from '@/components/ui/button'
import { Skeleton } from '@/components/ui/skeleton'
import type { DeclarationVersement, Finances, FraisDoctorant } from '~/types'

/** « Mes paiements » : solde en grand, ce qui reste à régler, tarifs de l'École, versements avec leur reçu, et envoi d'un reçu de banque à la scolarité, qui le vérifie. */
const props = defineProps<{ doctorantId: string }>()

const api = useApi()
const { data: finances, status, error, refresh } = useDonnees(
  () => `finances-${props.doctorantId}`,
  () => api<{ data: Finances }>(`/api/doctorants/${props.doctorantId}/finances`).then(r => r.data),
)

const situation = computed(() => finances.value?.situation)
const part = computed(() => situation.value?.du ? Math.min(100, Math.round(situation.value.paye / situation.value.du * 100)) : 0)

type Onglet = 'frais' | 'versements' | 'suivi'
const route = useRoute()
const onglet = computed<Onglet>({
  get: () => (['versements', 'suivi'] as const).find(o => o === route.query.onglet && (o !== 'suivi' || !!situation.value?.du)) ?? 'frais',
  set: valeur => navigateTo({ query: valeur === 'frais' ? {} : { onglet: valeur } }, { replace: true }),
})
const declarations = computed(() => finances.value?.declarations ?? [])
const enVerification = computed(() => declarations.value.filter(d => d.statut === 'en_attente').reduce((s, d) => s + d.montant, 0))
const tarifs = computed(() => finances.value?.tarifs ?? [])
const onglets = computed(() => [
  { valeur: 'frais' as const, libelle: tarifs.value.length ? 'Frais et tarifs' : 'Frais', icone: ReceiptText },
  { valeur: 'versements' as const, libelle: declarations.value.length ? `Versements (${declarations.value.length})` : 'Versements', icone: Banknote },
  /* Les graphiques n'ont de sens qu'avec des frais */
  ...(situation.value?.du ? [{ valeur: 'suivi' as const, libelle: 'Graphiques', icone: ChartPie }] : []),
])

const ETAPES = [
  ['Payez', 'à la banque, par Mobile Money ou par chèque, puis gardez le reçu.'],
  ['Envoyez le reçu', 'en photo ou en PDF, avec le bouton « Envoyer un reçu ».'],
  ['La scolarité vérifie', 'et le paiement s\'ajoute à votre dossier.'],
] as const

/* Reçu de banque envoyé à la scolarité */
const formulaire = ref<{ ouvrir: (declaration?: DeclarationVersement) => void } | null>(null)
async function envoye() {
  await refresh()
  onglet.value = 'versements'
}

/* À régler d'abord (échéance la plus proche en tête), puis ce qui est soldé ou annulé */
const aRegler = computed(() => (finances.value?.frais ?? []).filter(f => !f.annule_le && f.reste > 0).sort((a, b) => (a.echeance ?? '9').localeCompare(b.echeance ?? '9')))
const regles = computed(() => (finances.value?.frais ?? []).filter(f => f.annule_le || f.reste <= 0))

const icone = (f: FraisDoctorant) => f.annule_le ? X : f.situation === 'solde' ? Check : f.situation === 'en_retard' ? TriangleAlert : CalendarClock
const teinte = (f: FraisDoctorant) => f.annule_le ? 'neutre' as const : f.situation === 'solde' ? 'positif' as const : f.situation === 'en_retard' ? 'alerte' as const : 'neutre' as const
const couleur = (f: FraisDoctorant) => ({ solde: 'text-leaf-600', partiel: 'text-sun-700', en_retard: 'text-destructive' } as Record<string, string>)[f.situation] ?? 'text-slate-500'
</script>

<template>
  <div>
    <AppTitre icone="paiements" titre="Mes paiements" texte="Vos frais, vos versements et vos reçus.">
      <template #action>
        <Button class="h-10 flex-none px-5 max-sm:hidden" :disabled="!finances" @click="formulaire?.ouvrir()"><Send /> Envoyer un reçu</Button>
      </template>
    </AppTitre>
    <Button class="mb-4 h-11 w-full sm:hidden" :disabled="!finances" @click="formulaire?.ouvrir()"><Send /> Envoyer un reçu</Button>

    <div v-if="status === 'pending' && !finances" class="grid gap-5" aria-busy="true"><Skeleton class="h-48 rounded-xl" /><Skeleton class="h-11 rounded-full" /><Skeleton class="h-56 rounded-xl" /></div>
    <p v-else-if="error" class="px-1 text-sm text-destructive">{{ messageErreur(error) }}</p>

    <div v-else-if="finances && situation" class="grid gap-6 @4xl/page:grid-cols-[minmax(0,24rem)_minmax(0,1fr)] @4xl/page:items-start @4xl/page:gap-7 @6xl/page:grid-cols-[minmax(0,27rem)_minmax(0,1fr)] @6xl/page:gap-8">
      <!-- Sur téléphone : le solde, puis les frais, et l'aide en dernier -->
      <div class="contents @4xl/page:sticky @4xl/page:top-24 @4xl/page:grid @4xl/page:gap-5">
        <!-- Solde -->
        <section class="carte-app order-1 p-4 sm:p-5" :class="situation.en_retard ? 'bord-gauche etat-alerte' : situation.reste ? 'bord-gauche etat-attention' : ''" aria-label="Solde">
          <div class="flex items-center justify-between gap-3">
            <p class="text-sm text-slate-500">Reste à payer</p>
            <span class="rounded-full px-3 py-1 text-xs font-medium" :class="situation.en_retard ? 'bg-red-50 text-destructive' : situation.reste ? 'bg-gray-100 text-slate-600' : 'bg-leaf-50 text-leaf-600'">{{ situation.statut_libelle }}</span>
          </div>
          <p class="mt-1 text-2xl font-semibold leading-tight tabular-nums text-slate-800">{{ formaterMontant(situation.reste) }}</p>
          <p v-if="situation.en_retard" class="mt-1 text-sm font-medium text-destructive">dont {{ formaterMontant(situation.en_retard) }} en retard</p>
          <p v-if="enVerification" class="mt-1 text-sm text-slate-600">{{ formaterMontant(enVerification) }} en cours de vérification</p>
          <template v-if="situation.du">
            <div class="mt-4 h-1.5 overflow-hidden rounded-full bg-gray-200" role="progressbar" :aria-valuenow="part" aria-valuemin="0" aria-valuemax="100" aria-label="Part déjà payée">
              <div class="h-full rounded-full bg-brand-600" :style="{ width: `${part}%` }" />
            </div>
            <div class="mt-2 flex flex-wrap justify-between gap-x-3 text-[0.8rem] tabular-nums text-slate-500">
              <span>Payé : {{ formaterMontant(situation.paye) }}</span><span>Total : {{ formaterMontant(situation.du) }}</span>
            </div>
          </template>
        </section>
        <section class="carte-app order-3 overflow-hidden" aria-labelledby="titre-payer">
          <h2 id="titre-payer" class="px-4 pt-4 text-[0.95rem] font-semibold text-slate-800 sm:px-5">Comment payer ?</h2>
          <ol class="grid gap-3 px-4 pb-4 pt-3 sm:px-5">
            <li v-for="([titre, texte], rang) in ETAPES" :key="titre" class="flex gap-3">
              <span class="flex size-6 flex-none items-center justify-center rounded-full border border-gray-300 text-xs font-semibold text-slate-600" aria-hidden="true">{{ rang + 1 }}</span>
              <p class="text-sm leading-snug text-slate-500"><span class="font-medium text-slate-800">{{ titre }}</span> {{ texte }}</p>
            </li>
          </ol>
          <SpecimenRecu titre="Que regarder sur le reçu ?" class="rounded-none! border-x-0! border-b-0! border-gray-200! px-4! hover:bg-gray-50 sm:px-5!" />
        </section>
      </div>

      <div class="order-2 grid min-w-0 gap-6">
        <AppSegments v-model="onglet" :options="onglets" libelle="Affichage" />

        <template v-if="onglet === 'frais'">
          <AppVide v-if="!finances.frais.length && !tarifs.length" icone="paiements" titre="Aucun frais" texte="Vos droits d'inscription s'afficheront ici." />
          <AppGroupe v-else-if="!finances.frais.length">
            <AppLigne :icone="Check" teinte="positif" titre="Aucun frais à votre nom" detail="La scolarité ajoute ici les frais que vous devez régler." />
          </AppGroupe>
          <div v-else class="grid gap-6 @6xl/page:grid-cols-2 @6xl/page:items-start">
            <AppGroupe v-for="groupe in [{ titre: 'À régler', icone: CalendarClock, frais: aRegler }, { titre: 'Réglés', icone: Check, frais: regles }].filter(g => g.frais.length)" :key="groupe.titre" :titre="groupe.titre" :icone="groupe.icone">
              <AppLigne v-for="f in groupe.frais" :key="f.id" :icone="icone(f)" :teinte="teinte(f)" :class="f.annule_le ? 'opacity-60' : ''">
                <span class="block text-[0.95rem] font-semibold leading-snug text-slate-800" :class="f.annule_le ? 'line-through' : ''">{{ f.libelle }}</span>
                <span class="mt-0.5 block text-[0.8rem] leading-snug text-slate-500">{{ [f.annee, f.description?.replace(/\.$/, ''), f.echeance && f.reste > 0 ? `avant le ${formaterDate(f.echeance)}` : '', f.motif_ajustement, f.motif_annulation].filter(Boolean).join(', ') }}</span>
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
          <DoctorantTarifs v-if="tarifs.length" :tarifs="tarifs" />
        </template>

        <template v-else-if="onglet === 'versements'">
          <DoctorantVersements v-if="declarations.length" :declarations="declarations" @change="refresh()" @corriger="d => formulaire?.ouvrir(d)" />
          <AppVide v-if="!finances.paiements.length && !declarations.length" icone="paiements" titre="Aucun versement" texte="Vous avez payé à la banque ? Envoyez votre reçu : il s'affichera ici." />
          <AppGroupe v-else-if="finances.paiements.length" :titre="declarations.length ? 'Enregistrés' : undefined" note="Touchez un versement pour ouvrir son reçu.">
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
          <GraphiquesPaiements :finances="finances" class="carte-app p-5" />
        </template>
      </div>
    </div>

    <DoctorantVersementFormulaire v-if="finances" ref="formulaire" :frais="finances.frais" :tarifs="tarifs" @envoye="envoye" />
  </div>
</template>
