import { ref } from 'vue'

export const offline = ref(false)
/** Se ha desplegado otra versión y esta pestaña ya no encuentra sus ficheros. */
export const outdated = ref(false)
let pendingPath: string | null = null

export function watchAppStatus(): void {
  offline.value = !navigator.onLine
  window.addEventListener('online', () => { offline.value = false })
  window.addEventListener('offline', () => { offline.value = true })
  // Sin red también fallan: ahí el aviso que toca es el de conexión.
  window.addEventListener('vite:preloadError', () => { outdated.value = navigator.onLine })
}

/** La página a la que se iba cuando falló la carga, para llegar tras actualizar. */
export function rememberDestination(path: string): void {
  pendingPath = path
}

export function updateApp(): void {
  if (pendingPath) window.location.assign(pendingPath)
  else window.location.reload()
}
