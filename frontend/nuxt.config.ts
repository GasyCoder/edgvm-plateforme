import tailwindcss from '@tailwindcss/vite'

/** Adresse locale de l'API Laravel (API_LOCALE=http://localhost:8001 si le port 8000 est pris). */
const apiLocale = (globalThis as { process?: { env: Record<string, string | undefined> } }).process?.env.API_LOCALE ?? 'http://localhost:8000'

/**
 * Exécuté en tête de page, avant les scripts et la feuille de style : les deux premiers appels de l'application partent
 * tout de suite, en parallèle du chargement (lus par « reponseAnticipee »). Compte beaucoup quand la liaison est lente.
 */
const APPELS_ANTICIPES = `window.__demarrage={};['application','moi'].forEach(function(n){window.__demarrage[n]=fetch('/api/'+n,{credentials:'include',headers:{Accept:'application/json'}}).then(function(r){return r.json().then(function(c){return{statut:r.status,corps:c}})}).catch(function(){return null})})`

// Plateforme privée : pas de rendu serveur, l'interface est servie en fichiers statiques.
export default defineNuxtConfig({
  compatibilityDate: '2025-07-15',
  ssr: false,
  // Squelette visible avant le chargement de l'application : jamais de page blanche
  spaLoadingTemplate: 'spa-loading-template.html',
  devtools: { enabled: false },
  modules: ['shadcn-nuxt'],
  css: ['~/assets/css/main.css'],
  vite: {
    plugins: [tailwindcss()],
  },
  shadcn: {
    prefix: '',
    componentDir: './app/components/ui',
  },
  app: {
    head: {
      htmlAttrs: { lang: 'fr' },
      meta: [
        { name: 'viewport', content: 'width=device-width, initial-scale=1, viewport-fit=cover' },
        { name: 'theme-color', content: '#14563f' },
        { name: 'robots', content: 'noindex,nofollow' },
        /* Application installable depuis le navigateur (iPhone : Partager, puis « Sur l'écran d'accueil ») */
        { name: 'mobile-web-app-capable', content: 'yes' },
        { name: 'apple-mobile-web-app-capable', content: 'yes' },
        { name: 'apple-mobile-web-app-title', content: 'EDGVM' },
        { name: 'apple-mobile-web-app-status-bar-style', content: 'default' },
      ],
      script: [{ innerHTML: APPELS_ANTICIPES, tagPriority: 'critical' }],
      link: [
        { rel: 'icon', href: '/favicon.ico' },
        { rel: 'manifest', href: '/manifest.json' },
        { rel: 'apple-touch-icon', href: '/icones/apple-touch-icon.png' },
        /* Police non préchargée : elle retarderait l'application sur une liaison lente (le texte s'affiche sans l'attendre, font-display: swap) */
      ],
    },
  },
  hooks: {
    /* Les autres pages ne se téléchargent pas pendant le démarrage : les liens visibles s'en chargent ensuite (NuxtLink). */
    'build:manifest': (manifeste) => {
      for (const fichier of Object.values(manifeste)) {
        fichier.prefetch = false
        fichier.dynamicImports = []
      }
    },
    /* Feuille de style placée après le squelette : il s'affiche sans l'attendre, et l'application démarre quand elle est là. */
    'nitro:init': (nitro) => {
      nitro.hooks.hook('prerender:generate', (page) => {
        const feuille = page.contents?.match(/<link rel="stylesheet" href="([^"]+)" crossorigin>/)
        if (!feuille || !page.contents?.includes('<div id="teleports">')) return
        page.contents = page.contents
          .replace(feuille[0], `<link rel="preload" as="style" href="${feuille[1]}" crossorigin>`)
          .replace('<div id="teleports">', `${feuille[0]}<div id="teleports">`)
      })
    },
  },
  // En local, l'API Laravel (port 8000) est servie sous la même adresse que l'interface : cookies de session simples.
  nitro: {
    devProxy: {
      '/api': { target: `${apiLocale}/api`, changeOrigin: false },
      '/sanctum': { target: `${apiLocale}/sanctum`, changeOrigin: false },
      '/telechargements': { target: `${apiLocale}/telechargements`, changeOrigin: false },
      '/verifier': { target: `${apiLocale}/verifier`, changeOrigin: false },
      '/marque': { target: `${apiLocale}/marque`, changeOrigin: false },
    },
  },
})
