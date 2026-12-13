/**
 * Nombre de versements déclarés par les doctorants et à vérifier (pastille du menu), rechargé après chaque traitement.
 */
export function useVersements() {
  const compte = useState('versements-compte', () => 0)
  const { estSuperAdmin } = useAuth()

  async function rafraichir() {
    if (!estSuperAdmin.value) return
    try {
      const reponse = await useApi()<{ data: { a_verifier: number } }>('/api/declarations-versements/compte')
      compte.value = reponse.data.a_verifier
    }
    catch {
      /* Simple indication : la pastille reste telle quelle. */
    }
  }

  return { compte, rafraichir }
}
