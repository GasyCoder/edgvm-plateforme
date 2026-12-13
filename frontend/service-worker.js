/*
 * Garde l'application sur l'appareil : elle s'ouvre sans attendre le réseau, puis se met à jour derrière.
 * Seuls la page d'entrée, les scripts, les styles et la police sont gardés : jamais une réponse de l'API ni un document.
 * Construit par scripts/preparer-interface.mjs, qui remplit les trois constantes (le fichier change donc à chaque version).
 */
const VERSION = '__VERSION__'
/** Nécessaires pour démarrer : la version n'est utilisée que lorsqu'ils sont tous là */
const ESSENTIELS = ['__ESSENTIELS__']
/** Autres pages : gardées ensuite, quelques-unes à la fois, quand l'application est au repos */
const SUITE = ['__SUITE__']
/** En ligne, la suite est téléchargée compressée (X.br.js, trois fois plus léger) et gardée sous son nom habituel */
const COMPRESSE = '__COMPRESSE__'
const ENSEMBLE = 6

const CACHE = `edgvm-${VERSION}`
const PAGE = '/'
/** Adresses traitées par le serveur, et non par l'application */
const SERVEUR = /^\/(api|sanctum|telechargements|verifier|marque|application|storage)(\/|$)/

async function telecharger(adresse) {
  if (!COMPRESSE || !/^\/_nuxt\/.+\.(js|css)$/.test(adresse) || /\.br\.\w+$/.test(adresse)) return fetch(adresse)
  const reponse = await fetch(adresse.replace(/\.(js|css)$/, '.br.$1'))
  if (!reponse.ok) return fetch(adresse)
  /* Contenu déjà décompressé par le navigateur : gardé sans l'en-tête d'encodage */
  return new Response(await reponse.blob(), { headers: { 'Content-Type': reponse.headers.get('content-type') ?? '' } })
}

async function garder(cache, adresse) {
  if (await cache.match(adresse)) return
  const ancienne = await caches.match(adresse)
  const reponse = ancienne ?? await telecharger(adresse)
  if (!reponse.ok || (reponse.headers.get('content-type') ?? '').includes('text/html')) throw new Error(`Fichier absent : ${adresse}`)
  await cache.put(adresse, reponse)
}

async function garderTout(cache, adresses) {
  const reste = [...adresses]
  await Promise.all(Array.from({ length: ENSEMBLE }, async () => {
    while (reste.length) await garder(cache, reste.shift())
  }))
}

async function installer() {
  const cache = await caches.open(CACHE)
  const page = await fetch(PAGE, { cache: 'reload', credentials: 'omit' })
  const texte = await page.clone().text()
  /* La page doit être celle de cette version : sinon (déploiement en cours), nouvel essai à la prochaine ouverture. */
  if (!page.ok || !ESSENTIELS.filter(a => /\.js$/.test(a)).every(a => texte.includes(a))) throw new Error('Version incomplète')
  await garderTout(cache, ESSENTIELS)
  await cache.put(PAGE, page)
  await self.skipWaiting()
}

async function activer() {
  for (const nom of await caches.keys()) {
    if (nom.startsWith('edgvm-') && nom !== CACHE) await caches.delete(nom)
  }
  await self.clients.claim()
}

let enCours = false
async function completer() {
  if (enCours) return
  enCours = true
  try {
    const cache = await caches.open(CACHE)
    await garderTout(cache, SUITE)
  }
  catch { /* réseau coupé : la suite à la prochaine ouverture */ }
  finally { enCours = false }
}

async function page(requete) {
  const gardee = await (await caches.open(CACHE)).match(PAGE)
  return gardee ?? fetch(requete)
}

async function fichier(requete) {
  const garde = await caches.match(new URL(requete.url).pathname)
  return garde ?? fetch(requete)
}

self.addEventListener('install', e => e.waitUntil(installer()))
self.addEventListener('activate', e => e.waitUntil(activer()))
self.addEventListener('message', (e) => { if (e.data === 'completer') e.waitUntil(completer()) })
self.addEventListener('fetch', (e) => {
  const adresse = new URL(e.request.url)
  if (e.request.method !== 'GET' || adresse.origin !== self.location.origin) return
  if (e.request.mode === 'navigate') {
    if (!SERVEUR.test(adresse.pathname) && !/\.\w+$/.test(adresse.pathname)) e.respondWith(page(e.request))
  }
  else if (adresse.pathname.startsWith('/_nuxt/') || adresse.pathname.startsWith('/fonts/')) {
    e.respondWith(fichier(e.request))
  }
})
