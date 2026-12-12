/**
 * Application gardée sur l'appareil (sw.js, voir frontend/service-worker.js) : ouverture sans attendre le réseau.
 * Une nouvelle version s'installe en arrière-plan et s'applique au changement de page suivant, sans rien interrompre.
 */
export default defineNuxtPlugin(() => {
  if (import.meta.dev || !('serviceWorker' in navigator) || estAppMobile()) return

  const router = useRouter()
  const dejaControlee = !!navigator.serviceWorker.controller
  let nouvelleVersion = false
  navigator.serviceWorker.addEventListener('controllerchange', () => { nouvelleVersion = dejaControlee })
  router.beforeEach((vers, depuis) => {
    if (!nouvelleVersion || vers.path === depuis.path) return
    nouvelleVersion = false
    window.location.assign(vers.fullPath)
    return false
  })

  onNuxtReady(() => setTimeout(async () => {
    try {
      const enregistrement = await navigator.serviceWorker.register('/sw.js')
      setInterval(() => enregistrement.update().catch(() => { /* hors ligne */ }), 60 * 60 * 1000)
      /* Les autres pages, sauf si le téléphone économise les données */
      if ((navigator as { connection?: { saveData?: boolean } }).connection?.saveData) return
      const { active } = await navigator.serviceWorker.ready
      setTimeout(() => active?.postMessage('completer'), 2000)
    }
    catch { /* navigation privée ou stockage plein : l'application marche sans */ }
  }, 1500))
})
