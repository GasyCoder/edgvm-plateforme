<script setup lang="ts">
import { ZoomIn } from '@lucide/vue'
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog'

/** Exemple de reçu de banque annoté : où trouver le numéro, la référence, le montant, la date et le nom du payeur. */
defineOptions({ inheritAttrs: false })
withDefaults(defineProps<{ titre?: string, /** Simple lien, sans la vignette */ lien?: boolean }>(), { titre: 'Où trouver ces informations ?' })
</script>

<template>
  <Dialog>
    <DialogTrigger as-child>
      <button v-if="lien" type="button" v-bind="$attrs" class="inline-flex items-center gap-1.5 rounded text-sm font-medium text-brand-700 underline-offset-2 outline-none hover:underline focus-visible:ring-2 focus-visible:ring-brand-500"><ZoomIn class="size-4 flex-none" aria-hidden="true" /> {{ titre }}</button>
      <button v-else type="button" v-bind="$attrs" class="flex w-full items-center gap-3.5 rounded-xl border border-gray-300 p-2.5 text-start outline-none transition-colors hover:border-brand-400 focus-visible:ring-2 focus-visible:ring-brand-500">
        <img src="/images/specimen-recu-ariary.webp" alt="" width="1200" height="900" loading="lazy" class="h-auto w-24 flex-none rounded border border-gray-200 sm:w-28">
        <span class="min-w-0 flex-1">
          <span class="block text-sm font-medium text-slate-800">{{ titre }}</span>
          <span class="mt-0.5 block text-xs leading-snug text-slate-500">Exemple de reçu : numéro, référence, montant, date et nom du payeur.</span>
        </span>
        <ZoomIn class="me-1 size-5 flex-none text-slate-400" aria-hidden="true" />
      </button>
    </DialogTrigger>
    <DialogContent class="max-h-[94dvh] overflow-y-auto sm:max-w-4xl">
      <DialogHeader class="text-start">
        <DialogTitle>Exemple de reçu de versement</DialogTitle>
        <DialogDescription>Les informations à recopier sont encadrées en rouge. La présentation change selon la banque.</DialogDescription>
      </DialogHeader>
      <!-- Sur téléphone, l'image garde une taille lisible et se fait glisser -->
      <div class="overflow-x-auto rounded-md border border-gray-200">
        <img src="/images/specimen-recu-ariary.webp" alt="Reçu d'espèces de banque annoté : numéro de reçu en haut à droite, montant à gauche, nom du remettant au milieu, date de valeur et référence en bas à gauche" width="1200" height="900" class="h-auto w-full max-sm:w-[44rem] max-sm:max-w-none">
      </div>
    </DialogContent>
  </Dialog>
</template>
