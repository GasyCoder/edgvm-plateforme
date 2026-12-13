<script setup lang="ts">
import { Banknote, FileText, Paperclip } from '@lucide/vue'
import type { Paiement } from '~/types'

/** Versements enregistrés par la scolarité, avec le reçu de l'École et le reçu de banque joint. */
defineProps<{ paiements: Paiement[] }>()
const lien = 'inline-flex min-h-8 items-center gap-1.5 rounded text-[0.85rem] font-medium text-brand-800 underline-offset-2 outline-none hover:underline focus-visible:ring-2 focus-visible:ring-brand-500'
</script>

<template>
  <section aria-labelledby="titre-versements">
    <h2 id="titre-versements" class="titre-section"><Banknote aria-hidden="true" />Versements enregistrés</h2>
    <div class="carte-app tableau-app [--colonnes:10.5rem_9rem_minmax(0,1fr)_12rem]">
      <div class="tableau-entete" aria-hidden="true"><span>Date</span><span class="text-end">Montant</span><span>Pour</span><span>Reçus</span></div>
      <ul>
        <li v-for="p in paiements" :key="p.id" class="tableau-ligne" :class="p.annule_le ? 'opacity-70' : ''">
          <div class="tableau-cellule">
            <p class="text-[0.95rem] font-medium leading-snug text-slate-900">{{ formaterDate(p.date_paiement) }}</p>
            <p class="mt-0.5 text-[0.85rem] leading-snug text-slate-600">{{ p.mode_libelle }}</p>
          </div>
          <div class="tableau-cellule tableau-chiffre"><p class="text-[0.95rem] font-semibold tabular-nums text-slate-900" :class="p.annule_le ? 'line-through' : ''">{{ formaterMontant(p.montant) }}</p></div>
          <div class="tableau-cellule">
            <p class="text-[0.9rem] leading-snug text-slate-800">{{ p.imputations?.map(i => i.libelle).filter(Boolean).join(', ') || 'Versement' }}</p>
            <p v-if="p.reference" class="mt-0.5 break-words text-[0.85rem] leading-snug text-slate-600">Réf. {{ p.reference }}</p>
            <p v-if="p.annule_le" class="mt-0.5 text-[0.85rem] leading-snug text-destructive">Annulé : {{ p.motif_annulation }}</p>
          </div>
          <div class="tableau-cellule flex flex-wrap content-start gap-x-5">
            <a :href="p.url_recu" target="_blank" rel="noopener" :class="lien" :aria-label="`Ouvrir le reçu ${p.numero_recu}`"><FileText class="size-4 flex-none" aria-hidden="true" />{{ p.numero_recu }}</a>
            <a v-if="p.justificatif" :href="p.justificatif.url" target="_blank" rel="noopener" :class="lien"><Paperclip class="size-4 flex-none" aria-hidden="true" />Reçu de banque</a>
          </div>
        </li>
      </ul>
    </div>
  </section>
</template>
