<script setup lang="ts">
import { Check, Copy, Landmark } from '@lucide/vue'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'

/** Compte bancaire de l'École où verser ses frais : banque, titulaire et numéro à copier, séparés par des filets. */
const props = defineProps<{ compte: { banque: string, titulaire: string, numero: string } }>()

const copie = ref(false)
async function copier() {
  try {
    await navigator.clipboard.writeText(props.compte.numero)
    copie.value = true
    toast.success('Numéro de compte copié.')
    setTimeout(() => { copie.value = false }, 2500)
  }
  catch {
    toast.error('Copie impossible : sélectionnez le numéro à la main.')
  }
}
</script>

<template>
  <section aria-labelledby="titre-compte-versement">
    <h2 id="titre-compte-versement" class="titre-section"><Landmark aria-hidden="true" />Compte où verser vos frais</h2>
    <dl class="carte-app grid divide-gray-200 overflow-hidden @max-4xl/page:divide-y @4xl/page:grid-cols-[minmax(0,0.8fr)_minmax(0,1.4fr)_minmax(0,1.5fr)] @4xl/page:divide-x">
      <div class="px-4 py-3.5 @4xl/page:px-6">
        <dt class="text-[0.85rem] text-slate-600">Banque</dt>
        <dd class="mt-0.5 text-[0.95rem] font-semibold leading-snug text-slate-900">{{ compte.banque }}</dd>
      </div>
      <div class="px-4 py-3.5 @4xl/page:px-6">
        <dt class="text-[0.85rem] text-slate-600">Titulaire du compte</dt>
        <dd class="mt-0.5 text-[0.95rem] font-semibold leading-snug text-slate-900">{{ compte.titulaire }}</dd>
      </div>
      <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 px-4 py-3.5 @4xl/page:px-6">
        <div class="min-w-0">
          <dt class="text-[0.85rem] text-slate-600">Numéro de compte</dt>
          <dd class="mt-0.5 text-[1.05rem] font-semibold leading-snug tabular-nums text-slate-900">{{ compte.numero }}</dd>
        </div>
        <Button variant="outline" size="sm" class="max-sm:h-10 max-sm:w-full" aria-label="Copier le numéro de compte" @click="copier"><component :is="copie ? Check : Copy" />{{ copie ? 'Copié' : 'Copier' }}</Button>
      </div>
    </dl>
  </section>
</template>
