const clean = (url: string) => url.replace(/\/+$/, '')

export const BASE_URL = clean(process.env.E2E_BASE_URL ?? 'http://localhost:5173')
export const API_URL = clean(process.env.E2E_API_URL ?? 'http://localhost:8080')
export const MAILPIT_URL = clean(process.env.E2E_MAILPIT_URL ?? 'http://localhost:8025')

export const EMAIL_DOMAIN = 'udp.test'
export const PASSWORD = 'Clave-larga-e2e-2026'

// Cuentas de AppFixtures: solo para entrar, nunca se modifican.
export const ADMIN = { email: 'admin@udp.test', password: 'admin1234' }
export const STUDENT = { email: 'estudiante@udp.test', password: 'estudiante1234' } // gitleaks:allow (cuenta de fixtures, solo dev)
