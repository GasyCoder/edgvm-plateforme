<script setup lang="ts">
import { Download, ExternalLink } from '@lucide/vue'

/**
 * Un document : toucher la carte l'ouvre (ou le télécharge, s'il ne s'affiche pas dans le navigateur).
 * « telechargeable » ajoute le bouton qui l'enregistre ; un programme ou une liste s'enregistre depuis le PDF ouvert.
 */
const props = defineProps<{ titre: string, url: string, affichable?: boolean, telechargeable?: boolean }>()
const lien = computed(() => props.affichable && props.telechargeable ? `${props.url}?afficher=1` : props.url)
</script>

<template>
  <div class="carte-app carte-lien relative flex items-center gap-4 p-4">
    <slot name="icone" />
    <div class="min-w-0 flex-1">
      <h3>
        <a :href="lien" :target="affichable ? '_blank' : undefined" rel="noopener" class="block text-base font-semibold leading-snug text-slate-800 outline-none after:absolute after:inset-0 after:rounded-xl focus-visible:after:ring-2 focus-visible:after:ring-brand-500">{{ titre }}</a>
      </h3>
      <div class="mt-1 grid gap-0.5 text-[0.85rem] leading-snug text-slate-600"><slot /></div>
    </div>
    <a v-if="telechargeable" :href="url" class="relative z-10 flex size-11 flex-none items-center justify-center rounded-full text-slate-600 transition-colors hover:bg-brand-100 hover:text-brand-800" :aria-label="`Télécharger ${titre}`" title="Télécharger"><Download class="size-5" :stroke-width="2.2" aria-hidden="true" /></a>
    <span v-else class="flex size-11 flex-none items-center justify-center text-slate-400" aria-hidden="true"><ExternalLink class="size-5" /></span>
  </div>
</template>
