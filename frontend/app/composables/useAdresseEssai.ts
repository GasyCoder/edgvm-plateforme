/**
 * Adresse où la scolarité reçoit ses essais (résultat d'un doctorant, admission d'un candidat) : retenue sur cet appareil,
 * sinon celle du compte connecté.
 */
export function useAdresseEssai() {
  const CLE = 'edgvm-adresse-essai'
  const { utilisateur } = useAuth()
  const adresse = ref('')

  function relire() {
    let retenue: string | null = null
    try { retenue = localStorage.getItem(CLE) }
    catch { /* stockage refusé */ }
    adresse.value = retenue ?? utilisateur.value?.email ?? ''
  }
  function retenir() {
    try { localStorage.setItem(CLE, adresse.value.trim()) }
    catch { /* stockage refusé : l'adresse sera à réécrire */ }
  }

  return { adresse, relire, retenir }
}
