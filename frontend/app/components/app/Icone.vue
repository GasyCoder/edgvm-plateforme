<script setup lang="ts">
/**
 * Icônes réalistes des pages (espace doctorant et administration), dessinées pour l'École (objets en relief, comme sur un téléphone).
 * « date » (AAAA-MM-JJ) : jour affiché par le calendrier, aujourd'hui par défaut.
 */
export type NomIcone = 'accueil' | 'dossier' | 'paiements' | 'seances' | 'actes' | 'documents' | 'compte' | 'evaluations' | 'membres' | 'tableau' | 'doctorants' | 'candidats' | 'equipes' | 'annees' | 'anomalies' | 'utilisateurs' | 'parametres' | 'messages'
const props = defineProps<{ nom: NomIcone, date?: string | null }>()

/* Identifiants propres à chaque icône : les dégradés ne se mélangent pas dans la page. */
const u = `i${useId().replace(/[^a-zA-Z0-9]/g, '')}`
const url = (cle: string) => `url(#${u}${cle})`

const FONDS: Record<NomIcone, [string, string]> = {
  accueil: ['#8fd0f5', '#3b86c4'],
  dossier: ['#4cc08d', '#0f5f43'],
  paiements: ['#51647a', '#1a2430'],
  seances: ['#ffffff', '#e9ecf1'],
  actes: ['#62b0fb', '#1a58b8'],
  documents: ['#ffb65c', '#ea6a1e'],
  compte: ['#f5f7f9', '#bcc5cf'],
  evaluations: ['#5cc4c9', '#17707f'],
  membres: ['#e9eef3', '#b4c0cc'],
  tableau: ['#5a7fb8', '#1f3a66'],
  doctorants: ['#5fbf8f', '#14563f'],
  candidats: ['#ffcf70', '#e0861f'],
  equipes: ['#a9dcf2', '#4a94c2'],
  annees: ['#f08a7d', '#b8362c'],
  anomalies: ['#fff3cf', '#f3cf7a'],
  utilisateurs: ['#74c6d6', '#1f6c86'],
  parametres: ['#8793a1', '#3a4552'],
  messages: ['#8fb3f5', '#3c5fbf'],
}

const jour = computed(() => props.date ? new Date(`${props.date}T00:00:00`) : new Date())
const mois = computed(() => jour.value.toLocaleDateString('fr-FR', { month: 'short' }).replace('.', '').slice(0, 4).toUpperCase())
const DENTS = [0, 45, 90, 135, 180, 225, 270, 315]
</script>

<template>
  <svg viewBox="0 0 64 64" xmlns="http://www.w3.org/2000/svg" class="icone-app block flex-none" aria-hidden="true">
    <defs>
      <linearGradient :id="`${u}fond`" x1="0" y1="0" x2="0" y2="1"><stop offset="0" :stop-color="FONDS[nom][0]" /><stop offset="1" :stop-color="FONDS[nom][1]" /></linearGradient>
      <linearGradient :id="`${u}reflet`" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#fff" stop-opacity=".55" /><stop offset=".35" stop-color="#fff" stop-opacity=".08" /><stop offset="1" stop-color="#000" stop-opacity=".16" /></linearGradient>
      <linearGradient :id="`${u}papier`" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#ffffff" /><stop offset="1" stop-color="#e6ebf1" /></linearGradient>
      <filter :id="`${u}ombre`" x="-30%" y="-30%" width="160%" height="170%"><feDropShadow dx="0" dy="1.6" stdDeviation="1.5" flood-color="#000" flood-opacity=".32" /></filter>
      <filter :id="`${u}fine`" x="-30%" y="-30%" width="160%" height="170%"><feDropShadow dx="0" dy=".7" stdDeviation=".6" flood-color="#000" flood-opacity=".3" /></filter>
      <clipPath :id="`${u}forme`"><rect width="64" height="64" rx="15" /></clipPath>

      <template v-if="nom === 'accueil'">
        <linearGradient :id="`${u}a`" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#e2664f" /><stop offset="1" stop-color="#ab3524" /></linearGradient>
        <linearGradient :id="`${u}b`" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#b87a4b" /><stop offset="1" stop-color="#7a4522" /></linearGradient>
      </template>
      <template v-else-if="nom === 'dossier'">
        <linearGradient :id="`${u}a`" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#e8a52c" /><stop offset="1" stop-color="#b87412" /></linearGradient>
        <linearGradient :id="`${u}b`" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#ffe08a" /><stop offset=".5" stop-color="#fcc748" /><stop offset="1" stop-color="#eda321" /></linearGradient>
      </template>
      <template v-else-if="nom === 'paiements'">
        <linearGradient :id="`${u}a`" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#b87a4b" /><stop offset=".45" stop-color="#94592f" /><stop offset="1" stop-color="#683a1b" /></linearGradient>
        <linearGradient :id="`${u}b`" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#9be3ae" /><stop offset="1" stop-color="#3f9f5f" /></linearGradient>
        <linearGradient :id="`${u}c`" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#c98a59" /><stop offset="1" stop-color="#84502b" /></linearGradient>
        <radialGradient :id="`${u}d`" cx=".35" cy=".3" r=".8"><stop offset="0" stop-color="#fff6cf" /><stop offset=".5" stop-color="#f1c440" /><stop offset="1" stop-color="#a97908" /></radialGradient>
      </template>
      <template v-else-if="nom === 'seances'">
        <linearGradient :id="`${u}a`" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#ff6f61" /><stop offset="1" stop-color="#d9302a" /></linearGradient>
        <linearGradient :id="`${u}b`" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#8b95a1" /><stop offset=".45" stop-color="#f4f6f8" /><stop offset="1" stop-color="#79838f" /></linearGradient>
      </template>
      <template v-else-if="nom === 'actes'">
        <linearGradient :id="`${u}a`" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#fffef9" /><stop offset="1" stop-color="#f4e9cc" /></linearGradient>
        <radialGradient :id="`${u}b`" cx=".35" cy=".28" r=".85"><stop offset="0" stop-color="#ff9184" /><stop offset=".5" stop-color="#dc3a31" /><stop offset="1" stop-color="#93160f" /></radialGradient>
        <linearGradient :id="`${u}c`" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#a81d16" /><stop offset="1" stop-color="#e04b41" /></linearGradient>
      </template>
      <template v-else-if="nom === 'documents'">
        <linearGradient :id="`${u}a`" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#4bc07f" /><stop offset="1" stop-color="#1b7a4b" /></linearGradient>
        <linearGradient :id="`${u}b`" x1="0" y1="1" x2="1" y2="0"><stop offset="0" stop-color="#c9d2dc" /><stop offset="1" stop-color="#f7f9fb" /></linearGradient>
      </template>
      <template v-else-if="nom === 'messages'">
        <linearGradient :id="`${u}a`" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#ffffff" /><stop offset="1" stop-color="#dde4ec" /></linearGradient>
        <linearGradient :id="`${u}b`" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#f3f6f9" /><stop offset="1" stop-color="#c9d3de" /></linearGradient>
      </template>
      <template v-else-if="nom === 'evaluations'">
        <linearGradient :id="`${u}a`" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#b87a4b" /><stop offset="1" stop-color="#7a4522" /></linearGradient>
        <linearGradient :id="`${u}b`" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#f4f6f8" /><stop offset="1" stop-color="#8b95a1" /></linearGradient>
        <linearGradient :id="`${u}c`" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#ffd65c" /><stop offset=".5" stop-color="#f7b92c" /><stop offset="1" stop-color="#d98f12" /></linearGradient>
      </template>
      <template v-else-if="nom === 'membres'">
        <linearGradient :id="`${u}a`" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#a5673c" /><stop offset=".5" stop-color="#875028" /><stop offset="1" stop-color="#643817" /></linearGradient>
        <linearGradient :id="`${u}b`" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#4b280f" /><stop offset=".6" stop-color="#7a4522" /><stop offset="1" stop-color="#5d3415" /></linearGradient>
        <linearGradient :id="`${u}c`" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#f3dfb4" /><stop offset="1" stop-color="#cfa767" /></linearGradient>
      </template>
      <template v-else-if="nom === 'tableau'">
        <linearGradient :id="`${u}a`" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#6ed29a" /><stop offset="1" stop-color="#238052" /></linearGradient>
        <linearGradient :id="`${u}b`" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#ffd978" /><stop offset="1" stop-color="#e39a1d" /></linearGradient>
        <linearGradient :id="`${u}c`" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#7fbcf2" /><stop offset="1" stop-color="#2b6cb5" /></linearGradient>
      </template>
      <template v-else-if="nom === 'doctorants'">
        <linearGradient :id="`${u}a`" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#465363" /><stop offset="1" stop-color="#19212b" /></linearGradient>
        <linearGradient :id="`${u}b`" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#39444f" /><stop offset="1" stop-color="#10161d" /></linearGradient>
        <linearGradient :id="`${u}c`" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#ffe08a" /><stop offset="1" stop-color="#d6930f" /></linearGradient>
      </template>
      <template v-else-if="nom === 'candidats'">
        <linearGradient :id="`${u}a`" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#7fb2d9" /><stop offset="1" stop-color="#33648f" /></linearGradient>
        <linearGradient :id="`${u}b`" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#4bc07f" /><stop offset="1" stop-color="#1b7a4b" /></linearGradient>
      </template>
      <template v-else-if="nom === 'equipes'">
        <linearGradient :id="`${u}a`" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#3f9a74" /><stop offset="1" stop-color="#14563f" /></linearGradient>
        <linearGradient :id="`${u}b`" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#b87a4b" /><stop offset="1" stop-color="#7a4522" /></linearGradient>
        <linearGradient :id="`${u}c`" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#d3dae2" /><stop offset="0.5" stop-color="#ffffff" /><stop offset="1" stop-color="#c3ccd6" /></linearGradient>
      </template>
      <template v-else-if="nom === 'annees'">
        <linearGradient :id="`${u}a`" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#3f9a74" /><stop offset="1" stop-color="#14563f" /></linearGradient>
        <linearGradient :id="`${u}b`" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#8b95a1" /><stop offset="0.45" stop-color="#f4f6f8" /><stop offset="1" stop-color="#79838f" /></linearGradient>
      </template>
      <template v-else-if="nom === 'anomalies'">
        <linearGradient :id="`${u}a`" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#ff8a6b" /><stop offset="1" stop-color="#cf2f22" /></linearGradient>
        <linearGradient :id="`${u}b`" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#ffe27a" /><stop offset="1" stop-color="#f5b21f" /></linearGradient>
      </template>
      <template v-else-if="nom === 'utilisateurs'">
        <linearGradient :id="`${u}a`" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#4c6f9e" /><stop offset="1" stop-color="#233c62" /></linearGradient>
        <linearGradient :id="`${u}b`" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#ffe597" /><stop offset="0.5" stop-color="#f3c23f" /><stop offset="1" stop-color="#b67f0c" /></linearGradient>
      </template>
      <template v-else-if="nom === 'parametres'">
        <linearGradient :id="`${u}a`" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#f7f9fb" /><stop offset="0.5" stop-color="#cbd3dc" /><stop offset="1" stop-color="#8d98a5" /></linearGradient>
        <linearGradient :id="`${u}b`" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#ffd978" /><stop offset="1" stop-color="#d9901a" /></linearGradient>
      </template>
      <template v-else>
        <linearGradient :id="`${u}a`" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#7fb2d9" /><stop offset="1" stop-color="#33648f" /></linearGradient>
        <linearGradient :id="`${u}b`" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#a5afba" /><stop offset=".5" stop-color="#6a7582" /><stop offset="1" stop-color="#3e4853" /></linearGradient>
        <clipPath :id="`${u}rond`"><circle cx="29" cy="29" r="17.5" /></clipPath>
      </template>
    </defs>

    <g :clip-path="url('forme')">
      <rect width="64" height="64" :fill="url('fond')" />

      <!-- Maison au toit de tuiles, sur une pelouse -->
      <template v-if="nom === 'accueil'">
        <path d="M0 50c10-4.5 21-6 32-6s22 1.5 32 6v14H0z" fill="#4fa866" />
        <rect x="42.5" y="14" width="5.5" height="12" rx=".8" fill="#9c4a38" />
        <g :filter="url('ombre')"><path d="M15.5 29 32 15l16.5 14v21a1.8 1.8 0 0 1-1.8 1.800H17.300a1.8 1.8 0 0 1-1.8-1.800z" :fill="url('papier')" /></g>
        <g :filter="url('ombre')"><path d="M30 11.200a3.1 3.1 0 0 1 4 0l20 17a2.7 2.7 0 0 1-3.5 4.100L32 16.7 13.5 32.300a2.7 2.7 0 0 1-3.5-4.100z" :fill="url('a')" /></g>
        <path d="M27 51.800V38.600a1.6 1.6 0 0 1 1.6-1.600h6.800a1.6 1.6 0 0 1 1.6 1.600v13.200z" :fill="url('b')" />
        <circle cx="34.6" cy="45" r=".9" fill="#ffe08a" />
        <g fill="#8cc8ee" stroke="#8796a6" stroke-width=".9"><rect x="18.8" y="35" width="5.6" height="6.6" rx=".7" /><rect x="39.6" y="35" width="5.6" height="6.6" rx=".7" /></g>
      </template>

      <!-- Chemise cartonnée et ses feuilles -->
      <template v-else-if="nom === 'dossier'">
        <g :filter="url('ombre')">
          <path d="M11 20.5a3.5 3.5 0 0 1 3.5-3.5h10.2c1 0 1.9.4 2.6 1.1l2.6 2.6c.4.4.9.6 1.4.6h18.2a3.5 3.5 0 0 1 3.5 3.5V45H11z" :fill="url('a')" />
        </g>
        <g :filter="url('fine')">
          <rect x="17" y="16.5" width="30" height="24" rx="1.6" fill="#f1f4f8" transform="rotate(3 32 28)" />
          <rect x="16" y="19" width="31" height="24" rx="1.6" :fill="url('papier')" transform="rotate(-2 32 30)" />
        </g>
        <path d="M20 23.2l14-.5M20.2 26.2l21-.7" stroke="#9fb0c2" stroke-width="1.3" stroke-linecap="round" />
        <g :filter="url('ombre')">
          <path d="M9.6 31.7A3.4 3.4 0 0 1 13 28h38a3.4 3.4 0 0 1 3.4 3.7l-1.3 14.9a3.6 3.6 0 0 1-3.6 3.3h-35a3.6 3.6 0 0 1-3.6-3.3z" :fill="url('b')" />
        </g>
        <path d="M12.2 29.4h39.6" stroke="#fff5cf" stroke-width="1" stroke-linecap="round" opacity=".9" />
        <rect x="22" y="35.5" width="20" height="8" rx="1.6" fill="#fffaf0" />
        <path d="M25 38.4h14M25 40.8h9" stroke="#c9942e" stroke-width="1.1" stroke-linecap="round" />
      </template>

      <!-- Portefeuille en cuir, billets et bouton doré -->
      <template v-else-if="nom === 'paiements'">
        <g :filter="url('fine')" transform="rotate(-7 32 24)">
          <rect x="15" y="13" width="31" height="17" rx="2" :fill="url('b')" />
          <rect x="17" y="15" width="27" height="13" rx="1" fill="none" stroke="#e7fbea" stroke-width=".9" opacity=".8" />
          <circle cx="30.5" cy="21" r="4" fill="#dff6e4" opacity=".85" />
        </g>
        <g :filter="url('fine')" transform="rotate(4 34 25)">
          <rect x="19" y="16" width="31" height="17" rx="2" fill="#f4d67c" />
          <rect x="21" y="18" width="27" height="13" rx="1" fill="none" stroke="#fff6d8" stroke-width=".9" />
          <circle cx="34.5" cy="22.5" r="3.4" fill="#fff6d8" />
        </g>
        <g :filter="url('ombre')">
          <path d="M9.5 28a5 5 0 0 1 5-5h35a5 5 0 0 1 5 5v17.5a5 5 0 0 1-5 5h-35a5 5 0 0 1-5-5z" :fill="url('a')" />
        </g>
        <path d="M10.6 27.6a4.4 4.4 0 0 1 4.2-3.6h34.4a4.4 4.4 0 0 1 4.2 3.6" fill="none" stroke="#e7b88d" stroke-width=".9" opacity=".75" />
        <rect x="12.4" y="25.9" width="39.2" height="21.7" rx="3.2" fill="none" stroke="#e9bf98" stroke-width=".85" stroke-dasharray="1.9 1.5" opacity=".8" />
        <g :filter="url('fine')"><path d="M42.5 31.5h13.2v11H42.5a5.5 5.5 0 0 1 0-11z" :fill="url('c')" /></g>
        <circle cx="43.6" cy="37" r="2.7" :fill="url('d')" stroke="#7c5605" stroke-width=".35" />
      </template>

      <!-- Calendrier à la date du prochain passage -->
      <template v-else-if="nom === 'seances'">
        <rect width="64" height="21" :fill="url('a')" />
        <rect y="20.4" width="64" height="1" fill="#000" opacity=".14" />
        <g v-for="x in [12.5, 51.5]" :key="x">
          <circle :cx="x" cy="8" r="2.5" fill="#8f1b15" />
          <rect :x="x - 1.4" y="-3" width="2.8" height="11.5" rx="1.4" :fill="url('b')" />
        </g>
        <text x="32" y="16.4" text-anchor="middle" font-size="9.5" font-weight="800" letter-spacing=".7" fill="#fff">{{ mois }}</text>
        <text x="32" y="51.5" text-anchor="middle" font-size="31" font-weight="700" letter-spacing="-1" fill="#232a33">{{ jour.getDate() }}</text>
      </template>

      <!-- Attestation signée et sceau de cire -->
      <template v-else-if="nom === 'actes'">
        <g :filter="url('ombre')"><rect x="10" y="12" width="44" height="33" rx="2.2" :fill="url('a')" /></g>
        <rect x="12.4" y="14.4" width="39.2" height="28.2" rx="1" fill="none" stroke="#c79a3a" stroke-width="1" />
        <rect x="14" y="16" width="36" height="25" rx=".6" fill="none" stroke="#dfc07c" stroke-width=".5" />
        <path d="M22 20.8h20" stroke="#1f5d46" stroke-width="2.3" stroke-linecap="round" />
        <path d="M18.5 26h27M18.5 29.3h27M18.5 32.6h16" stroke="#a7a48f" stroke-width="1.15" stroke-linecap="round" />
        <path d="M18.6 38c1.6-2.8 2.7-2.4 2.3-.8-.3 1.4.9 1.2 1.9-.1.9-1.2 1.7-.9 1.5.1-.2.8.9.8 2.1.1l2.5-.9" fill="none" stroke="#234f9e" stroke-width="1" stroke-linecap="round" />
        <g :filter="url('fine')">
          <path d="M37.6 43.5 35 56.4l4.7-2.7 3.5 3.9 1-12z" :fill="url('c')" />
          <path d="M47.4 43.5 50 56.4l-4.7-2.7-3.5 3.9-1-12z" :fill="url('c')" />
        </g>
        <g :filter="url('ombre')">
          <circle v-for="a in [0, 30, 60, 90, 120, 150, 180, 210, 240, 270, 300, 330]" :key="a" :cx="42.5 + 7 * Math.cos(a * Math.PI / 180)" :cy="41 + 7 * Math.sin(a * Math.PI / 180)" r="2.1" fill="#c22a22" />
          <circle cx="42.5" cy="41" r="7.8" :fill="url('b')" />
        </g>
        <circle cx="42.5" cy="41" r="5.4" fill="none" stroke="#7d120c" stroke-width=".6" opacity=".7" />
        <path d="m42.5 37 1.2 2.5 2.7.4-2 1.9.5 2.7-2.4-1.3-2.4 1.3.5-2.7-2-1.9 2.7-.4z" fill="#ffd9d3" />
      </template>

      <!-- Feuilles à télécharger -->
      <template v-else-if="nom === 'documents'">
        <g :filter="url('ombre')"><rect x="20" y="10.5" width="27" height="36" rx="2.4" fill="#ffe6cc" transform="rotate(9 33 28)" /></g>
        <g :filter="url('ombre')">
          <path d="M14 14.5a2.5 2.5 0 0 1 2.5-2.5h18L43 20.5v28a2.5 2.5 0 0 1-2.5 2.5h-24a2.5 2.5 0 0 1-2.5-2.5z" :fill="url('papier')" />
        </g>
        <path d="M34.5 12 43 20.5h-6a2.5 2.5 0 0 1-2.5-2.5z" :fill="url('b')" />
        <rect x="18" y="18" width="11.5" height="2.8" rx="1.4" fill="#1f7a55" />
        <path d="M18.8 26h19.4M18.8 30h19.4M18.8 34h19.4M18.8 38h10" stroke="#a9b6c4" stroke-width="1.5" stroke-linecap="round" />
        <g :filter="url('ombre')"><circle cx="44.5" cy="45" r="9" :fill="url('a')" stroke="#fff" stroke-width="1.6" /></g>
        <path d="M44.5 40.6v8M41 45.4l3.5 3.5 3.5-3.5" fill="none" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
      </template>

      <!-- Enveloppe ouverte, lettre et trombone -->
      <template v-else-if="nom === 'messages'">
        <g :filter="url('ombre')"><rect x="10.5" y="27" width="43" height="26" rx="3" :fill="url('b')" /></g>
        <g :filter="url('fine')"><rect x="17" y="11" width="30" height="30" rx="1.8" :fill="url('papier')" /></g>
        <rect x="21" y="16" width="12" height="2.8" rx="1.4" fill="#3c5fbf" />
        <path d="M21.5 23h21M21.5 27h21M21.5 31h14" stroke="#a9b6c4" stroke-width="1.5" stroke-linecap="round" />
        <g :filter="url('fine')"><path d="M10.5 30.5 32 44.5l21.5-14V50a3 3 0 0 1-3 3h-37a3 3 0 0 1-3-3z" :fill="url('a')" /></g>
        <path d="M11.5 52 27.5 40.6M52.5 52 36.5 40.6" stroke="#c3ccd7" stroke-width="1.2" stroke-linecap="round" />
        <path d="M44 9.5v12.5a3 3 0 0 1-6 0V12a1.8 1.8 0 0 1 3.6 0v9.2" fill="none" stroke="#7d8996" stroke-width="1.5" stroke-linecap="round" />
      </template>

      <!-- Porte-bloc, grille cochée et crayon -->
      <template v-else-if="nom === 'evaluations'">
        <g :filter="url('ombre')"><rect x="13" y="12.5" width="34" height="42" rx="3.2" :fill="url('a')" /></g>
        <g :filter="url('fine')"><rect x="16.2" y="16.5" width="27.6" height="35" rx="1.4" :fill="url('papier')" /></g>
        <g v-for="(y, i) in [25.5, 33.5, 41.5]" :key="y">
          <rect x="19.4" :y="y - 2.6" width="5.2" height="5.2" rx="1.1" :fill="i < 2 ? '#2f9a63' : '#ffffff'" :stroke="i < 2 ? '#1f7a55' : '#a9b6c4'" stroke-width=".8" />
          <path v-if="i < 2" :d="`M20.600 ${y}l1.100 1.200 1.900-2.300`" fill="none" stroke="#fff" stroke-width="1.100" stroke-linecap="round" stroke-linejoin="round" />
          <path :d="`M27.500 ${y}h${i === 1 ? 10 : 13}`" stroke="#a9b6c4" stroke-width="1.500" stroke-linecap="round" />
        </g>
        <g :filter="url('fine')"><path d="M23 13.500a2 2 0 0 1 2-2h1.700a3.400 3.400 0 0 1 6.600 0H35a2 2 0 0 1 2 2v3.500a1 1 0 0 1-1 1H24a1 1 0 0 1-1-1z" :fill="url('b')" /></g>
        <circle cx="30" cy="12" r="1.200" fill="#5d6874" />
        <g :filter="url('ombre')" transform="rotate(38 46 40)">
          <rect x="42.800" y="22" width="6.400" height="4.500" rx="1.600" fill="#e8776a" />
          <rect x="42.800" y="25.500" width="6.400" height="2.600" fill="#c9d2dc" />
          <rect x="42.800" y="28" width="6.400" height="20" :fill="url('c')" />
          <path d="M42.800 48h6.400L46 55z" fill="#f6dfbd" />
          <path d="M44.800 52.400h2.400L46 55z" fill="#2c343d" />
        </g>
      </template>

      <!-- Répertoire en cuir : onglets, pages et silhouette dorée -->
      <template v-else-if="nom === 'membres'">
        <g :filter="url('fine')">
          <path v-for="(t, i) in ['#e2574a', '#f0b429', '#3f9a74', '#4a8fd0']" :key="t" :d="`M47 ${14.5 + i * 9}h6.2a1.8 1.8 0 0 1 1.8 1.8v3.9a1.8 1.8 0 0 1-1.8 1.8H47z`" :fill="t" />
        </g>
        <g :filter="url('ombre')"><rect x="14" y="10.5" width="36.5" height="44" rx="3.5" fill="#f4efe4" /></g>
        <path d="M49 13v39M47.800 13v39" stroke="#cfc6b3" stroke-width=".5" />
        <g :filter="url('ombre')"><path d="M14.5 9.5h28.700a3.3 3.3 0 0 1 3.3 3.3v38.400a3.3 3.3 0 0 1-3.3 3.3H14.5a4 4 0 0 1-4-4v-37a4 4 0 0 1 4-4z" :fill="url('a')" /></g>
        <path d="M14.5 9.5H18v45h-3.5a4 4 0 0 1-4-4v-37a4 4 0 0 1 4-4z" :fill="url('b')" />
        <rect x="20.200" y="11.900" width="24" height="40.200" rx="2" fill="none" stroke="#d8ab7c" stroke-width=".7" stroke-dasharray="1.700 1.300" opacity=".85" />
        <g :fill="url('c')" :filter="url('fine')">
          <circle cx="32.200" cy="26.600" r="5.200" />
          <path d="M22.800 42.600c0-6.2 3.700-9.300 9.400-9.300s9.400 3.100 9.400 9.300a1.300 1.300 0 0 1-1.300 1.300H24.100a1.300 1.300 0 0 1-1.300-1.300z" />
        </g>
      </template>

      <!-- Panneau de chiffres : barres et courbe -->
      <template v-else-if="nom === 'tableau'">
        <g :filter="url('ombre')"><rect x="10" y="12" width="44" height="40" rx="3.6" :fill="url('papier')" /></g>
        <path d="M15 24.5h34M15 32h34M15 39.5h34" stroke="#d5dde6" stroke-width=".9" />
        <g :filter="url('fine')">
          <rect x="17" y="35" width="7" height="12" rx="1.2" :fill="url('c')" />
          <rect x="28.5" y="28.5" width="7" height="18.5" rx="1.2" :fill="url('b')" />
          <rect x="40" y="22" width="7" height="25" rx="1.2" :fill="url('a')" />
        </g>
        <path d="M14.5 47.3h35" stroke="#8796a6" stroke-width="1.2" stroke-linecap="round" />
        <path d="M15.5 17.5h12" stroke="#1f5d46" stroke-width="2" stroke-linecap="round" />
      </template>

      <!-- Toque de docteur et son gland doré -->
      <template v-else-if="nom === 'doctorants'">
        <g :filter="url('ombre')"><path d="M17.5 30v12.5c0 3.8 6.5 7 14.5 7s14.5-3.2 14.5-7V30z" :fill="url('b')" /></g>
        <path d="M17.5 39.5c0 3.8 6.5 7 14.5 7s14.5-3.2 14.5-7" fill="none" stroke="#e8b73c" stroke-width="1.1" />
        <g :filter="url('ombre')"><path d="M30.7 15.3a3.2 3.2 0 0 1 2.6 0l23 10.4a1.5 1.5 0 0 1 0 2.7l-23 10.4a3.2 3.2 0 0 1-2.6 0l-23-10.4a1.5 1.5 0 0 1 0-2.7z" :fill="url('a')" /></g>
        <path d="M9 26.4 31.2 16.4a2 2 0 0 1 1.6 0L55 26.4" fill="none" stroke="#8fa0b2" stroke-width=".8" stroke-linecap="round" opacity=".8" />
        <path d="M32 27 49.5 31.5c1.2.3 1.8 1.2 1.8 2.4v6.6" fill="none" stroke="#f3c23f" stroke-width="1.5" stroke-linecap="round" />
        <ellipse cx="32" cy="27" rx="2.5" ry="1.3" :fill="url('c')" />
        <g :filter="url('fine')"><path d="M49.2 42h4.2l1.1 9.5h-6.4z" :fill="url('c')" /><circle cx="51.3" cy="41" r="2.3" :fill="url('c')" /></g>
        <path d="M50.3 44.5v6.5M52.3 44.5v6.5" stroke="#a8730a" stroke-width=".6" />
      </template>

      <!-- Dossier de candidature avec portrait, à ajouter -->
      <template v-else-if="nom === 'candidats'">
        <g :filter="url('ombre')"><rect x="14" y="10.5" width="32" height="42" rx="2.6" :fill="url('papier')" /></g>
        <rect x="18.5" y="15.5" width="12" height="14" rx="1.2" :fill="url('a')" />
        <path d="M19.5 29.5c0-4 2-5.8 5-5.8s5 1.8 5 5.8z" fill="#f4f7fa" />
        <circle cx="24.5" cy="20.7" r="2.7" fill="#f4f7fa" />
        <path d="M34 17.5h8M34 21.5h8M34 25.5h5M18.5 35h23M18.5 39h23M18.5 43h13M18.5 47h10" stroke="#a9b6c4" stroke-width="1.5" stroke-linecap="round" />
        <g :filter="url('ombre')"><circle cx="45" cy="45" r="9" :fill="url('b')" stroke="#fff" stroke-width="1.6" /></g>
        <path d="M45 40.7v8.6M40.7 45h8.6" stroke="#fff" stroke-width="2.2" stroke-linecap="round" />
      </template>

      <!-- Bâtiment de l'équipe : fronton et colonnes -->
      <template v-else-if="nom === 'equipes'">
        <path d="M0 51.5h64V64H0z" fill="#4fa866" />
        <g :filter="url('ombre')"><rect x="13" y="27" width="38" height="23" fill="#e3e8ee" /></g>
        <path d="M28 50V37.5a4 4 0 0 1 8 0V50z" :fill="url('b')" />
        <g :filter="url('fine')"><rect v-for="x in [14.5, 21.5, 38, 45]" :key="x" :x="x" y="28.5" width="4.5" height="20" rx=".6" :fill="url('c')" /></g>
        <g :filter="url('ombre')"><path d="M30.6 11.7a2.8 2.8 0 0 1 2.8 0l20 11.3c2 1.2 1.2 4.2-1.2 4.2H11.8c-2.4 0-3.2-3-1.2-4.2z" :fill="url('a')" /></g>
        <circle cx="32" cy="20.5" r="3.2" fill="#f6d94c" stroke="#b8870f" stroke-width=".6" />
        <g :filter="url('fine')"><rect x="10.5" y="48" width="43" height="3" rx=".8" :fill="url('papier')" /><rect x="8" y="51" width="48" height="3.4" rx=".8" :fill="url('papier')" /></g>
      </template>

      <!-- Calendrier de l'année, mois par mois -->
      <template v-else-if="nom === 'annees'">
        <g :filter="url('ombre')"><rect x="11" y="14" width="42" height="39" rx="3.6" :fill="url('papier')" /></g>
        <path d="M11 24.5v-6.9a3.6 3.6 0 0 1 3.6-3.6h34.8a3.6 3.6 0 0 1 3.6 3.6v6.9z" :fill="url('a')" />
        <g v-for="x in [21, 43]" :key="x" :filter="url('fine')"><rect :x="x - 1.5" y="9.5" width="3" height="9" rx="1.5" :fill="url('b')" /></g>
        <template v-for="(y, l) in [28.5, 36.3, 44.1]" :key="y">
          <rect v-for="(x, c) in [15.5, 24.2, 32.9, 41.6]" :key="x" :x="x" :y="y" width="6.9" height="5.6" rx="1.2" :fill="l * 4 + c === 5 ? '#e2574a' : l * 4 + c < 5 ? '#9fd2b5' : '#d3dbe4'" />
        </template>
      </template>

      <!-- Panneau de danger -->
      <template v-else-if="nom === 'anomalies'">
        <g :filter="url('ombre')"><path d="M27.6 12.6a5.1 5.1 0 0 1 8.8 0l18.2 32a5.1 5.1 0 0 1-4.4 7.6H13.8a5.1 5.1 0 0 1-4.4-7.6z" :fill="url('a')" /></g>
        <path d="M30.3 17.9a2 2 0 0 1 3.4 0l15.4 27a2 2 0 0 1-1.7 3H16.6a2 2 0 0 1-1.7-3z" :fill="url('b')" />
        <path d="M29.2 27.4a2.8 2.8 0 0 1 5.6 0l-.9 9.3a1.9 1.9 0 0 1-3.8 0z" fill="#2c2a26" />
        <circle cx="32" cy="42.7" r="2.5" fill="#2c2a26" />
      </template>

      <!-- Badge et clé d'accès -->
      <template v-else-if="nom === 'utilisateurs'">
        <path d="M22 -2 27.5 13M38 -2 32.5 13" stroke="#1d4f7a" stroke-width="3.4" />
        <g :filter="url('ombre')"><rect x="12" y="14" width="36" height="41" rx="3.6" :fill="url('papier')" /></g>
        <rect x="25.5" y="17" width="9" height="2.6" rx="1.3" fill="#8fa3b5" />
        <rect x="26.6" y="10.5" width="6.8" height="7.6" rx="1.6" fill="#c3ccd6" stroke="#8d98a5" stroke-width=".6" />
        <rect x="19" y="23" width="15" height="17" rx="1.6" :fill="url('a')" />
        <circle cx="26.5" cy="29.4" r="3.5" fill="#eef3f8" />
        <path d="M20.3 40c0-4.4 2.4-6.3 6.2-6.3s6.2 1.9 6.2 6.3z" fill="#eef3f8" />
        <path d="M19 44.5h18M19 48.5h11" stroke="#a9b6c4" stroke-width="1.7" stroke-linecap="round" />
        <g :filter="url('ombre')" transform="rotate(-38 45 42)">
          <path d="M43.2 40h3.6v16.5l-1.8 1.8-1.8-1.8v-1.8h-3.6v-3h3.6v-1.7h-2.6v-3h2.6z" :fill="url('b')" />
          <circle cx="45" cy="34" r="7.6" :fill="url('b')" />
          <circle cx="45" cy="31.6" r="2.5" fill="#1f5a72" />
        </g>
      </template>

      <!-- Roue de réglage en métal -->
      <template v-else-if="nom === 'parametres'">
        <g :filter="url('ombre')">
          <g transform="translate(32 32)">
            <rect v-for="a in DENTS" :key="a" x="-4.2" y="-21.5" width="8.4" height="11" rx="2" :fill="url('a')" :transform="`rotate(${a})`" />
            <circle r="16" :fill="url('a')" />
          </g>
        </g>
        <circle cx="32" cy="32" r="12.5" fill="none" stroke="#fff" stroke-width=".9" opacity=".7" />
        <circle cx="32" cy="32" r="7.6" fill="#3a4552" stroke="#6b7683" stroke-width=".9" />
        <circle cx="32" cy="32" r="4.2" :fill="url('b')" />
      </template>

      <!-- Portrait et roue de réglage en métal -->
      <template v-else>
        <g :filter="url('ombre')"><circle cx="29" cy="29" r="19" fill="#fff" /></g>
        <g :clip-path="url('rond')">
          <rect x="10" y="10" width="38" height="38" :fill="url('a')" />
          <path d="M13.5 50c0-9.3 6.6-14.3 15.5-14.3S44.5 40.7 44.5 50z" :fill="url('papier')" />
          <circle cx="29" cy="25.6" r="7.6" :fill="url('papier')" />
        </g>
        <g :filter="url('ombre')">
          <g transform="translate(45.5 45.5)">
            <rect v-for="a in DENTS" :key="a" x="-2.2" y="-11" width="4.4" height="6" rx="1.1" :fill="url('b')" :transform="`rotate(${a})`" />
            <circle r="8.2" :fill="url('b')" />
            <circle r="6.6" fill="none" stroke="#cfd6dd" stroke-width=".6" opacity=".7" />
            <circle r="3.3" fill="#e9edf1" stroke="#323b45" stroke-width=".7" />
          </g>
        </g>
      </template>

      <rect x=".5" y=".5" width="63" height="63" rx="14.5" fill="none" :stroke="url('reflet')" />
    </g>
  </svg>
</template>
