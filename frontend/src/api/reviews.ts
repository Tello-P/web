import { getAll, http, type JsonLdCollection } from './http'
import type { OwnReview } from '../types/api'
import type { PublicReview, ReviewInput } from '../types/ratings'

export interface ReviewQuery {
  professor?: string
  professorSubject?: string
  sort?: 'recent'
  page?: number
}
export const REVIEWS_PER_PAGE = 10

export async function listPublicReviews(query: ReviewQuery): Promise<{ items: PublicReview[]; total: number }> {
  const { data } = await http.get<JsonLdCollection<PublicReview>>('/api/reviews', {
    params: { ...query, itemsPerPage: REVIEWS_PER_PAGE },
  })
  return { items: data.member, total: data.totalItems ?? data.member.length }
}

export function listMyReviews(): Promise<OwnReview[]> {
  return getAll<OwnReview>('/api/me/reviews')
}

export async function createReview(payload: ReviewInput): Promise<OwnReview> {
  const { data } = await http.post<OwnReview>('/api/reviews', payload)
  return data
}

export async function updateReview(id: string, payload: ReviewInput): Promise<OwnReview> {
  const { data } = await http.put<OwnReview>(`/api/reviews/${id}`, payload)
  return data
}

export async function deleteReview(id: string): Promise<void> {
  await http.delete(`/api/reviews/${id}`)
}

/** Interruptor: marca o desmarca. Va con el publicId. */
export async function likeReview(publicId: string): Promise<{ liked: boolean }> {
  const { data } = await http.post<{ liked: boolean }>(`/api/reviews/${publicId}/like`)
  return data
}
