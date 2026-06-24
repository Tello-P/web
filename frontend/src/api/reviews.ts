import { http, type JsonLdCollection } from './http'
import type { ReviewInputPayload, ReviewOutput, ReviewTag } from '../types/api'

export async function listReviewsByProfessor(professorId: string): Promise<ReviewOutput[]> {
  const { data } = await http.get<JsonLdCollection<ReviewOutput>>('/reviews', {
    params: { professor: professorId },
  })
  return data.member
}

export async function listReviewTags(): Promise<ReviewTag[]> {
  const { data } = await http.get<JsonLdCollection<ReviewTag>>('/review_tags')
  return data.member
}

export function createReview(payload: ReviewInputPayload) {
  return http.post('/reviews', payload)
}

export function updateReview(id: string, payload: ReviewInputPayload) {
  return http.put(`/reviews/${id}`, payload)
}

export function likeReview(id: string) {
  return http.post(`/reviews/${id}/like`)
}
