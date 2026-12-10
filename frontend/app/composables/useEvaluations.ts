/**
 * Pastille du menu : résultats d'évaluation à envoyer et candidatures à suivre, partagée par toute l'application
 * et rechargée après chaque envoi, chaque PV enregistré ou chaque décision suivie.
 */
export function useEvaluations() {
  const compte = useState('evaluations-compte', () => 0)
  const { estSuperAdmin } = useAuth()

  async function rafraichir() {
    if (!estSuperAdmin.value) return
    try {
      const reponse = await useApi()<{ data: { a_notifier: number, candidatures: number } }>('/api/evaluations/compte')
      compte.value = reponse.data.a_notifier + reponse.data.candidatures
    }
    catch {
      /* Simple indication : la pastille reste telle quelle. */
    }
  }

  return { compte, rafraichir }
}
