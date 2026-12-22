import { getAll, http } from './http'
import type { ReviewInputPayload, ReviewOutput } from '../types/api'

export function listReviewsByProfessor(professorId: string): Promise<ReviewOutput[]> {
  return getAll<ReviewOutput>('/api/reviews', { professor: professorId })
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
