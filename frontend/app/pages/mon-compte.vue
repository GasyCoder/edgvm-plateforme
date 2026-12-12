<script setup lang="ts">
useHead({ title: 'Mon compte' })
const { estDoctorant } = useAuth()
</script>

<template>
  <DoctorantCompte v-if="estDoctorant" />
  <FicheCompte v-else />
</template>
