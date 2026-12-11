/** Adresse du dossier : un candidat reste sous « Candidats », un doctorant sous « Doctorants ». */
export function cheminDossier(dossier: { id: string, est_candidat?: boolean }, suite = ''): string {
  return `/${dossier.est_candidat ? 'candidats' : 'doctorants'}/${dossier.id}${suite}`
}
