/* « EAD 7 » devient un seul mot, sinon le 7 serait cherché aussi dans les matricules et les horaires */
const simplifier = (texte: string) => texte.normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[’ʼ]/g, '\'').toLowerCase().replace(/\bead\s+(?=\d)/g, 'ead').trim()

/**
 * Vrai si chaque mot cherché se trouve dans l'un des textes, dans n'importe quel ordre, sans tenir compte des accents ni des
 * majuscules. Une équipe se cherche par son sigle exact : « EAD 1 » ne donne pas l'EAD 10.
 */
export function contientMots(textes: Array<string | null | undefined>, recherche: string): boolean {
  const ensemble = simplifier(textes.filter(Boolean).join(' '))
  const mots = ensemble.split(/\s+/)
  return simplifier(recherche).split(/\s+/).every(mot => /^ead\d+$/.test(mot) ? mots.includes(mot) : ensemble.includes(mot))
}
