<script setup lang="ts">
import { Banknote, ChartPie, CircleHelp, ReceiptText, Send } from '@lucide/vue'
import { Button } from '@/components/ui/button'
import { Skeleton } from '@/components/ui/skeleton'
import type { DeclarationVersement, Finances } from '~/types'

/** « Mes paiements » : le résumé en haut, puis en onglets ses frais et les tarifs de l'École, ses versements avec leur reçu, les graphiques ; l'aide à côté, et envoi d'un reçu de banque à la scolarité, qui le vérifie. */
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
/* Un frais sans montant fixé n'est ni un tarif à afficher ni une raison à cocher : il se nomme dans « Autres » */
const tarifs = computed(() => (finances.value?.tarifs ?? []).filter(t => t.montant || t.montants_niveaux))
const onglets = computed(() => [
  { valeur: 'frais' as const, libelle: tarifs.value.length ? 'Frais et tarifs' : 'Frais', icone: ReceiptText },
  { valeur: 'versements' as const, libelle: declarations.value.length ? `Versements (${declarations.value.length})` : 'Versements', icone: Banknote },
  /* Les graphiques n'ont de sens qu'avec des frais */
  ...(situation.value?.du ? [{ valeur: 'suivi' as const, libelle: 'Graphiques', icone: ChartPie }] : []),
])

const ETAPES = [
  ['Payez', 'À la banque, par Mobile Money ou par chèque. Gardez le reçu.'],
  ['Envoyez le reçu', 'En photo ou en PDF, avec le bouton «\u00A0Envoyer un reçu\u00A0».'],
  ['La scolarité vérifie', 'Puis le paiement s\'ajoute à votre dossier.'],
] as const

/* Reçu de banque envoyé à la scolarité */
const formulaire = ref<{ ouvrir: (declaration?: DeclarationVersement) => void } | null>(null)
async function envoye() {
  await refresh()
  onglet.value = 'versements'
}
</script>

<template>
  <div>
    <AppTitre icone="paiements" titre="Mes paiements" texte="Vos frais, vos versements et vos reçus.">
      <template #action>
        <Button class="h-10 flex-none px-5 max-sm:hidden" :disabled="!finances" @click="formulaire?.ouvrir()"><Send /> Envoyer un reçu</Button>
      </template>
    </AppTitre>
    <Button class="mb-4 h-11 w-full sm:hidden" :disabled="!finances" @click="formulaire?.ouvrir()"><Send /> Envoyer un reçu</Button>

    <div v-if="status === 'pending' && !finances" class="grid gap-6" aria-busy="true"><Skeleton class="h-32 rounded-xl" /><Skeleton class="h-11 rounded-md" /><Skeleton class="h-56 rounded-xl" /></div>
    <p v-else-if="error" class="px-1 text-sm text-destructive">{{ messageErreur(error) }}</p>

    <template v-else-if="finances && situation">
      <!-- Résumé : ce qui reste à payer en grand, puis d'où vient ce montant -->
      <section class="resume carte-app mb-6" :class="situation.en_retard ? 'bord-gauche etat-alerte' : situation.reste ? 'bord-gauche etat-attention' : ''" aria-label="Résumé">
        <div class="resume-principal">
          <div class="flex items-center justify-between gap-3">
            <p class="text-[0.9rem] text-slate-600">Reste à payer</p>
            <span class="rounded-full px-2.5 py-1 text-[0.8rem] font-semibold leading-none" :class="situation.en_retard ? 'bg-red-50 text-destructive' : situation.reste ? 'bg-sun-100 text-sun-700' : 'bg-leaf-50 text-leaf-600'">{{ situation.statut_libelle }}</span>
          </div>
          <p class="mt-1 text-3xl font-semibold leading-tight tabular-nums text-slate-900">{{ formaterMontant(situation.reste) }}</p>
          <p v-if="situation.en_retard" class="mt-1 text-[0.85rem] font-medium text-destructive">dont {{ formaterMontant(situation.en_retard) }} en retard</p>
        </div>
        <div v-if="situation.du">
          <p class="text-[0.9rem] text-slate-600">Total de mes frais</p>
          <p class="mt-1 text-xl font-semibold tabular-nums text-slate-900">{{ formaterMontant(situation.du) }}</p>
        </div>
        <div v-if="situation.du">
          <p class="text-[0.9rem] text-slate-600">Déjà payé</p>
          <p class="mt-1 text-xl font-semibold tabular-nums text-slate-900">{{ formaterMontant(situation.paye) }}</p>
          <div class="mt-2 flex items-center gap-2.5">
            <div class="h-1.5 flex-1 overflow-hidden rounded-full bg-gray-200" role="progressbar" :aria-valuenow="part" aria-valuemin="0" aria-valuemax="100" aria-label="Part déjà payée">
              <div class="h-full rounded-full bg-brand-600" :style="{ width: `${part}%` }" />
            </div>
            <span class="text-[0.8rem] font-medium tabular-nums text-slate-600">{{ part }} %</span>
          </div>
        </div>
        <div v-if="enVerification" class="resume-large">
          <p class="text-[0.9rem] text-slate-600">En vérification</p>
          <p class="mt-1 text-xl font-semibold tabular-nums text-slate-900">{{ formaterMontant(enVerification) }}</p>
          <p class="mt-1 text-[0.8rem] leading-snug text-slate-600">Compté après la réponse de la scolarité</p>
        </div>
      </section>

      <div class="grid gap-8 @5xl/page:grid-cols-[minmax(0,1fr)_21rem] @5xl/page:gap-0">
        <div class="grid min-w-0 content-start gap-6 @5xl/page:pe-7">
          <AppSegments v-model="onglet" :options="onglets" libelle="Affichage" />

          <template v-if="onglet === 'frais'">
            <DoctorantFrais v-if="finances.frais.length" :frais="finances.frais" />
            <AppVide v-else icone="paiements" titre="Aucun frais à votre nom" texte="La scolarité ajoute ici les frais que vous devez régler." />
            <DoctorantTarifs v-if="tarifs.length" :tarifs="tarifs" />
          </template>

          <template v-else-if="onglet === 'versements'">
            <DoctorantVersements v-if="declarations.length" :declarations="declarations" @change="refresh()" @corriger="d => formulaire?.ouvrir(d)" />
            <DoctorantVersementsEnregistres v-if="finances.paiements.length" :paiements="finances.paiements" />
            <AppVide v-else-if="!declarations.length" icone="paiements" titre="Aucun versement" texte="Vous avez payé à la banque ? Envoyez votre reçu : il s'affichera ici." />
          </template>

          <GraphiquesPaiements v-else :finances="finances" class="carte-app p-5" />
        </div>

        <!-- Aide : à côté, séparée par un filet ; en dernier sur téléphone -->
        <aside class="border-gray-300 max-@5xl/page:border-t max-@5xl/page:pt-6 @5xl/page:border-s @5xl/page:ps-7" aria-labelledby="titre-payer">
          <div class="@5xl/page:sticky @5xl/page:top-24">
            <h2 id="titre-payer" class="titre-section"><CircleHelp aria-hidden="true" />Comment payer ?</h2>
            <div class="carte-app overflow-hidden">
              <ol class="divide-y divide-gray-200">
                <li v-for="([titre, texte], rang) in ETAPES" :key="titre" class="flex gap-3 px-4 py-3.5">
                  <span class="flex size-7 flex-none items-center justify-center rounded-full bg-brand-100 text-[0.85rem] font-semibold text-brand-800" aria-hidden="true">{{ rang + 1 }}</span>
                  <div class="min-w-0">
                    <p class="text-[0.95rem] font-semibold leading-7 text-slate-900">{{ titre }}</p>
                    <p class="text-[0.85rem] leading-snug text-slate-600">{{ texte }}</p>
                  </div>
                </li>
              </ol>
              <SpecimenRecu titre="Voir un exemple de reçu" class="rounded-none! border-x-0! border-b-0! border-gray-200! px-4! py-3! hover:bg-gray-50" />
            </div>
          </div>
        </aside>
      </div>
    </template>

    <DoctorantVersementFormulaire v-if="finances" ref="formulaire" :frais="finances.frais" :tarifs="tarifs" @envoye="envoye" />
  </div>
</template>

<style scoped>
/* Une seule carte, des filets entre les montants : sur téléphone, le reste sur toute la largeur puis deux colonnes */
.resume {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  overflow: hidden;
}

.resume > * {
  padding: 1rem;
}

.resume > * + * {
  border-top: 1px solid var(--color-gray-200);
}

.resume > *:nth-child(3) {
  border-inline-start: 1px solid var(--color-gray-200);
}

.resume-principal,
.resume-large {
  grid-column: 1 / -1;
}

@container page (min-width: 48rem) {
  .resume {
    grid-auto-columns: minmax(0, 1fr);
    grid-auto-flow: column;
    grid-template-columns: minmax(0, 1.35fr);
  }

  .resume > * {
    grid-column: auto;
    padding: 1.125rem 1.5rem;
  }

  .resume > * + * {
    border-top: 0;
    border-inline-start: 1px solid var(--color-gray-200);
  }
}
</style>
