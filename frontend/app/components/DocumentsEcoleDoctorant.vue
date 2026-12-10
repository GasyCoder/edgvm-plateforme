<script setup lang="ts">
import { Download, ExternalLink, FileText } from '@lucide/vue'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import type { DocumentEcole } from '~/types'

/** Espace du doctorant : documents de l'École à consulter ou télécharger (charte de thèse, fiche d'inscription...). */
const api = useApi()
const { data } = useAsyncData('documents-ecole-doctorant', () => api<{ data: DocumentEcole[] }>('/api/documents-ecole'), { lazy: true })
const documents = computed(() => data.value?.data ?? [])
</script>

<template>
  <Card v-if="documents.length">
    <CardHeader>
      <CardTitle>Documents de l'École</CardTitle>
      <CardDescription>Charte de thèse, fiche d'inscription et formulaires à conserver.</CardDescription>
    </CardHeader>
    <CardContent>
      <ul class="divide-y">
        <li v-for="d in documents" :key="d.id" class="flex items-center gap-3 py-2.5">
          <FileText class="size-5 flex-none text-slate-400" />
          <div class="min-w-0 flex-1">
            <p class="text-sm font-medium text-slate-800">{{ d.titre }}</p>
            <p v-if="d.description" class="text-xs text-slate-500">{{ d.description }}</p>
          </div>
          <Button v-if="d.affichable" variant="ghost" size="icon-sm" class="text-slate-500 hover:text-brand-700" as-child>
            <a :href="`${d.url}?afficher=1`" target="_blank" rel="noopener" :aria-label="`Ouvrir ${d.titre}`" title="Ouvrir"><ExternalLink /></a>
          </Button>
          <Button variant="ghost" size="icon-sm" class="text-slate-500 hover:text-brand-700" as-child>
            <a :href="d.url" :aria-label="`Télécharger ${d.titre}`" title="Télécharger"><Download /></a>
          </Button>
        </li>
      </ul>
    </CardContent>
  </Card>
</template>
