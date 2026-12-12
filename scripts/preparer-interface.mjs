/**
 * Après la construction de l'interface (construire.sh) :
 * - compresse au maximum les scripts et les styles (.br, servis par .htaccess) : la première visite télécharge moins ;
 * - écrit sw.js (frontend/service-worker.js) avec la liste des fichiers de cette version.
 */
import { createHash } from 'node:crypto'
import { readdirSync, readFileSync, statSync, writeFileSync } from 'node:fs'
import { join } from 'node:path'
import { brotliCompressSync, constants } from 'node:zlib'

const [racine, sortie] = process.argv.slice(2)
const page = readFileSync(join(sortie, 'app.html'), 'utf8')
const fichiers = readdirSync(join(sortie, '_nuxt')).filter(nom => /\.(js|css)$/.test(nom))

let avant = 0
let apres = 0
for (const nom of fichiers) {
  const contenu = readFileSync(join(sortie, '_nuxt', nom))
  const compresse = brotliCompressSync(contenu, { params: { [constants.BROTLI_PARAM_QUALITY]: 11, [constants.BROTLI_PARAM_SIZE_HINT]: contenu.length } })
  writeFileSync(join(sortie, '_nuxt', `${nom}.br`), compresse)
  avant += contenu.length
  apres += compresse.length
}

const adresses = fichiers.map(nom => `/_nuxt/${nom}`)
const essentiels = adresses.filter(adresse => page.includes(adresse))
/* Les très gros fichiers (éditeur de texte des modèles d'actes) ne se téléchargent que si on s'en sert. */
const suite = adresses.filter(adresse => !essentiels.includes(adresse) && statSync(join(sortie, adresse)).size < 200_000)
if (!essentiels.some(a => a.endsWith('.js')) || !essentiels.some(a => a.endsWith('.css'))) throw new Error('Scripts de démarrage introuvables dans app.html')

const version = createHash('sha256').update(page).update(suite.join()).digest('hex').slice(0, 12)
const modele = readFileSync(join(racine, 'frontend/service-worker.js'), 'utf8')
writeFileSync(join(sortie, 'sw.js'), modele
  .replace('\'__VERSION__\'', JSON.stringify(version))
  .replace('[\'__ESSENTIELS__\']', JSON.stringify(essentiels))
  .replace('[\'__SUITE__\']', JSON.stringify(['/fonts/open-sans-latin.woff2', ...suite])))

console.log(`Fichiers compressés : ${Math.round(avant / 1024)} Ko, ${Math.round(apres / 1024)} Ko envoyés. Version ${version} : ${essentiels.length} fichiers pour démarrer, ${suite.length} ensuite.`)
