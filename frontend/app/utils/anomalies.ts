import type { Anomalie, TypeAnomalie } from '~/types'

export const TYPES_ANOMALIES: { valeur: TypeAnomalie, libelle: string }[] = [
  { valeur: 'valeur_tableur', libelle: 'Valeur d\'erreur du tableur' },
  { valeur: 'mise_en_forme', libelle: 'Espaces en trop' },
  { valeur: 'type_inscription', libelle: 'Type d\'inscription incohérent' },
  { valeur: 'prenom_manquant', libelle: 'Prénom manquant' },
  { valeur: 'these_incomplete', libelle: 'Thèse incomplète' },
  { valeur: 'doublon_probable', libelle: 'Doublon probable' },
  { valeur: 'derogation_probable', libelle: 'Dérogation probable' },
  { valeur: 'ecart_import', libelle: 'Écart avec un fichier' },
  { valeur: 'carte_en_double_import', libelle: 'Carte en double' },
  { valeur: 'introuvable_import', libelle: 'Personne introuvable' },
]

const CHAMPS: Record<string, string> = {
  nom: 'Nom', prenoms: 'Prénoms', lieu_naissance: 'Lieu de naissance', nationalite: 'Nationalité', numero_piece: 'CIN ou passeport',
  adresse: 'Adresse', sujet_these: 'Sujet de thèse', directeur_these: 'Directeur de thèse', co_directeur: 'Co-directeur', co_encadrant: 'Co-encadrant',
  nom_mere: 'Nom de la mère', piece_delivree_a: 'Lieu de délivrance', bac_serie: 'Série du bac', diplome: 'Diplôme', universite_diplome: 'Université de délivrance', bourse_reference: 'Référence de la demande de bourse',
}
export const libelleChamp = (champ: string) => CHAMPS[champ] ?? champ

const RAISONS_DOUBLON: Record<string, string> = {
  numero_piece: 'même CIN', telephone: 'même téléphone', naissance_et_nom: 'même date de naissance et nom proche',
}

export function nomDossier(dossier: Anomalie['doctorant']): string {
  return dossier ? `${dossier.nom} ${dossier.prenoms ?? ''}`.trim() : ''
}

/** Phrase courte qui dit ce qui cloche. */
export function explicationAnomalie(a: Anomalie): string {
  const d = a.details
  switch (a.type) {
    case 'valeur_tableur': return `${libelleChamp(d.champ)} : « ${d.valeur} », une erreur recopiée d'Excel.`
    case 'mise_en_forme': return `${libelleChamp(d.champ)} : espaces en trop dans « ${d.valeur} ».`
    case 'type_inscription': return `Inscription ${d.annee ?? ''} en ${d.niveau} marquée « Première inscription ».`
    case 'prenom_manquant': return 'Le prénom n\'est pas renseigné.'
    case 'these_incomplete': return `À compléter : ${(d.manque as string[]).map(libelleChamp).join(', ').toLowerCase()}.`
    case 'doublon_probable': return `Semble être la même personne que ${nomDossier(a.doctorant_lie)} (${(d.raisons as string[]).map(r => RAISONS_DOUBLON[r] ?? r).join(', ')}).`
    case 'derogation_probable': return `En D3 en ${d.annee}, première année ${d.premiere_annee} : devrait être inscrit en dérogation.`
    case 'ecart_import': return `${libelleChamp(d.champ)} : « ${d.fichier} » dans ${d.fichier_nom} (ligne ${d.ligne}), « ${d.dossier} » dans le dossier.`
    case 'carte_en_double_import': return `La carte ${d.matricule} est donnée à ${(d.candidats as unknown[]).length} personnes dans ${d.fichier_nom}.`
    case 'introuvable_import': return `Ligne ${d.ligne} de ${d.fichier_nom} : aucun dossier pour cette personne.`
  }
}

/** Ce qui a été fait, pour une anomalie close. */
export function traitementAnomalie(a: Anomalie): string {
  const qui = a.traitee_par ? ` par ${a.traitee_par}` : ''
  const quand = a.traitee_le ? `, ${formaterDate(a.traitee_le)}` : ''
  switch (a.action) {
    case 'ignoree': return `Ignorée${qui}${quand} : ${a.motif}`
    case 'automatique': return `Réparée automatiquement${qui}${quand}.`
    case 'valeur_choisie': return `Choix enregistré${qui}${quand}.`
    case 'fusion': return `Fusionné avec ${a.avant?.nom ?? ''} ${a.avant?.prenoms ?? ''} (${a.avant?.matricule ?? ''})${qui}${quand}.`
    case 'rattachee': return `Rattachée au dossier${qui}${quand}.`
    case 'disparue': return 'Corrigée dans le dossier.'
    default: return ''
  }
}
