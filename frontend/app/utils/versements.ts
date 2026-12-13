import type { StatutDeclaration } from '~/types'

/** Couleur de l'étiquette d'un versement déclaré */
export function classeStatutVersement(statut: StatutDeclaration): string {
  return {
    en_attente: 'bg-sun-100 text-sun-700',
    validee: 'bg-leaf-50 text-leaf-600',
    refusee: 'bg-red-50 text-destructive',
    annulee: 'bg-gray-100 text-slate-500',
  }[statut]
}
