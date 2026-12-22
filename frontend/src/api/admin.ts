import { getAll, http, type JsonLdCollection } from './http'
import type {
  Account, AdminReview, CatalogTypes, DataRequest, DataRequestAction, ModerableType, ModerationAction, QueueItem,
} from '../types/admin'
import type { Report } from '../types/api'
import type { ProfessorSummary, TeacherReply } from '../types/ratings'

const PATHS: Record<ModerableType, string> = {
  professor: 'professors', degree: 'degrees', subject: 'subjects', professor_subject: 'professor_subjects', review: 'reviews',
}

export const idOf = (iri: string) => iri.slice(iri.lastIndexOf('/') + 1)

export const listQueue = () => getAll<QueueItem>('/api/admin/moderation')

export async function moderate(type: ModerableType, id: string, action: ModerationAction): Promise<void> {
  await http.post(`/api/${PATHS[type]}/${id}/moderate`, { action })
}

export const listReports = () => getAll<Report>('/api/reports')

export async function resolveReport(id: string, action: 'uphold' | 'dismiss', note = ''): Promise<void> {
  await http.post(`/api/reports/${id}/resolve`, { action, ...(note.trim() && { resolutionNote: note.trim() }) })
}

export const listDataRequests = () => getAll<DataRequest>('/api/data_requests')

export async function advanceDataRequest(
  id: string, action: DataRequestAction, { professorId = '', note = '' }: { professorId?: string; note?: string } = {},
): Promise<void> {
  await http.post(`/api/data_requests/${id}/resolve`, {
    action, ...(professorId && { professorId }), ...(note.trim() && { resolutionNote: note.trim() }),
  })
}

export const listReviewsOf = (professorId: string) => getAll<AdminReview>('/api/admin/reviews', { professor: professorId })

/**
 * Respuestas publicadas, por IRI de vínculo. La API solo las enseña en el
 * resumen público: si la ficha no está publicada da un 404, y aquí null.
 */
export async function getReplies(professorId: string): Promise<Record<string, TeacherReply | null> | null> {
  try {
    const { data } = await http.get<ProfessorSummary>(`/api/professors/${professorId}/summary`)
    return Object.fromEntries(data.subjects.map((s) => [s.professorSubject, s.reply ?? null]))
  } catch (e) {
    if ((e as { response?: { status?: number } }).response?.status === 404) return null
    throw e
  }
}

export async function saveReply(linkId: string, text: string): Promise<TeacherReply> {
  const { data } = await http.put<TeacherReply>(`/api/admin/professor_subjects/${linkId}/reply`, { text })
  return data
}

export async function deleteReply(linkId: string): Promise<void> {
  await http.delete(`/api/admin/professor_subjects/${linkId}/reply`)
}

export async function listAccounts(page: number, onlyBanned: boolean): Promise<{ accounts: Account[]; total: number; more: boolean }> {
  const { data } = await http.get<JsonLdCollection<Account>>('/api/users', { params: { page, ...(onlyBanned && { isBanned: true }) } })
  return { accounts: data.member, total: data.totalItems ?? data.member.length, more: !!data.view?.next }
}

export async function getAccount(id: string): Promise<Account> {
  const { data } = await http.get<Account>(`/api/users/${id}`)
  return data
}

export async function getOwnId(): Promise<string> {
  const { data } = await http.get<{ id: string }>('/api/me')
  return data.id
}

export async function setBanned(id: string, banned: boolean): Promise<void> {
  await http.post(`/api/users/${id}/ban`, { action: banned ? 'ban' : 'unban' })
}

// Catálogo: mismas operaciones para todas las colecciones.

export const listCatalog = <K extends keyof CatalogTypes>(kind: K, filters?: Record<string, string>) =>
  getAll<CatalogTypes[K]>(`/api/${kind}`, filters)

/** `id` puede ser también una IRI. */
export async function getCatalogItem<K extends keyof CatalogTypes>(kind: K, id: string): Promise<CatalogTypes[K]> {
  const { data } = await http.get<CatalogTypes[K]>(`/api/${kind}/${idOf(id)}`)
  return data
}

type Body<K extends keyof CatalogTypes> = Partial<Omit<CatalogTypes[K], '@id' | 'id' | 'status'>>

export async function createCatalogItem<K extends keyof CatalogTypes>(kind: K, body: Body<K>): Promise<CatalogTypes[K]> {
  const { data } = await http.post<CatalogTypes[K]>(`/api/${kind}`, body)
  return data
}

/** PUT completo: lo que no se envía vuelve a su valor por defecto. */
export async function updateCatalogItem<K extends keyof CatalogTypes>(kind: K, id: string, body: Body<K>): Promise<void> {
  await http.put(`/api/${kind}/${id}`, body)
}

export async function deleteCatalogItem(kind: keyof CatalogTypes, id: string): Promise<void> {
  await http.delete(`/api/${kind}/${id}`)
}
