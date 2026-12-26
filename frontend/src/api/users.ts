import { getAll, http } from './http'
import type { DataRequestPayload, Me, Proposal } from '../types/api'
import type { ReportInput } from '../types/ratings'

export async function getMe(): Promise<Me> {
  const { data } = await http.get<Me>('/api/me')
  return data
}

export function listMyProposals(): Promise<Proposal[]> {
  return getAll<Proposal>('/api/me/proposals')
}

export type ReportTarget = { professor: string } | { subject: string } | { degree: string } | { review: string }

/** Sin cuenta. Una reseña se indica por su publicId; lo demás, por IRI. */
export async function submitReport(target: ReportTarget, report: ReportInput): Promise<void> {
  await http.post('/api/reports', { ...target, ...report })
}

/** El enlace del acuse: demuestra que el correo es suyo. */
export async function confirmDataRequest(token: string): Promise<void> {
  await http.post('/api/data_requests/confirm', { token })
}

/** Todo lo que hay unido a la cuenta. Pide la contraseña aunque haya sesión. */
export async function exportMyData(password: string): Promise<unknown> {
  const { data } = await http.post<unknown>('/api/me/export', { password })
  return data
}

/** Derechos sobre los datos y peticiones de réplica. Con `subject: 'account'`, desde la sesión. */
export async function submitDataRequest(payload: DataRequestPayload): Promise<void> {
  await http.post('/api/data_requests', payload)
}
