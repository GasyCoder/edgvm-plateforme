import { toast } from 'vue-sonner'

/**
 * Liaison avec le serveur, pour tous les écrans :
 * - le retour de la connexion est annoncé, et l'écran ouvert relit ses données ;
 * - un même message d'erreur ne s'empile pas : quand la liaison tombe, plusieurs lectures échouent ensemble.
 */
export default defineNuxtPlugin(() => {
  suivreLiaison(() => {
    /* Les messages de la coupure ne sont plus vrais */
    toast.dismiss()
    toast.success('Connexion rétablie.', { id: 'reseau' })
    refreshNuxtData().catch(() => { /* chaque écran garde ce qu'il montre */ })
  })

  const erreur = toast.error
  toast.error = ((message, options) => erreur(message, { id: typeof message === 'string' ? `erreur:${message}` : undefined, ...options })) as typeof toast.error
})
