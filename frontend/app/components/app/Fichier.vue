<script setup lang="ts">
/** Fichier : feuille à plat, de la couleur de son format. */
const props = defineProps<{ nom?: string, type?: string, pale?: boolean }>()

const extension = computed(() => {
  if (props.nom?.includes('.')) return props.nom.split('.').pop()!.slice(0, 4).toUpperCase()
  if (props.type === 'application/pdf') return 'PDF'
  return props.type?.startsWith('image/') ? 'IMG' : 'DOC'
})
const couleur = computed(() => {
  if (props.pale) return '#8a949d'
  if (extension.value === 'PDF') return '#c5372c'
  if (['JPG', 'JPEG', 'PNG', 'WEBP', 'IMG'].includes(extension.value)) return '#267058'
  if (['DOC', 'DOCX'].includes(extension.value)) return '#2b62b5'
  return '#5f6b75'
})
</script>

<template>
  <svg viewBox="0 0 32 40" xmlns="http://www.w3.org/2000/svg" class="h-10 w-8 flex-none" aria-hidden="true">
    <path d="M3 0h18l11 11v26a3 3 0 0 1-3 3H3a3 3 0 0 1-3-3V3a3 3 0 0 1 3-3z" :fill="couleur" />
    <path d="M21 0l11 11h-9a2 2 0 0 1-2-2z" fill="#fff" fill-opacity=".4" />
    <text x="16" y="29" text-anchor="middle" :font-size="extension.length > 3 ? 8.5 : 10" font-weight="600" fill="#fff">{{ extension }}</text>
  </svg>
</template>
