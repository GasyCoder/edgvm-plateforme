import type { StatutDeclaration, TarifFrais } from '~/types'

/** Couleur de l'étiquette d'un versement déclaré */
export function classeStatutVersement(statut: StatutDeclaration): string {
  return {
    en_attente: 'bg-sun-100 text-sun-700',
    validee: 'bg-leaf-50 text-leaf-600',
    refusee: 'bg-red-50 text-destructive',
    annulee: 'bg-gray-100 text-slate-500',
  }[statut]
}

/** Motif écrit par « Envoyer un reçu » (« Tee-shirt, frais de soutenance ») : les tarifs reconnus, et le reste en texte libre */
export function lireMotif(motif: string | null | undefined, tarifs: TarifFrais[]): { reconnus: TarifFrais[], autre: string } {
  let reste = `, ${(motif ?? '').trim()}, `
  const reconnus: TarifFrais[] = []
  /* Les noms longs d'abord : un nom de tarif peut contenir une virgule, ou le nom d'un autre */
  for (const tarif of [...tarifs].sort((a, b) => b.libelle.length - a.libelle.length)) {
    const place = reste.toLowerCase().indexOf(`, ${tarif.libelle.toLowerCase()}, `)
    if (place < 0) continue
    reconnus.push(tarif)
    reste = reste.slice(0, place) + reste.slice(place + tarif.libelle.length + 2)
  }
  return { reconnus, autre: reste.replace(/^[,\s]+|[,\s]+$/g, '') }
}
