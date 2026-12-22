import type { Attendance, QuestionKey } from '../types/ratings'

/** Lo contestado en el formulario de reseña, esté completo o no. */
export interface ReviewDraft {
  global: number | null
  difficulty: number | null
  workload: number | null
  year: number | null
  attested: boolean
  answers: Partial<Record<QuestionKey, boolean | null>>
  attendance: Attendance | null
  tags: string[]
}

// sessionStorage y no localStorage: en un ordenador compartido, el borrador
// diría a quién se iba a reseñar. Se pierde al cerrar la pestaña.
const PREFIX = 'docentrate:borrador:'
export const draftKey = (userId: string, pairId: string) => `${PREFIX}${userId}:${pairId}`

export function readDraft(key: string): ReviewDraft | null {
  try {
    return JSON.parse(sessionStorage.getItem(key) ?? 'null') as ReviewDraft | null
  } catch {
    return null
  }
}

export function saveDraft(key: string, draft: ReviewDraft): void {
  try {
    sessionStorage.setItem(key, JSON.stringify(draft))
  } catch {
    // Almacenamiento lleno o bloqueado: el formulario sigue funcionando.
  }
}

export const dropDraft = (key: string) => sessionStorage.removeItem(key)

export function clearDrafts(): void {
  for (const key of Object.keys(sessionStorage)) if (key.startsWith(PREFIX)) dropDraft(key)
}
