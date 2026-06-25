import { http } from './http'
import type { User } from '../types/api'

export async function updateUsername(userId: string, username: string): Promise<User> {
  const { data } = await http.patch<User>(`/api/users/${userId}`, { username }, {
    headers: { 'Content-Type': 'application/merge-patch+json' },
  })
  return data
}

export async function submitReport(payload: {
  reason: string
  reasonOtherText?: string | null
  review?: string | null
  professor?: string | null
  subject?: string | null
  degree?: string | null
  targetUser?: string | null
}): Promise<void> {
  await http.post('/api/reports', payload)
}
