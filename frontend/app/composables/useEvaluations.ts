/**
 * Nombre de résultats d'évaluation à envoyer (pastille du menu), partagé par toute l'application
 * et rechargé après chaque envoi ou chaque PV enregistré.
 */
export function useEvaluations() {
  const compte = useState('evaluations-compte', () => 0)
  const { estSuperAdmin } = useAuth()

  async function rafraichir() {
    if (!estSuperAdmin.value) return
    try {
      const reponse = await useApi()<{ data: { a_notifier: number } }>('/api/evaluations/compte')
      compte.value = reponse.data.a_notifier
    }
    catch {
      /* Simple indication : la pastille reste telle quelle. */
    }
  }

  return { compte, rafraichir }
}
