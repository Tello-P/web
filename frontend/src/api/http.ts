import axios, { type InternalAxiosRequestConfig } from 'axios'

// El refresh token vive en una cookie HttpOnly (Gesdinet, ver
// backend/config/packages/gesdinet_jwt_refresh_token.yaml) — el navegador
// la envía solo si withCredentials es true en cada petición cross-origin.
// La API solo negocia application/ld+json (verificado contra el servidor
// real: pedir application/json devuelve 406). Las colecciones llegan como
// JSON-LD ({ '@context', '@type': 'Collection', member: [...] }), no como
// array plano — cada función de api/*.ts que lista una colección debe leer
// `.member`, no asumir un array en la raíz de la respuesta.
export const http = axios.create({
  baseURL: import.meta.env.VITE_API_BASE_URL,
  withCredentials: true,
  headers: {
    Accept: 'application/ld+json',
    'Content-Type': 'application/ld+json',
  },
})

export interface JsonLdCollection<T> {
  '@context': string
  '@id': string
  '@type': string
  totalItems?: number
  member: T[]
}

interface RetriableConfig extends InternalAxiosRequestConfig {
  _retried?: boolean
}

let getAccessToken: (() => string | null) | null = null
let onRefresh: (() => Promise<string>) | null = null
let onAuthFailure: (() => void) | null = null

/**
 * El store de auth se registra aquí en vez de que http.ts importe el store
 * directamente: evita un ciclo de imports (el store usa `http` para llamar
 * a la API, http necesita leer el token del store).
 */
export function registerAuthHooks(hooks: {
  getAccessToken: () => string | null
  onRefresh: () => Promise<string>
  onAuthFailure: () => void
}): void {
  getAccessToken = hooks.getAccessToken
  onRefresh = hooks.onRefresh
  onAuthFailure = hooks.onAuthFailure
}

http.interceptors.request.use((config) => {
  const token = getAccessToken?.()
  if (token) {
    config.headers.Authorization = `Bearer ${token}`
  }
  return config
})

// Promesa de refresh compartida por todas las peticiones en curso: si el
// access token expira mientras hay varias peticiones en vuelo, solo la
// primera dispara POST /token/refresh — el refresh token es de un solo uso
// (single_use: true en Gesdinet), así que dos llamadas paralelas a refresh
// invalidarían la segunda.
let sharedRefresh: Promise<string> | null = null

http.interceptors.response.use(
  (response) => response,
  async (error) => {
    const config = error.config as RetriableConfig | undefined

    // La propia llamada de refresh nunca se reintenta a través de este
    // interceptor: si /token/refresh devuelve 401, el problema es el
    // refresh token (expirado/ya usado), no el access token, y reintentarla
    // aquí entraría en bucle contra sí misma.
    const isRefreshCall = config?.url?.includes('/token/refresh')

    if (error.response?.status === 401 && config && !config._retried && !isRefreshCall) {
      config._retried = true

      try {
        if (!sharedRefresh) {
          sharedRefresh = (onRefresh?.() ?? Promise.reject(new Error('Auth no inicializado')))
            .finally(() => {
              sharedRefresh = null
            })
        }
        const newAccessToken = await sharedRefresh
        config.headers.Authorization = `Bearer ${newAccessToken}`
        return http(config)
      } catch (refreshError) {
        onAuthFailure?.()
        return Promise.reject(refreshError)
      }
    }

    return Promise.reject(error)
  },
)
