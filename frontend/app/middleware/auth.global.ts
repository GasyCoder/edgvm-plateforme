import type { Role } from '~/types'

/* Barre du haut et menu : leurs lectures ne partent en avance qu'une fois par compte ouvert */
let demarre: number | null = null

const PAGES_PUBLIQUES = ['/connexion', '/mot-de-passe-oublie', '/creer-mon-acces']

/**
 * Toutes les pages demandent une connexion, sauf la connexion et le mot de passe.
 * Une page réservée déclare `definePageMeta({ roles: ['super_admin'] })`.
 * Ce n'est qu'un confort : les droits réels sont vérifiés par l'API.
 */
export default defineNuxtRouteMiddleware(async (vers, depuis) => {
  const { utilisateur, charge, charger, reprendre, aLeRole } = useAuth()
  const publique = PAGES_PUBLIQUES.includes(vers.path) || vers.path.startsWith('/mot-de-passe/')

  if (!charge.value) {
    preloadRouteComponents(vers).catch(() => { /* le chargement normal de la page prend le relais */ })
    if (publique || !reprendre(vers.fullPath)) await charger()
  }

  if (publique) {
    return utilisateur.value && ['/connexion', '/creer-mon-acces'].includes(vers.path) ? navigateTo('/') : undefined
  }

  if (!utilisateur.value) {
    return navigateTo({ path: '/connexion', query: vers.fullPath !== '/' ? { retour: vers.fullPath } : {} })
  }

  const roles = vers.meta.roles as Role[] | undefined
  if (roles && !aLeRole(...roles)) {
    return navigateTo('/')
  }

  /* Les données de l'écran partent maintenant, sans attendre que sa page soit chargée et affichée. */
  if (demarre !== utilisateur.value.id) {
    demarre = utilisateur.value.id
    anticiper([...lecturesEcran(vers.fullPath, utilisateur.value), ...lecturesCommunes(utilisateur.value)])
  }
  else if (vers.path !== depuis.path) {
    anticiper([...lecturesEcran(vers.fullPath, utilisateur.value), '/api/notifications'])
  }
})
