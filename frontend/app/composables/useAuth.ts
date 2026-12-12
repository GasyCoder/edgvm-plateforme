import type { Ressource, Role, Utilisateur } from '~/types'

/**
 * Utilisateur connecté, partagé par toute l'interface.
 */
export function useAuth() {
  const utilisateur = useState<Utilisateur | null>('utilisateur', () => null)
  const charge = useState<boolean>('utilisateur-charge', () => false)
  const api = useApi()

  /**
   * Démarrage : le compte déjà ouvert sur cet appareil s'affiche tout de suite, la session est vérifiée derrière.
   * Session terminée : retour à la connexion. Autre compte ou autre rôle : tout est rechargé.
   */
  function reprendre(adresse: string): boolean {
    const connu = compteRetenu()
    if (!connu) return false
    utilisateur.value = connu
    charge.value = true
    verifier(connu, adresse)
    return true
  }

  async function verifier(connu: Utilisateur, adresse: string): Promise<void> {
    const nuxtApp = useNuxtApp()
    const anticipee = await reponseAnticipee('moi')
    const reponse = anticipee ?? await api.raw<Ressource<Utilisateur>>('/api/moi').then(r => ({ statut: r.status, corps: r._data }), e => ({ statut: (e as { statusCode?: number }).statusCode ?? 0, corps: null }))
    if (reponse.statut === 200) {
      const actuel = (reponse.corps as Ressource<Utilisateur>).data
      retenirCompte(actuel)
      if (actuel.id !== connu.id || actuel.role !== connu.role) return window.location.reload()
      utilisateur.value = actuel
    }
    else if (reponse.statut === 401 && utilisateur.value) {
      utilisateur.value = null
      oublierCompte()
      viderMemoire()
      await nuxtApp.runWithContext(() => navigateTo({ path: '/connexion', query: { session: 'expiree', ...(adresse !== '/' ? { retour: adresse } : {}) } }))
    }
  }

  async function charger(): Promise<Utilisateur | null> {
    try {
      const anticipee = await reponseAnticipee('moi')
      if (anticipee?.statut === 200 || anticipee?.statut === 401) {
        utilisateur.value = anticipee.statut === 200 ? (anticipee.corps as Ressource<Utilisateur>).data : null
      }
      else {
        utilisateur.value = (await api<Ressource<Utilisateur>>('/api/moi')).data
      }
    }
    catch {
      utilisateur.value = null
    }
    charge.value = true
    return utilisateur.value
  }

  /** Renvoie « deux_facteurs » quand le compte demande en plus le code de l'appli d'authentification. */
  async function connecter(identifiants: { email: string, password: string, remember: boolean, turnstile?: string }): Promise<Utilisateur | 'deux_facteurs'> {
    await preparerSession()
    const reponse = await api<Ressource<Utilisateur> | { deux_facteurs: true }>('/api/connexion', { method: 'POST', body: identifiants })
    if ('deux_facteurs' in reponse) return 'deux_facteurs'
    utilisateur.value = reponse.data
    charge.value = true
    return reponse.data
  }

  /** Deuxième étape de la connexion : code de l'appli ou code de secours. */
  async function verifierDeuxFacteurs(code: string): Promise<Utilisateur> {
    const reponse = await api<Ressource<Utilisateur>>('/api/connexion/deux-facteurs', { method: 'POST', body: { code } })
    utilisateur.value = reponse.data
    charge.value = true
    return reponse.data
  }

  async function deconnecter(): Promise<void> {
    try {
      await api('/api/deconnexion', { method: 'POST' })
    }
    finally {
      utilisateur.value = null
      oublierCompte()
      viderMemoire()
      /* Les listes chargées (équipes, doctorants...) ne passent pas au compte suivant */
      clearNuxtData()
      await navigateTo('/connexion')
    }
  }

  const aLeRole = (...roles: Role[]) => !!utilisateur.value && roles.includes(utilisateur.value.role)

  return {
    utilisateur,
    charge,
    charger,
    reprendre,
    connecter,
    verifierDeuxFacteurs,
    deconnecter,
    aLeRole,
    estSuperAdmin: computed(() => utilisateur.value?.role === 'super_admin'),
    estMembreEad: computed(() => utilisateur.value?.role === 'membre_ead'),
    estDoctorant: computed(() => utilisateur.value?.role === 'doctorant'),
  }
}
