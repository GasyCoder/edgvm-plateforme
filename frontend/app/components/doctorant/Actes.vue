<script setup lang="ts">
import { Download, FileBadge, FilePlus2, Printer, Send } from '@lucide/vue'
import type { Component } from 'vue'
import { Button } from '@/components/ui/button'
import { Skeleton } from '@/components/ui/skeleton'
import type { Acte, DemandeDocument, Pagine } from '~/types'

/**
 * « Mes actes » : ouvrir ses attestations et fiches signées, demander un document et suivre ses demandes.
 * Les deux parties sont côte à côte sur grand écran, en onglets en dessous (« ?onglet=demandes »).
 */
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

const { data: demandes, refresh } = useAsyncData('mes-demandes', () => api<{ data: DemandeDocument[] }>('/api/demandes-documents').then(r => r.data), { lazy: true, default: () => [] as DemandeDocument[] })
const enCours = computed(() => demandes.value.filter(d => d.statut === 'en_attente' || d.statut === 'prete').length)
const formulaire = ref<{ ouvrir: () => void } | null>(null)

type Onglet = 'actes' | 'demandes'
const route = useRoute()
const onglet = computed<Onglet>({
  get: () => route.query.onglet === 'demandes' ? 'demandes' : 'actes',
  set: valeur => navigateTo({ query: valeur === 'demandes' ? { onglet: valeur } : {} }, { replace: true }),
})
const onglets = computed<Array<{ valeur: Onglet, libelle: string, icone: Component }>>(() => [
  { valeur: 'actes', libelle: data.value?.meta.total ? `Mes actes (${data.value.meta.total})` : 'Mes actes', icone: FileBadge },
  { valeur: 'demandes', libelle: enCours.value ? `Mes demandes (${enCours.value})` : 'Mes demandes', icone: Send },
])
function envoyee() {
  refresh()
  onglet.value = 'demandes'
}
const nom = (acte: Acte) => acte.modele?.nom ?? acte.titre
</script>

<template>
  <div>
    <AppTitre icone="actes" titre="Mes actes" texte="Vos attestations et fiches signées par l'École.">
      <template #action>
        <Button class="h-10 flex-none px-5 max-sm:hidden" @click="formulaire?.ouvrir()"><FilePlus2 /> Demander un document</Button>
      </template>
    </AppTitre>
    <Button class="mb-3 h-11 w-full sm:hidden" @click="formulaire?.ouvrir()"><FilePlus2 /> Demander un document</Button>
    <AppSegments v-model="onglet" :options="onglets" libelle="Actes ou demandes" class="mb-5 @4xl/page:hidden" />

    <div class="grid border-gray-200 @4xl/page:grid-cols-[minmax(0,1fr)_minmax(0,24rem)] @4xl/page:border-t @6xl/page:grid-cols-[minmax(0,1fr)_minmax(0,27rem)]">
      <section class="min-w-0 @4xl/page:border-e @4xl/page:border-gray-200 @4xl/page:pe-7 @4xl/page:pt-5" :class="onglet === 'actes' ? '' : '@max-4xl/page:hidden'" aria-label="Mes actes">
        <div class="mb-3 flex min-h-9 items-center justify-between gap-3 @max-4xl/page:justify-end" :class="valides.length > 1 ? '' : '@max-4xl/page:hidden'">
          <h2 class="text-base font-semibold text-slate-800 @max-4xl/page:hidden">Actes délivrés <span v-if="data?.meta.total" class="font-normal text-slate-500">({{ data.meta.total }})</span></h2>
          <a v-if="valides.length > 1" :href="toutEnUn" target="_blank" rel="noopener" class="inline-flex h-9 items-center gap-2 rounded-full px-3 text-sm font-medium text-brand-800 outline-none hover:bg-brand-50 focus-visible:ring-2 focus-visible:ring-brand-500"><Printer class="size-4" aria-hidden="true" /> Tout ouvrir en un seul PDF</a>
        </div>

        <div v-if="status === 'pending' && !data" class="grid gap-4" aria-busy="true"><Skeleton v-for="n in 2" :key="n" class="h-36 rounded-xl" /></div>
        <p v-else-if="error" class="text-sm text-destructive">{{ messageErreur(error) }}</p>
        <AppVide v-else-if="!groupes.length" icone="actes" titre="Aucun acte" texte="Les actes délivrés par l'École apparaîtront ici." />
        <template v-else>
          <div class="carte-app @container overflow-hidden">
            <template v-for="([annee, actes], g) in groupes" :key="annee">
              <h3 class="bandeau-app" :class="g ? 'border-t border-gray-200' : ''">{{ annee }}</h3>
              <ul class="divide-y divide-gray-200">
                <li v-for="acte in actes" :key="acte.id" class="relative flex items-center gap-3.5 px-4 py-3 transition-colors hover:bg-gray-50" :class="acte.annule_le ? 'bord-gauche etat-alerte' : ''">
                  <AppFichier nom="acte.pdf" :pale="!!acte.annule_le" />
                  <div class="min-w-0 flex-1 @2xl:grid @2xl:grid-cols-[minmax(0,1fr)_11.5rem_9.5rem] @2xl:items-center">
                    <div class="min-w-0 @2xl:pe-4">
                      <a :href="acte.url_pdf" target="_blank" rel="noopener" class="text-[0.95rem] font-medium leading-snug outline-none after:absolute after:inset-0 focus-visible:after:ring-2 focus-visible:after:ring-inset focus-visible:after:ring-brand-500" :class="acte.annule_le ? 'text-slate-500 line-through' : 'text-slate-800'" :aria-label="`Ouvrir ${nom(acte)}, n° ${acte.numero}`">{{ nom(acte) }}</a>
                      <p v-if="acte.annule_le" class="text-[0.8rem] text-destructive">Annulé{{ acte.motif_annulation ? ` : ${acte.motif_annulation}` : '' }}</p>
                    </div>
                    <p class="text-[0.8rem] tabular-nums text-slate-500 @2xl:border-s @2xl:border-gray-200 @2xl:px-4">N° {{ acte.numero }}</p>
                    <p class="text-[0.8rem] text-slate-500 @2xl:border-s @2xl:border-gray-200 @2xl:px-4">{{ formaterDate(acte.delivre_le) }}</p>
                  </div>
                  <a v-if="!acte.annule_le" :href="acte.url_pdf" download class="bouton-rond relative z-10 -me-1.5" :aria-label="`Télécharger ${nom(acte)}, n° ${acte.numero}`" title="Télécharger"><Download class="size-[1.15rem]" aria-hidden="true" /></a>
                  <span v-else class="size-10 flex-none -me-1.5 hidden @2xl:block" aria-hidden="true" />
                </li>
              </ul>
            </template>
          </div>
          <PaginationSimple v-if="data && data.meta.last_page > 1" class="mt-4" :meta="data.meta" @page="p => page = p" />
        </template>
      </section>

      <section class="min-w-0 @4xl/page:ps-7 @4xl/page:pt-5" :class="onglet === 'demandes' ? '' : '@max-4xl/page:hidden'" aria-label="Mes demandes">
        <h2 class="mb-3 flex min-h-9 items-center text-base font-semibold text-slate-800 @max-4xl/page:hidden">Mes demandes</h2>
        <DoctorantDemandes :demandes="demandes" @change="refresh()" />
      </section>
    </div>

    <DoctorantDemandeFormulaire ref="formulaire" @envoyee="envoyee" />
  </div>
</template>
