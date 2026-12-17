import type { ModaliteAudition } from '~/types'

/** « L'audition s'est déroulée en » : les deux cases de la fiche de l'École */
export const MODALITES_AUDITION: { valeur: ModaliteAudition, libelle: string, court: string, teinte: 'neutre' }[] = [
  { valeur: 'presentiel', libelle: 'PRESENTIEL', court: 'Présentiel', teinte: 'neutre' },
  { valeur: 'visioconference', libelle: 'VISIOCONFÉRENCE', court: 'Visioconférence', teinte: 'neutre' },
]
