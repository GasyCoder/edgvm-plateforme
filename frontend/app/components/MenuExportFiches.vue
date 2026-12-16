<script setup lang="ts">
import { ChevronDown, Download, FileText, FileType } from '@lucide/vue'
import { Button } from '@/components/ui/button'
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu'

/**
 * Export des fiches d'évaluation remplies (Évaluations), en PDF ou en Word modifiable :
 * des lignes choisies (`ids`), ou de tout l'onglet avec ses filtres (`filtres`).
 */
const props = defineProps<{
  public: 'doctorants' | 'candidats'
  ids?: number[]
  filtres?: Record<string, string | undefined>
  nombre?: number
  /** Bouton réduit à son icône, pour une ligne : nom de la personne */
  personne?: string
}>()

function lien(format: 'pdf' | 'docx') {
  const query = new URLSearchParams()
  if (props.ids) props.ids.forEach(id => query.append('ids[]', String(id)))
  else {
    query.set('tous', '1')
    Object.entries(props.filtres ?? {}).forEach(([cle, valeur]) => { if (valeur) query.set(cle, valeur) })
  }
  return `/telechargements/evaluations/${props.public}.${format}?${query}`
}
</script>

<template>
  <DropdownMenu>
    <DropdownMenuTrigger as-child>
      <Button v-if="personne" variant="ghost" size="icon-sm" class="text-slate-500" :aria-label="`Exporter la fiche de ${personne}`" title="Exporter la fiche (PDF ou Word)"><Download /></Button>
      <Button v-else :size="ids ? 'sm' : 'default'" variant="outline"><Download /> Exporter<template v-if="nombre"> ({{ nombre }})</template> <ChevronDown class="text-slate-400" /></Button>
    </DropdownMenuTrigger>
    <DropdownMenuContent align="end" class="w-56">
      <DropdownMenuItem as-child><a :href="lien('pdf')" target="_blank" rel="noopener"><FileText /> PDF, à imprimer</a></DropdownMenuItem>
      <DropdownMenuItem as-child><a :href="lien('docx')" target="_blank" rel="noopener"><FileType /> Word (docx), modifiable</a></DropdownMenuItem>
    </DropdownMenuContent>
  </DropdownMenu>
</template>
