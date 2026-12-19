<script setup lang="ts">
import { Download, ExternalLink, FileText } from '@lucide/vue'
import { Button } from '@/components/ui/button'
import { Skeleton } from '@/components/ui/skeleton'
import type { DocumentEcole, DocumentsNiveau } from '~/types'

/*
 * Documents, une vue par rôle. Doctorant : sa fiche d'inscription remplie, les pièces de son niveau, les documents pour tous, les
 * programmes et la liste de son niveau, puis les archives (les actes individuels restent dans « Mes actes »). Administration : gestion des fichiers.
 * Membre d'équipe : les documents visibles.
 */
definePageMeta({ roles: ['doctorant', 'membre_ead', 'super_admin'] })
useHead({ title: 'Documents' })

const api = useApi()
const { estDoctorant, estSuperAdmin } = useAuth()
const { data, status, error } = useDonnees('documents-ecole', () => api<{ data: DocumentEcole[], meta?: { niveaux: string[] } }>('/api/documents-ecole'), { immediate: !estSuperAdmin.value })
const documents = computed(() => data.value?.data)
const { data: deMonNiveau, status: statutNiveau, error: erreurNiveau } = useDonnees('documents-niveau', () => api<{ data: DocumentsNiveau }>('/api/documents-niveau'), { immediate: estDoctorant.value })
const publicDe = (d: DocumentEcole) => d.niveaux.length ? `Inscription en ${d.niveaux.join(', ')}` : ''
const enChargement = computed(() => (status.value === 'pending' && !documents.value) || (statutNiveau.value === 'pending' && !deMonNiveau.value))

/** « PDF, 526 Ko » */
function format(d: DocumentEcole): string {
  const extension = d.nom_original.includes('.') ? d.nom_original.split('.').pop()!.toUpperCase() : ''
  return [extension, formaterTaille(d.taille)].filter(Boolean).join(', ')
}
</script>

<template>
  <div v-if="estDoctorant">
    <AppTitre icone="documents" titre="Documents" :texte="deMonNiveau?.data.fiche ? `Votre fiche d'inscription, les pièces à fournir et les documents de l'École.` : `Les documents de l'École et les programmes de vos séances.`" />
    <div v-if="enChargement" class="grid gap-6" aria-busy="true"><Skeleton class="h-40 rounded-xl" /><Skeleton class="h-48 rounded-xl" /><Skeleton class="h-32 rounded-xl" /></div>
    <template v-else>
      <p v-if="error || erreurNiveau" class="mb-5 px-1 text-sm text-destructive">{{ messageErreur(error || erreurNiveau) }}</p>
      <DoctorantDocuments v-if="documents || deMonNiveau" :documents="documents ?? []" :niveaux="data?.meta?.niveaux ?? []" :niveau="deMonNiveau?.data" />
    </template>
  </div>

  <DocumentsEcole v-else-if="estSuperAdmin" />

  <div v-else>
    <EnTetePage icone="documents" titre="Documents" description="Charte de thèse, pièces d'inscription et formulaires de l'École, à télécharger." />

    <SqueletteListe v-if="status === 'pending' && !documents" :lignes="3" />

    <p v-else-if="!documents?.length" class="rounded-lg border bg-white p-6 text-center text-sm text-slate-500">
      Aucun document pour le moment.
    </p>

    <ul v-else class="divide-y overflow-hidden rounded-lg border bg-white">
      <li v-for="d in documents" :key="d.id" class="flex items-center gap-3 p-4">
        <FileText class="size-5 flex-none text-slate-400" />
        <div class="min-w-0 flex-1">
          <p class="text-sm font-medium text-slate-800">{{ d.titre }}</p>
          <p class="text-xs text-slate-500">
            <span v-if="publicDe(d)" class="font-medium text-brand-800">{{ publicDe(d) }} · </span><span v-if="d.description">{{ d.description }} · </span>{{ format(d) }}
          </p>
        </div>
        <Button v-if="d.affichable" variant="ghost" size="icon-sm" class="text-slate-500 hover:text-brand-700" as-child>
          <a :href="`${d.url}?afficher=1`" target="_blank" rel="noopener" :aria-label="`Ouvrir ${d.titre}`" title="Ouvrir"><ExternalLink /></a>
        </Button>
        <Button variant="outline" size="sm" as-child>
          <a :href="d.url" :aria-label="`Télécharger ${d.titre}`"><Download /><span class="max-sm:sr-only">Télécharger</span></a>
        </Button>
      </li>
    </ul>
  </div>
</template>
