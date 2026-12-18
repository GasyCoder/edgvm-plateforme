<script setup lang="ts">
import { ChevronDown, Download, FileText, FileType, ListOrdered, Mail } from '@lucide/vue'
import { Button } from '@/components/ui/button'
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu'

/**
 * Export des fiches d'évaluation remplies (Évaluations), en PDF ou en Word modifiable :
 * des lignes choisies (`ids`), ou de tout l'onglet avec ses filtres (`filtres`).
 * Candidats : aussi la lettre d'admission en première année des admis (`lettres` : leurs présentations, ou `tous` pour l'onglet).
 */
const props = defineProps<{
  public: 'doctorants' | 'candidats'
  ids?: number[]
  filtres?: Record<string, string | undefined>
  nombre?: number
  /** Bouton réduit à son icône, pour une ligne : nom de la personne */
  personne?: string
  lettres?: number[] | 'tous'
  /** Propose aussi la liste des doctorants (DialogueListe) */
  liste?: boolean
}>()
const emit = defineEmits<{ liste: [] }>()

function lien(format: 'pdf' | 'docx', document: string = props.public, ids: number[] | undefined = props.ids) {
  const query = new URLSearchParams()
  if (ids) ids.forEach(id => query.append('ids[]', String(id)))
  else {
    query.set('tous', '1')
    Object.entries(props.filtres ?? {}).forEach(([cle, valeur]) => { if (valeur) query.set(cle, valeur) })
  }
  return `/telechargements/evaluations/${document}.${format}?${query}`
}

const avecLettres = computed(() => props.public === 'candidats' && (props.lettres === 'tous' || (props.lettres?.length ?? 0) > 0))
const lienLettre = (format: 'pdf' | 'docx') => lien(format, 'lettres-admission', props.lettres === 'tous' ? undefined : props.lettres)
const nombreLettres = computed(() => Array.isArray(props.lettres) && props.lettres.length > 1 ? ` (${props.lettres.length})` : '')
</script>

<template>
  <DropdownMenu>
    <DropdownMenuTrigger as-child>
      <Button v-if="personne" variant="ghost" size="icon-sm" class="text-slate-500" :aria-label="`Exporter la fiche de ${personne}`" :title="avecLettres ? 'Exporter la fiche ou la lettre d\'admission (PDF ou Word)' : 'Exporter la fiche (PDF ou Word)'"><Download /></Button>
      <Button v-else :size="ids ? 'sm' : 'default'" variant="outline"><Download /> Exporter<template v-if="nombre"> ({{ nombre }})</template> <ChevronDown class="text-slate-400" /></Button>
    </DropdownMenuTrigger>
    <DropdownMenuContent align="end" :class="liste ? 'w-72' : 'w-60'">
      <template v-if="liste">
        <DropdownMenuItem @select="emit('liste')"><ListOrdered /> Liste des doctorants, PDF ou Excel</DropdownMenuItem>
        <DropdownMenuSeparator v-if="ids || nombre" />
      </template>
      <template v-if="ids || nombre || !liste">
        <DropdownMenuLabel v-if="avecLettres || liste" class="text-xs font-semibold text-slate-500">{{ liste ? 'Fiches d\'évaluation' : 'Fiche d\'évaluation' }}</DropdownMenuLabel>
        <DropdownMenuItem as-child><a :href="lien('pdf')" target="_blank" rel="noopener"><FileText /> PDF, à imprimer</a></DropdownMenuItem>
        <DropdownMenuItem as-child><a :href="lien('docx')" target="_blank" rel="noopener"><FileType /> Word (docx), modifiable</a></DropdownMenuItem>
      </template>
      <template v-if="avecLettres">
        <DropdownMenuSeparator />
        <DropdownMenuLabel class="text-xs font-semibold text-slate-500">Lettre d'admission en 1<sup>re</sup> année{{ nombreLettres }}</DropdownMenuLabel>
        <DropdownMenuItem as-child><a :href="lienLettre('pdf')" target="_blank" rel="noopener"><Mail /> PDF, à imprimer</a></DropdownMenuItem>
        <DropdownMenuItem as-child><a :href="lienLettre('docx')" target="_blank" rel="noopener"><FileType /> Word (docx), modifiable</a></DropdownMenuItem>
      </template>
    </DropdownMenuContent>
  </DropdownMenu>
</template>
