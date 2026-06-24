import { http } from './http'
import type { RegisterPayload } from '../types/api'

export function register(payload: RegisterPayload) {
  return http.post('/register', payload)
}

export function verifyEmail(token: string) {
  return http.post('/verify-email', { token })
}
