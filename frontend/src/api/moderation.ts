import { http, type JsonLdCollection } from './http'
import type {
  DataRequest,
  DataRequestResolutionPayload,
  ModerationQueueItem,
  Report,
  ReportResolutionPayload,
} from '../types/api'

export async function listModerationQueue(): Promise<ModerationQueueItem[]> {
  const { data } = await http.get<JsonLdCollection<ModerationQueueItem>>('/admin/moderation')
  return data.member
}

export function moderateReview(id: string, action: 'hide' | 'restore') {
  return http.post(`/reviews/${id}/moderate`, { action })
}

export function moderateProfessor(id: string, action: 'approve' | 'reject' | 'hide' | 'restore') {
  return http.post(`/professors/${id}/moderate`, { action })
}

export async function listReports(): Promise<Report[]> {
  const { data } = await http.get<JsonLdCollection<Report>>('/reports')
  return data.member
}

export function resolveReport(id: string, payload: ReportResolutionPayload) {
  return http.post(`/reports/${id}/resolve`, payload)
}

export async function listDataRequests(): Promise<DataRequest[]> {
  const { data } = await http.get<JsonLdCollection<DataRequest>>('/data_requests')
  return data.member
}

export function resolveDataRequest(id: string, payload: DataRequestResolutionPayload) {
  return http.post(`/data_requests/${id}/resolve`, payload)
}
