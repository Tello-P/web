import { http, type JsonLdCollection } from './http'
import type { ReviewInputPayload, ReviewOutput } from '../types/api'

export async function listReviewsByProfessor(professorId: string): Promise<ReviewOutput[]> {
  const { data } = await http.get<JsonLdCollection<ReviewOutput>>('/api/reviews', {
    params: { professor: professorId },
  })
  return data.member
}

export function createReview(payload: ReviewInputPayload) {
  return http.post('/api/reviews', payload)
}

export function updateReview(id: string, payload: ReviewInputPayload) {
  return http.put(`/api/reviews/${id}`, payload)
}

export async function likeReview(id: string): Promise<{ liked: boolean }> {
  const { data } = await http.post<{ liked: boolean }>(`/api/reviews/${id}/like`)
  return data
}
