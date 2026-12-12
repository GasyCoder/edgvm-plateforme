<script setup lang="ts">
import { Printer } from '@lucide/vue'
import { Button } from '@/components/ui/button'
import { Skeleton } from '@/components/ui/skeleton'
import type { Acte, Pagine } from '~/types'

/** « Mes actes » : demander un document, suivre ses demandes, ouvrir ses attestations et fiches signées. */
const api = useApi()
const page = ref(1)
const { data, status, error } = useAsyncData('mes-actes', () => api<Pagine<Acte>>('/api/actes', { query: { page: page.value } }), { lazy: true, watch: [page] })

/* Par année universitaire, dans l'ordre reçu (le plus récent en tête) */
const groupes = computed(() => {
  const parAnnee = new Map<string, Acte[]>()
  for (const acte of data.value?.data ?? []) {
    const cle = acte.annee || 'Autres actes'
    parAnnee.set(cle, [...(parAnnee.get(cle) ?? []), acte])
  }
  return [...parAnnee.entries()]
})
const valides = computed(() => (data.value?.data ?? []).filter(a => !a.annule_le))
const toutEnUn = computed(() => `/telechargements/actes.pdf?${valides.value.map(a => `ids[]=${a.id}`).join('&')}`)
</script>

<template>
  <div>
    <AppTitre icone="actes" titre="Mes actes" texte="Vos attestations et fiches signées par l'École." />

    <div class="grid gap-7 lg:grid-cols-[minmax(0,1fr)_minmax(0,24rem)] lg:items-start">
      <DemandesDocumentsDoctorant class="lg:order-2" />

      <div class="grid gap-6">
        <div v-if="status === 'pending' && !data" class="grid gap-4" aria-busy="true"><Skeleton v-for="n in 2" :key="n" class="h-36 rounded-2xl" /></div>
        <p v-else-if="error" class="px-1 text-sm text-destructive">{{ messageErreur(error) }}</p>
        <AppVide v-else-if="!groupes.length" icone="actes" titre="Aucun acte" texte="Les actes délivrés par l'École apparaîtront ici." />
        <template v-else>
          <div class="grid gap-6" :class="groupes.length > 1 ? 'xl:grid-cols-2 xl:items-start' : ''">
            <AppGroupe v-for="([annee, actes]) in groupes" :key="annee" :titre="annee">
              <AppLigne v-for="acte in actes" :key="acte.id" :href="acte.url_pdf" :aria-label="`Ouvrir ${acte.modele?.nom ?? acte.titre}, n° ${acte.numero}`">
                <template #avant><AppFichier nom="acte.pdf" :pale="!!acte.annule_le" class="my-2.5" /></template>
                <span class="block text-[0.95rem] font-semibold leading-snug" :class="acte.annule_le ? 'text-slate-500 line-through' : 'text-slate-800'">{{ acte.modele?.nom ?? acte.titre }}</span>
                <span class="mt-0.5 block text-[0.8rem] text-slate-500">{{ formaterDate(acte.delivre_le) }}</span>
                <span class="block text-[0.8rem] tabular-nums text-slate-500">N° {{ acte.numero }}</span>
                <span v-if="acte.annule_le" class="block text-[0.8rem] font-semibold text-destructive">Annulé{{ acte.motif_annulation ? ` : ${acte.motif_annulation}` : '' }}</span>
              </AppLigne>
            </AppGroupe>
          </div>

          <div class="flex flex-wrap items-center justify-center gap-3">
            <Button v-if="valides.length > 1" variant="outline" class="bg-white" as-child><a :href="toutEnUn" target="_blank" rel="noopener"><Printer /> Tout ouvrir en un seul PDF</a></Button>
            <PaginationSimple v-if="data && data.meta.last_page > 1" :meta="data.meta" @page="p => page = p" />
          </div>
        </template>
      </div>
    </div>
  </div>
</template>
