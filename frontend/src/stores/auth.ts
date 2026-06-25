import { defineStore } from 'pinia'
import { jwtDecode } from 'jwt-decode'
import { http, registerAuthHooks } from '../api/http'
import type { LoginPayload, LoginResponse } from '../types/api'

interface JwtPayload {
  user_identifier: string
  roles?: string[]
  exp: number
}

interface AuthState {
  accessToken: string | null
  roles: string[]
  userIdentifier: string | null
}

export const useAuthStore = defineStore('auth', {
  state: (): AuthState => ({
    accessToken: null,
    roles: [],
    userIdentifier: null,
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

    async logout(): Promise<void> {
      this.accessToken = null
      this.roles = []
      this.userIdentifier = null
      try {
        await http.post('/logout')
      } catch {
        // El token ya puede estar expirado/consumido; el estado local ya
        // se limpió arriba, así que el usuario queda deslogueado igualmente.
      }
    },

    /**
     * Refresh silencioso al arrancar la app (App.vue, onMounted): el access
     * token en memoria se pierde en cualquier recarga (F5), pero la cookie
     * de refresh sigue viva. Si no hay cookie o ya expiró, falla en
     * silencio — no autenticado, sin mostrar error al usuario.
     */
    async tryRestoreSession(): Promise<void> {
      try {
        await this.refresh()
      } catch {
        this.logout()
      }
    },
  },
})

registerAuthHooks({
  getAccessToken: () => useAuthStore().accessToken,
  onRefresh: () => useAuthStore().refresh(),
  onAuthFailure: () => useAuthStore().logout(),
})
