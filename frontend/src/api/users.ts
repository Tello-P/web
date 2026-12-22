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

/** Derechos sobre los datos y peticiones de réplica. Sin cuenta. */
export async function submitDataRequest(payload: DataRequestPayload): Promise<void> {
  await http.post('/api/data_requests', payload)
}
