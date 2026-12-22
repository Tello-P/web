/**
 * Destino tras el login: solo rutas internas. `redirect` viene en la URL, así
 * que cualquiera puede fabricar un enlace con un destino ajeno ("//otro.com").
 */
export function internalPath(target: unknown, fallback = '/'): string {
  if (typeof target !== 'string' || !target.startsWith('/')) return fallback
  try {
    const url = new URL(target, window.location.origin)
    return url.origin === window.location.origin && !url.pathname.startsWith('//') ? target : fallback
  } catch {
    return fallback
  }
}
