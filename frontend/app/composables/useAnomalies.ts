/**
 * Nombre d'anomalies à traiter (pastille du menu), partagé par toute l'application et rechargé après chaque action.
 */
export function useAnomalies() {
  const compte = useState('anomalies-compte', () => 0)
  const automatiques = useState('anomalies-automatiques', () => 0)
  const { estSuperAdmin } = useAuth()

  async function rafraichir() {
    if (!estSuperAdmin.value) return
    try {
      const reponse = await useApi()<{ data: { a_traiter: number, automatiques: number } }>('/api/anomalies/compte')
      compte.value = reponse.data.a_traiter
      automatiques.value = reponse.data.automatiques
    }
    catch {
      /* Simple indication : la pastille reste telle quelle. */
    }
  }

  return { compte, automatiques, rafraichir }
}
