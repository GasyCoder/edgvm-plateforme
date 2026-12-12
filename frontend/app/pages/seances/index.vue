<script setup lang="ts">
definePageMeta({ roles: ['super_admin', 'membre_ead', 'doctorant'] })
const { estDoctorant } = useAuth()
useHead({ title: estDoctorant.value ? 'Mes séances' : 'Séances' })
</script>

<template>
  <DoctorantSeances v-if="estDoctorant" />
  <ListeSeances v-else />
</template>
