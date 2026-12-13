<script setup lang="ts">
import { CalendarClock, ReceiptText, TriangleAlert } from '@lucide/vue'
import type { FraisDoctorant } from '~/types'

/** Frais du doctorant en tableau : ce qui reste à régler d'abord (échéance la plus proche en tête), puis ce qui est payé ou annulé. */
const props = defineProps<{ frais: FraisDoctorant[] }>()

const groupes = computed(() => [
  { titre: 'À régler', frais: props.frais.filter(f => !f.annule_le && f.reste > 0).sort((a, b) => (a.echeance ?? '9').localeCompare(b.echeance ?? '9')) },
  { titre: props.frais.some(f => f.annule_le) ? 'Réglés ou annulés' : 'Déjà réglés', frais: props.frais.filter(f => f.annule_le || f.reste <= 0) },
].filter(g => g.frais.length))

const etat = (f: FraisDoctorant) => f.annule_le
  ? { texte: 'Annulé', classe: 'bg-gray-100 text-slate-600' }
  : f.reste <= 0
    ? { texte: 'Payé', classe: 'bg-leaf-50 text-leaf-600' }
    : { texte: f.situation_libelle, classe: f.situation === 'en_retard' ? 'bg-red-50 text-destructive' : f.situation === 'partiel' ? 'bg-sun-100 text-sun-700' : 'bg-gray-100 text-slate-700' }
const precision = (f: FraisDoctorant) => [f.annee, f.motif_ajustement, f.motif_annulation].filter(Boolean).join(', ')
</script>

<template>
  <section aria-labelledby="titre-frais">
    <h2 id="titre-frais" class="titre-section"><ReceiptText aria-hidden="true" />Mes frais</h2>
    <div class="carte-app tableau-app [--colonnes:minmax(0,1fr)_8.5rem_8.5rem_8.5rem_8rem]">
      <div class="tableau-entete" aria-hidden="true"><span>Frais</span><span class="text-end">Montant</span><span class="text-end">Payé</span><span class="text-end">Reste</span><span>État</span></div>
      <template v-for="groupe in groupes" :key="groupe.titre">
        <h3 class="tableau-groupe">{{ groupe.titre }}</h3>
        <ul>
          <li v-for="f in groupe.frais" :key="f.id" class="tableau-ligne avec-etat" :class="f.annule_le ? 'opacity-60' : f.situation === 'en_retard' ? 'bord-gauche etat-alerte' : ''">
            <div class="tableau-cellule">
              <p class="text-[0.95rem] font-semibold leading-snug text-slate-900" :class="f.annule_le ? 'line-through' : ''">{{ f.libelle }}</p>
              <p v-if="precision(f)" class="mt-0.5 text-[0.85rem] leading-snug text-slate-600">{{ precision(f) }}</p>
              <p v-if="f.echeance && !f.annule_le && f.reste > 0" class="mt-1 flex items-center gap-1.5 text-[0.85rem] leading-snug" :class="f.situation === 'en_retard' ? 'font-medium text-destructive' : 'text-slate-600'">
                <component :is="f.situation === 'en_retard' ? TriangleAlert : CalendarClock" class="size-4 flex-none" aria-hidden="true" />{{ f.situation === 'en_retard' ? 'À payer depuis le' : 'À payer avant le' }} {{ formaterDate(f.echeance) }}
              </p>
            </div>
            <dl class="tableau-montants">
              <div class="tableau-cellule"><dt>Montant</dt><dd class="text-slate-700">{{ formaterMontant(f.montant) }}</dd></div>
              <div class="tableau-cellule"><dt>Payé</dt><dd class="text-slate-700">{{ formaterMontant(f.paye) }}</dd></div>
              <div class="tableau-cellule"><dt>Reste</dt><dd class="font-semibold!" :class="f.annule_le || f.reste <= 0 ? 'text-slate-700' : 'text-slate-900'">{{ formaterMontant(f.annule_le ? 0 : f.reste) }}</dd></div>
            </dl>
            <div class="tableau-cellule tableau-etat"><span class="inline-flex rounded-full px-2.5 py-1 text-[0.8rem] font-semibold leading-none" :class="etat(f).classe">{{ etat(f).texte }}</span></div>
          </li>
        </ul>
      </template>
    </div>
  </section>
</template>
