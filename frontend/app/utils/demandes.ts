import type { StatutDemande } from '~/types'

/** Couleur de l'étiquette d'un statut de demande */
export function classeStatutDemande(statut: StatutDemande): string {
  return {
    en_attente: 'bg-sun-100 text-sun-700',
    prete: 'bg-brand-100 text-brand-800',
    delivree: 'bg-brand-50 text-brand-700',
    remise: 'bg-gray-100 text-slate-600',
    refusee: 'bg-red-50 text-destructive',
    annulee: 'bg-gray-100 text-slate-500',
  }[statut]
}
