<script setup lang="ts">
import { Tags } from '@lucide/vue'
import type { TarifFrais } from '~/types'

/** Tarifs que l'École a choisi de montrer (Paramètres > Frais et tarifs). Le montant est celui du niveau du doctorant. */
defineProps<{ tarifs: TarifFrais[] }>()

const NIVEAUX = [['D1', 'D1'], ['D2', 'D2'], ['D3', 'D3'], ['derogation', 'Dérogation']] as const
const nomNiveau = (cle: TarifFrais['niveau']) => cle === 'derogation' ? 'en dérogation' : `en ${cle}`
/** Un niveau à 0 n'a pas de tarif : montré seulement si c'est celui du doctorant */
const niveauxAvecTarif = (t: TarifFrais) => NIVEAUX.filter(([cle]) => t.montants_niveaux?.[cle] || t.niveau === cle)
const delai = (t: TarifFrais) => [
  t.echeance === 'fin_annee' ? 'À payer avant la fin de l\'année universitaire' : t.delai_jours ? `À payer sous ${t.delai_jours} jours` : 'À payer dès que la scolarité le demande',
  t.tranches > 1 ? `en ${t.tranches} tranches` : '',
].filter(Boolean).join(', ')
</script>

<template>
  <section aria-labelledby="titre-tarifs">
    <h2 id="titre-tarifs" class="mb-2 flex items-center gap-2 px-4 text-sm font-semibold text-slate-600"><Tags class="size-[1.1rem] flex-none text-brand-600" :stroke-width="1.9" aria-hidden="true" />Tarifs de l'École</h2>
    <ul class="carte-app divide-y divide-gray-200 overflow-hidden">
      <li v-for="t in tarifs" :key="t.id" class="px-4 py-3.5 sm:px-5">
        <div class="flex items-start justify-between gap-4">
          <div class="min-w-0">
            <p class="text-[0.95rem] font-semibold leading-snug text-slate-800">{{ t.libelle }}</p>
            <p v-if="t.description" class="mt-0.5 text-[0.8rem] leading-snug text-slate-500">{{ t.description }}</p>
            <p class="mt-0.5 text-[0.8rem] leading-snug text-slate-500">{{ delai(t) }}</p>
          </div>
          <p class="flex-none text-end">
            <template v-if="t.montant !== null">
              <span class="block text-base font-semibold tabular-nums text-slate-800">{{ formaterMontant(t.montant) }}</span>
              <span v-if="t.niveau" class="block text-xs text-slate-500">{{ nomNiveau(t.niveau) }}</span>
            </template>
            <span v-else class="block text-sm text-slate-500">Selon le niveau</span>
            <span v-if="t.obligatoire" class="block text-xs text-slate-500">à chaque inscription</span>
          </p>
        </div>
        <dl v-if="t.montants_niveaux" class="mt-3 grid grid-cols-[repeat(auto-fit,minmax(7.5rem,1fr))] gap-px overflow-hidden rounded-lg border border-gray-200 bg-gray-200">
          <div v-for="[cle, libelle] in niveauxAvecTarif(t)" :key="cle" class="px-3 py-2" :class="t.niveau === cle ? 'bg-brand-50' : 'bg-white'">
            <dt class="text-xs" :class="t.niveau === cle ? 'font-semibold text-brand-800' : 'text-slate-500'">{{ libelle }}{{ t.niveau === cle ? ' (vous)' : '' }}</dt>
            <dd class="text-sm font-medium tabular-nums text-slate-800">{{ formaterMontant(t.montants_niveaux[cle]) }}</dd>
          </div>
        </dl>
      </li>
    </ul>
  </section>
</template>
