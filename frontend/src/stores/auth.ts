import { defineStore } from 'pinia'
import { jwtDecode } from 'jwt-decode'
import { http, registerAuthHooks } from '../api/http'
import { getMe } from '../api/users'
import { clearDrafts } from '../utils/draft'
import type { LoginPayload, LoginResponse, Me } from '../types/api'

interface JwtPayload {
  user_identifier: string
  roles?: string[]
  exp: number
}

interface AuthState {
  accessToken: string | null
  roles: string[]
  userIdentifier: string | null
  me: Me | null
}

export const useAuthStore = defineStore('auth', {
  state: (): AuthState => ({
    accessToken: null,
    roles: [],
    userIdentifier: null,
    me: null,
  }),

  getters: {
    isAuthenticated: (state) => state.accessToken !== null,
    hasRole: (state) => (role: string) => state.roles.includes(role),
  },

  actions: {
    setAccessToken(token: string) {
      this.accessToken = token
      const payload = jwtDecode<JwtPayload>(token)
      this.roles = payload.roles ?? []
      this.userIdentifier = payload.user_identifier
    },

    async login(payload: LoginPayload): Promise<void> {
      const { data } = await http.post<LoginResponse>('/login', payload)
      this.setAccessToken(data.token)
    },

    // POST /token/refresh no necesita body: el refresh token va en la
    // cookie HttpOnly, el navegador la adjunta solo (withCredentials).
    async refresh(): Promise<string> {
      const { data } = await http.post<LoginResponse>('/token/refresh')
      this.setAccessToken(data.token)
      return data.token
    },

    /** Id y universidad de la cuenta. Se pide una vez por sesión. */
    async loadMe(): Promise<Me> {
      this.me ??= await getMe()
      return this.me
    },

    /** Salir a propósito: además de la sesión, borra los borradores de esta pestaña. */
    async logout(): Promise<void> {
      clearDrafts()
      await this.endSession()
    },

    /** Sesión caducada: los borradores se quedan, atados a su cuenta. */
    async endSession(): Promise<void> {
      this.accessToken = null
      this.roles = []
      this.userIdentifier = null
      this.me = null
      try {
        await http.post('/logout')
      } catch {
        // El token ya puede estar expirado/consumido; el estado local ya
        // se limpió arriba, así que el usuario queda deslogueado igualmente.
      }
    },

    /**
     * Refresh silencioso al arrancar la app (guard del router): el access
     * token en memoria se pierde en cualquier recarga (F5), pero la cookie
     * de refresh sigue viva. Si no hay cookie o ya expiró, falla en
     * silencio — no autenticado, sin mostrar error al usuario.
     */
    async tryRestoreSession(): Promise<void> {
      try {
        await this.refresh()
      } catch {
        this.endSession()
      }
    },
  },
})

registerAuthHooks({
  getAccessToken: () => useAuthStore().accessToken,
  onRefresh: () => useAuthStore().refresh(),
  onAuthFailure: () => useAuthStore().endSession(),
})
