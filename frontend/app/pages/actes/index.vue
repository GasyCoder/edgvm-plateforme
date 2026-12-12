<script setup lang="ts">
const { estDoctorant } = useAuth()
useHead({ title: estDoctorant.value ? 'Mes actes' : 'Actes administratifs' })
</script>

<template>
  <DoctorantActes v-if="estDoctorant" />
  <ListeActes v-else />
</template>
