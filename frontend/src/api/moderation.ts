import { http, type JsonLdCollection } from './http'
import type {
  DataRequest,
  DataRequestResolutionPayload,
  ModerationQueueItem,
  ProfessorClaimPayload,
  Report,
  ReportResolutionPayload,
} from '../types/api'

export async function listModerationQueue(): Promise<ModerationQueueItem[]> {
  const { data } = await http.get<JsonLdCollection<ModerationQueueItem>>('/api/admin/moderation')
  return data.member
}

export function moderateReview(id: string, action: 'hide' | 'restore') {
  return http.post(`/api/reviews/${id}/moderate`, { action })
}

export function moderateProfessor(id: string, action: 'approve' | 'reject' | 'hide' | 'restore' | 'dismiss') {
  return http.post(`/api/professors/${id}/moderate`, { action })
}

export async function listReports(): Promise<Report[]> {
  const { data } = await http.get<JsonLdCollection<Report>>('/api/reports')
  return data.member
}

export async function resolveReport(id: string, payload: ReportResolutionPayload): Promise<Report> {
  const { data } = await http.post<Report>(`/api/reports/${id}/resolve`, payload)
  return data
}

export async function listDataRequests(): Promise<DataRequest[]> {
  const { data } = await http.get<JsonLdCollection<DataRequest>>('/api/data_requests')
  return data.member
}

export function resolveDataRequest(id: string, payload: DataRequestResolutionPayload) {
  return http.post(`/api/data_requests/${id}/resolve`, payload)
}

export function submitProfessorClaim(payload: ProfessorClaimPayload) {
  return http.post('/api/data_requests', payload)
}
