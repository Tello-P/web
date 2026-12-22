import { getAll, http } from './http'
import type {
  DataRequest,
  DataRequestResolutionPayload,
  ModerationQueueItem,
  ProfessorClaimPayload,
  Report,
  ReportResolutionPayload,
} from '../types/api'

export function listModerationQueue(): Promise<ModerationQueueItem[]> {
  return getAll<ModerationQueueItem>('/api/admin/moderation')
}

export function moderateReview(id: string, action: 'hide' | 'restore') {
  return http.post(`/api/reviews/${id}/moderate`, { action })
}

export function moderateProfessor(id: string, action: 'approve' | 'reject' | 'hide' | 'restore' | 'dismiss') {
  return http.post(`/api/professors/${id}/moderate`, { action })
}

export function listReports(): Promise<Report[]> {
  return getAll<Report>('/api/reports')
}

export async function resolveReport(id: string, payload: ReportResolutionPayload): Promise<Report> {
  const { data } = await http.post<Report>(`/api/reports/${id}/resolve`, payload)
  return data
}

export function listDataRequests(): Promise<DataRequest[]> {
  return getAll<DataRequest>('/api/data_requests')
}

export function resolveDataRequest(id: string, payload: DataRequestResolutionPayload) {
  return http.post(`/api/data_requests/${id}/resolve`, payload)
}

export function submitProfessorClaim(payload: ProfessorClaimPayload) {
  return http.post('/api/data_requests', payload)
}
