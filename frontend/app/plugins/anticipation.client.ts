/**
 * Écrans prêts avant le clic : au survol d'un lien (souris), puis, une fois l'application au repos, pour les écrans du menu.
 * Le départ au moment du clic et au démarrage est dans middleware/auth.global.ts.
 */
export default defineNuxtPlugin(() => {
  const { utilisateur } = useAuth()
  const route = useRoute()
  const liaison = (navigator as { connection?: { saveData?: boolean, effectiveType?: string } }).connection
  const economiser = () => !!liaison?.saveData || /2g/.test(liaison?.effectiveType ?? '')

  /* Survol : 80 ms d'arrêt sur le lien, une seule lecture pour une fiche, 60 survols par minute au plus */
  let attente: ReturnType<typeof setTimeout> | undefined
  let survole: string | null = null
  let survols: number[] = []
  document.addEventListener('pointerover', (evenement) => {
    if (evenement.pointerType !== 'mouse') return
    const lien = (evenement.target as Element | null)?.closest?.('a[href^="/"]')
    const adresse = lien?.getAttribute('href') ?? null
    if (adresse === survole) return
    survole = adresse
    clearTimeout(attente)
    if (!adresse || lien?.hasAttribute('download') || lien?.getAttribute('target') === '_blank') return
    attente = setTimeout(() => {
      if (!utilisateur.value || adresse === route.fullPath || economiser()) return
      survols = survols.filter(moment => Date.now() - moment < 60_000)
      if (survols.length >= 60) return
      survols.push(Date.now())
      anticiper(lecturesEcran(adresse, utilisateur.value).slice(0, /^\/[^/]+\/[^/]+$/.test(adresse) ? 1 : undefined))
    }, 80)
  }, { passive: true })

  /* Au repos : une fois par compte ouvert, 3 s après son arrivée */
  let prepare: number | null = null
  watch(() => utilisateur.value?.id, (id) => {
    if (!id || prepare === id) return
    prepare = id
    setTimeout(() => {
      if (utilisateur.value?.id !== id || document.hidden || economiser()) return
      anticiper(lecturesAuRepos(utilisateur.value, route.path), { discret: true })
    }, 3000)
  }, { immediate: true })
})
