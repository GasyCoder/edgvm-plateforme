import type { AvisEvaluation } from '~/types'

/** Les cases de la fiche d'évaluation, dans l'ordre de la fiche papier ; « Ajourné(e) » pour un doctorant seulement. */
export const AVIS_EVALUATION: { valeur: AvisEvaluation, libelle: string }[] = [
  { valeur: 'valide', libelle: 'Validé' },
  { valeur: 'non_valide', libelle: 'Non validé' },
  { valeur: 'ajourne', libelle: 'Ajourné(e)' },
  { valeur: 'valide_sous_reserve', libelle: 'Validé sous réserve' },
]

/** Couleur du badge d'un avis : vert, rouge, jaune or ; gris sans avis. */
export function classeAvis(avis: AvisEvaluation | null | undefined): string {
  const classes: Record<AvisEvaluation, string> = {
    valide: 'bg-leaf-50 text-leaf-600',
    non_valide: 'bg-red-50 text-destructive',
    ajourne: 'bg-orange-50 text-orange-700',
    valide_sous_reserve: 'bg-sun-100 text-sun-700',
  }

  return avis ? classes[avis] : 'bg-gray-100 text-slate-500'
}
