/*
 * Texte d'un SMS : mêmes règles que « App\Support\TexteSms » (le serveur fait foi). Un SMS porte 160 caractères de
 * l'alphabet des téléphones ; les caractères qui l'abaissent à 70 (ê, ç, ’) sont remplacés par le plus proche.
 */
export const SMS_LONGUEUR_MAX = 459
const GSM = '@£$¥èéùìòÇØøÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !"#¤%&\'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà\n\r'
const GSM_ETENDU = '^{}\\[~]|€'
const REMPLACES: Record<string, string> = { '’': '\'', '‘': '\'', '“': '"', '”': '"', '«': '"', '»': '"', '…': '...', '–': '-', '—': '-', ' ': ' ', ' ': ' ', 'œ': 'oe', 'Œ': 'OE' }

export function preparerSms(texte: string, signature = 'EDGVM'): string {
  let t = texte.replace(/[’‘“”«»…–—  ]/g, c => REMPLACES[c] ?? c).replace(/[^\S\n]+/g, ' ').trim()
  if (signature && !t.toLowerCase().includes(signature.toLowerCase())) t = `${signature} : ${t}`
  return [...t].map(c => GSM.includes(c) || GSM_ETENDU.includes(c) ? c : REMPLACES[c] ?? c.normalize('NFD').replace(/[̀-ͯ]/g, '')).join('')
}

/** Nombre de SMS facturés pour un texte déjà préparé */
export function nombreSms(texte: string): number {
  const longueur = longueurSms(texte)
  return longueur === 0 ? 0 : longueur <= 160 ? 1 : Math.ceil(longueur / 153)
}
export const longueurSms = (texte: string) => [...texte].reduce((t, c) => t + (GSM_ETENDU.includes(c) ? 2 : 1), 0)
