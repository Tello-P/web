import { getAll } from './http'
import type { ReviewTag } from '../types/api'

/** Solo las activas, salvo para administradores, que reciben también las retiradas. */
export function listReviewTags(): Promise<ReviewTag[]> {
  return getAll<ReviewTag>('/api/review_tags')
}
