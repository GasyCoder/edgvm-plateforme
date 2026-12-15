<script setup lang="ts">
import { Download, ExternalLink } from '@lucide/vue'

/**
 * Ligne du tableau « Documents » : icône, titre, deux colonnes et une action, séparés par des filets. Toucher la ligne ouvre
 * le document (ou le télécharge, s'il ne s'affiche pas dans le navigateur). « telechargeable » ajoute le bouton qui
 * l'enregistre ; un programme ou une liste s'enregistre depuis le PDF ouvert.
 */
const props = defineProps<{ titre: string, url: string, affichable?: boolean, telechargeable?: boolean }>()
const lien = computed(() => props.affichable && props.telechargeable ? `${props.url}?afficher=1` : props.url)
</script>

<template>
  <li class="relative flex items-stretch transition-colors hover:bg-gray-50">
    <div class="flex w-14 flex-none @md:w-18 items-center justify-center border-e border-gray-200 py-3"><slot name="icone" /></div>
    <div class="min-w-0 flex-1 px-3 py-3 @md:px-4 @3xl:grid @3xl:grid-cols-[minmax(0,1fr)_11rem_12rem] @5xl:grid-cols-[minmax(0,1fr)_13rem_15rem] @3xl:items-stretch @3xl:p-0">
      <div class="min-w-0 @3xl:self-center @3xl:px-4 @3xl:py-3">
        <a :href="lien" :target="affichable ? '_blank' : undefined" rel="noopener" class="text-[0.95rem] font-semibold leading-snug text-slate-800 outline-none after:absolute after:inset-0 focus-visible:after:ring-2 focus-visible:after:ring-inset focus-visible:after:ring-brand-500">{{ titre }}</a>
        <div class="text-[0.85rem] leading-snug text-slate-600"><slot /></div>
      </div>
      <div class="cellule"><slot name="premiere" /></div>
      <div class="cellule"><slot name="seconde" /></div>
    </div>
    <div class="flex w-12 flex-none @md:w-15 items-center justify-center border-s border-gray-200">
      <a v-if="telechargeable" :href="url" class="relative z-10 flex size-11 items-center justify-center rounded-full text-slate-600 transition-colors hover:bg-brand-100 hover:text-brand-800" :aria-label="`Télécharger ${titre}`" title="Télécharger"><Download class="size-5" :stroke-width="2.2" aria-hidden="true" /></a>
      <ExternalLink v-else class="size-5 text-slate-500" aria-hidden="true" />
    </div>
  </li>
</template>

<style scoped>
.cellule {
  font-size: 0.85rem;
  line-height: 1.4;
  color: var(--color-slate-600);
}

/* Même seuil que « @3xl » : en colonnes, chaque cellule a son filet sur toute la hauteur de la ligne */
@container (min-width: 48rem) {
  .cellule {
    display: flex;
    flex-direction: column;
    justify-content: center;
    border-inline-start: 1px solid var(--color-gray-200);
    padding: 0.75rem 1rem;
  }
}
</style>
