<script setup lang="ts">
import { Tags } from '@lucide/vue'
import type { TarifFrais } from '~/types'

/** Tarifs que l'École a choisi de montrer (Paramètres > Frais et tarifs). Le montant est celui du niveau du doctorant. */
defineProps<{ tarifs: TarifFrais[] }>()

const NIVEAUX = [['D1', 'D1'], ['D2', 'D2'], ['D3', 'D3'], ['derogation', 'Dérogation']] as const
/** Un niveau à 0 n'a pas de tarif : montré seulement si c'est celui du doctorant */
const niveauxAvecTarif = (t: TarifFrais) => NIVEAUX.filter(([cle]) => t.montants_niveaux?.[cle] || t.niveau === cle)
/** Même prix partout : dit en une phrase au lieu d'être répété pour chaque niveau */
const tarifUnique = (t: TarifFrais) => {
  const niveaux = niveauxAvecTarif(t)
  return niveaux.length > 1 && new Set(niveaux.map(([cle]) => t.montants_niveaux![cle])).size === 1 ? t.montants_niveaux![niveaux[0]![0]] : null
}
const liste = (noms: string[]) => noms.length > 1 ? `${noms.slice(0, -1).join(', ')} et ${noms.at(-1)}` : noms.join('')
const delai = (t: TarifFrais) => [
  t.echeance === 'fin_annee' ? 'Avant la fin de l\'année universitaire' : t.delai_jours ? `Sous ${t.delai_jours} jours` : 'Dès que la scolarité le demande',
  t.tranches > 1 ? `en ${t.tranches} tranches` : '',
].filter(Boolean).join(', ')
</script>

<template>
  <section aria-labelledby="titre-tarifs">
    <h2 id="titre-tarifs" class="titre-section"><Tags aria-hidden="true" />Tarifs de l'École</h2>
    <div class="carte-app tableau-app [--colonnes:minmax(0,1fr)_17rem_13rem]">
      <div class="tableau-entete" aria-hidden="true"><span>Frais</span><span>Tarif</span><span>Quand payer</span></div>
      <ul>
        <li v-for="t in tarifs" :key="t.id" class="tableau-ligne">
          <div class="tableau-cellule">
            <p class="text-[0.95rem] font-semibold leading-snug text-slate-900">{{ t.libelle }}</p>
            <p v-if="t.description" class="mt-0.5 text-[0.85rem] leading-snug text-slate-600">{{ t.description }}</p>
          </div>
          <div class="tableau-cellule">
            <template v-if="tarifUnique(t) !== null">
              <p class="text-[0.95rem] font-semibold tabular-nums text-slate-900">{{ formaterMontant(tarifUnique(t)) }}</p>
              <p class="mt-0.5 text-[0.85rem] leading-snug text-slate-600">Le même en {{ liste(niveauxAvecTarif(t).map(([, nom]) => nom)) }}</p>
            </template>
            <dl v-else-if="t.montants_niveaux" class="grid gap-1 text-[0.9rem]">
              <div v-for="[cle, nom] in niveauxAvecTarif(t)" :key="cle" class="flex items-baseline justify-between gap-3" :class="t.niveau === cle ? 'font-semibold text-slate-900' : 'text-slate-600'">
                <dt>{{ nom }}<span v-if="t.niveau === cle" class="ms-2 rounded-full bg-brand-100 px-2 py-0.5 text-xs font-semibold text-brand-800">Vous</span></dt>
                <dd class="tabular-nums">{{ formaterMontant(t.montants_niveaux[cle]) }}</dd>
              </div>
            </dl>
            <template v-else>
              <p class="text-[0.95rem] font-semibold tabular-nums text-slate-900">{{ formaterMontant(t.montant) }}</p>
              <p v-if="t.etranger" class="mt-0.5 text-[0.85rem] leading-snug text-slate-600">Doctorants étrangers</p>
            </template>
          </div>
          <div class="tableau-cellule text-[0.85rem] leading-snug text-slate-600">
            <p><span class="tableau-libelle">Quand payer : </span>{{ delai(t) }}</p>
            <p v-if="t.obligatoire" class="mt-0.5">À chaque inscription</p>
          </div>
        </li>
      </ul>
    </div>
  </section>
</template>
