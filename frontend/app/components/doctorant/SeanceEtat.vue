<script setup lang="ts">
import type { Seance } from '~/types'

/** Étiquette d'une séance pour un doctorant : annulée, dans combien de jours, ou le résultat de son passage une fois passée. */
const props = defineProps<{ seance: Seance }>()
const { utilisateur } = useAuth()

const etat = computed(() => {
  const s = props.seance
  if (s.statut === 'annulee') return { texte: 'Annulée', classe: 'bg-red-50 text-destructive' }
  if (s.date >= new Date().toLocaleDateString('sv-SE')) return { texte: formaterDelai(s.date), classe: 'bg-brand-100 text-brand-800' }
  const passage = s.passages?.find(p => p.doctorant.id === utilisateur.value?.doctorant_id) ?? (s.passages?.length === 1 ? s.passages[0] : undefined)
  if (passage?.mention_libelle) return { texte: `Mention ${passage.mention_libelle}`, classe: 'bg-leaf-50 text-leaf-600' }
  if (passage?.proces_verbal?.en_attente) return { texte: 'Résultat en attente', classe: 'bg-sun-100 text-sun-700' }
  if (passage?.proces_verbal?.avis_comite_libelle) return { texte: passage.proces_verbal.avis_comite_libelle, classe: classeAvis(passage.proces_verbal.avis_comite) }
  return { texte: 'Terminée', classe: 'bg-gray-100 text-slate-600' }
})
</script>

<template>
  <span class="inline-flex rounded-full px-2.5 py-1 text-[0.8rem] font-semibold leading-tight" :class="etat.classe">{{ etat.texte }}</span>
</template>
