/**
 * Après la construction de l'interface (construire.sh) :
 * - compresse au maximum les scripts et les styles (X.br.js, X.br.css) : la première visite télécharge un quart de moins ;
 * - avec « --compresse » (déploiement), la page d'entrée demande directement les fichiers de démarrage compressés : le serveur
 *   frontal d'o2switch ne transmet pas Accept-Encoding, il ne peut donc pas choisir. .htaccess annonce leur encodage.
 *   Leur nom finit par .js ou .css : Cloudflare ne garde que les extensions qu'il connaît (pas .br).
 * - écrit sw.js (frontend/service-worker.js) avec la liste des fichiers de cette version.
 */
import { createHash } from 'node:crypto'
import { readdirSync, readFileSync, statSync, writeFileSync } from 'node:fs'
import { join } from 'node:path'
import { brotliCompressSync, constants } from 'node:zlib'

const [racine, sortie, option] = process.argv.slice(2)
let page = readFileSync(join(sortie, 'app.html'), 'utf8')
const fichiers = readdirSync(join(sortie, '_nuxt')).filter(nom => /\.(js|css)$/.test(nom) && !/\.br\.\w+$/.test(nom))
/** X.js : X.br.js */
const nomCompresse = adresse => adresse.replace(/\.(js|css)$/, '.br.$1')

/*
 * Feuilles de style de démarrage demandées sous leur nom compressé (« --compresse ») : les scripts qui les citent (« ./entry.X.css »)
 * citent ce même nom, sinon l'application en ajoutait une seconde copie, non compressée (130 Ko de plus à chaque première visite).
 */
const stylesCompresses = option === '--compresse'
  ? fichiers.filter(nom => nom.endsWith('.css') && page.includes(`/_nuxt/${nom}`) && statSync(join(sortie, '_nuxt', nom)).size >= 20_000)
  : []

let avant = 0
let apres = 0
for (const nom of fichiers) {
  let contenu = readFileSync(join(sortie, '_nuxt', nom))
  if (nom.endsWith('.js') && stylesCompresses.length) {
    const texte = contenu.toString('utf8')
    const corrige = stylesCompresses.reduce((t, style) => t.replaceAll(`"./${style}"`, `"./${nomCompresse(style)}"`), texte)
    if (corrige !== texte) {
      contenu = Buffer.from(corrige, 'utf8')
      writeFileSync(join(sortie, '_nuxt', nom), contenu)
    }
  }
  const compresse = brotliCompressSync(contenu, { params: { [constants.BROTLI_PARAM_QUALITY]: 11, [constants.BROTLI_PARAM_SIZE_HINT]: contenu.length } })
  writeFileSync(join(sortie, '_nuxt', nomCompresse(nom)), compresse)
  avant += contenu.length
  apres += compresse.length
}

const adresses = fichiers.map(nom => `/_nuxt/${nom}`)
const essentiels = adresses.filter(adresse => page.includes(adresse))
/* Les très gros fichiers (éditeur de texte des modèles d'actes) ne se téléchargent que si on s'en sert. */
const suite = adresses.filter(adresse => !essentiels.includes(adresse) && statSync(join(sortie, adresse)).size < 200_000)
if (!essentiels.some(a => a.endsWith('.js')) || !essentiels.some(a => a.endsWith('.css'))) throw new Error('Scripts de démarrage introuvables dans app.html')

let demarrage = essentiels
if (option === '--compresse') {
  /* Petits scripts de la page de connexion : demandés sous leur nom habituel, celui que l'application cherche ensuite (pas de second téléchargement) */
  const compresses = essentiels.filter(adresse => statSync(join(sortie, adresse)).size >= 20_000)
  demarrage = essentiels.map(adresse => compresses.includes(adresse) ? nomCompresse(adresse) : adresse)
  /* Les imports entre fichiers (« ./X.js ») passent par la carte d'imports : chaque fichier n'est chargé que sous un seul nom. */
  const carte = page.match(/<script type="importmap">(.*?)<\/script>/)
  if (!carte) throw new Error('Carte d\'imports introuvable dans app.html')
  const imports = { ...JSON.parse(carte[1]).imports, ...Object.fromEntries(compresses.filter(a => a.endsWith('.js')).map(a => [a, a])) }
  page = page.replace(carte[0], `<script type="importmap">${JSON.stringify({ imports })}</script>`)
  for (const adresse of compresses) page = page.replaceAll(`"${adresse}"`, `"${nomCompresse(adresse)}"`)
  for (const adresse of compresses) page = page.replace(`"${nomCompresse(adresse)}":"`, `"${adresse}":"`)
  writeFileSync(join(sortie, 'app.html'), page)
}

const version = createHash('sha256').update(page).update(suite.join()).digest('hex').slice(0, 12)
const modele = readFileSync(join(racine, 'frontend/service-worker.js'), 'utf8')
writeFileSync(join(sortie, 'sw.js'), modele
  .replace('\'__VERSION__\'', JSON.stringify(version))
  .replace('[\'__ESSENTIELS__\']', JSON.stringify(demarrage))
  .replace('\'__COMPRESSE__\'', JSON.stringify(option === '--compresse'))
  .replace('[\'__SUITE__\']', JSON.stringify(['/fonts/open-sans-latin.woff2', ...suite])))

console.log(`Fichiers compressés : ${Math.round(avant / 1024)} Ko, ${Math.round(apres / 1024)} Ko envoyés. Version ${version} : ${essentiels.length} fichiers pour démarrer, ${suite.length} ensuite.`)
