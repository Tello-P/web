import { getAll, http } from './http'
import type { ReviewTag } from '../types/api'

/** Solo las activas, salvo para administradores, que reciben también las retiradas. */
export function listReviewTags(): Promise<ReviewTag[]> {
  return getAll<ReviewTag>('/api/review_tags')
}

export async function createReviewTag(name: string): Promise<ReviewTag> {
  const { data } = await http.post<ReviewTag>('/api/review_tags', { name })
  return data
}

// PUT completo: sin `active`, el servidor volvería a su valor por defecto.
export async function updateReviewTag(iri: string, payload: { name: string; active: boolean }): Promise<ReviewTag> {
  const { data } = await http.put<ReviewTag>(iri, payload)
  return data
}

export async function deleteReviewTag(iri: string): Promise<void> {
  await http.delete(iri)
}
