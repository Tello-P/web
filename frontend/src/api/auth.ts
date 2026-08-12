import { http } from './http'
import type { RegisterPayload } from '../types/api'

export function register(payload: RegisterPayload) {
  return http.post('/register', payload)
}

export function verifyEmail(token: string) {
  return http.post('/verify-email', { token })
}

export function changePassword(currentPassword: string, newPassword: string) {
  return http.post('/password/change', { currentPassword, newPassword })
}

// La respuesta es 204 exista o no la cuenta: el backend no distingue a
// propósito, para no convertir esto en un comprobador de correos registrados.
export function requestPasswordReset(email: string) {
  return http.post('/password/reset-request', { email })
}

export function resetPassword(token: string, newPassword: string) {
  return http.post('/password/reset', { token, newPassword })
}

export function deleteAccount(userId: string) {
  return http.delete(`/api/users/${userId}`)
}
