/**
 * Nombre de demandes de documents en attente (pastille du menu de la scolarité), rechargé après chaque traitement.
 */
export function useDemandes() {
  const compte = useState('demandes-compte', () => 0)
  const { estSuperAdmin } = useAuth()

  async function rafraichir() {
    if (!estSuperAdmin.value) return
    try {
      const reponse = await useApi()<{ data: { en_attente: number } }>('/api/demandes-documents/compte')
      compte.value = reponse.data.en_attente
    }
    catch {
      /* Simple indication : la pastille reste telle quelle. */
    }
  }

  return { compte, rafraichir }
}
