<script setup lang="ts">
/** Fichier tel qu'on le voit sur un téléphone : feuille au coin plié et bandeau de couleur selon le format. */
const props = defineProps<{ nom?: string, type?: string, pale?: boolean }>()

const u = `f${useId().replace(/[^a-zA-Z0-9]/g, '')}`
const extension = computed(() => {
  if (props.nom?.includes('.')) return props.nom.split('.').pop()!.slice(0, 4).toUpperCase()
  if (props.type === 'application/pdf') return 'PDF'
  return props.type?.startsWith('image/') ? 'IMG' : 'DOC'
})
const couleur = computed(() => {
  if (props.pale) return '#98a3ae'
  if (extension.value === 'PDF') return '#d8342c'
  if (['JPG', 'JPEG', 'PNG', 'WEBP', 'IMG'].includes(extension.value)) return '#1f8a5b'
  if (['XLS', 'XLSX', 'CSV'].includes(extension.value)) return '#1d7044'
  if (['DOC', 'DOCX'].includes(extension.value)) return '#2566c4'
  return '#6a7582'
})
</script>

<template>
  <svg viewBox="0 0 40 48" xmlns="http://www.w3.org/2000/svg" class="h-12 w-10 flex-none drop-shadow-[0_1px_2px_rgb(15_23_42/0.22)]" aria-hidden="true">
    <defs>
      <linearGradient :id="`${u}a`" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#fff" /><stop offset="1" stop-color="#eaeef3" /></linearGradient>
      <linearGradient :id="`${u}b`" x1="0" y1="1" x2="1" y2="0"><stop offset="0" stop-color="#b9c4d0" /><stop offset="1" stop-color="#eef2f6" /></linearGradient>
    </defs>
    <path d="M4 5a3 3 0 0 1 3-3h18l11 11v30a3 3 0 0 1-3 3H7a3 3 0 0 1-3-3z" :fill="`url(#${u}a)`" stroke="#c8d1db" stroke-width=".7" />
    <path d="M25 2l11 11h-8a3 3 0 0 1-3-3z" :fill="`url(#${u}b)`" />
    <path d="M10 13h9M10 18h20M10 22.500h20" stroke="#b7c2ce" stroke-width="1.6" stroke-linecap="round" />
    <rect x="1" y="28" width="30" height="12" rx="2.5" :fill="couleur" />
    <text x="16" y="36.8" text-anchor="middle" :font-size="extension.length > 3 ? 7 : 8" font-weight="800" letter-spacing=".3" fill="#fff">{{ extension }}</text>
  </svg>
</template>
