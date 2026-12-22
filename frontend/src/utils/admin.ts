import type { DomainKind, ModerableType, QueueItem } from '../types/admin'
import type { DataRequestType, ProfessorStatus } from '../types/api'
import type { ReportReason } from '../types/ratings'
import { errorMessage, errorStatus } from './errors'

export const TYPE_LABELS: Record<QueueItem['type'], string> = {
  professor: 'Docente', degree: 'Grado', subject: 'Asignatura', professor_subject: 'Vínculo', review: 'Reseña', spike: 'Pico de reseñas',
}

export const REASONS: Record<ReportReason, string> = {
  wrong_data: 'Un dato está mal', inappropriate: 'Es inapropiado', illegal: 'Contenido ilegal', other: 'Otro motivo',
}

export const DOMAIN_KINDS: Record<DomainKind, string> = {
  student: 'Estudiantes', alumni: 'Antiguos alumnos', staff: 'Personal (no puede registrarse)',
}

export const REQUEST_TYPES: Record<DataRequestType, string> = {
  acceso: 'Acceso a sus datos', rectificacion: 'Corrección de datos', oposicion: 'Oposición', supresion: 'Supresión', replica: 'Respuesta del docente',
}

const FEMININE: ModerableType[] = ['subject', 'review']
export function statusLabel(status: ProfessorStatus, type: ModerableType = 'professor'): string {
  const end = FEMININE.includes(type) ? 'a' : 'o'
  return { pending: 'Pendiente', published: `Publicad${end}`, hidden: `Ocult${end}`, rejected: `Rechazad${end}` }[status]
}

const when = new Intl.DateTimeFormat('es-ES', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' })
export const formatMoment = (iso: string) => when.format(new Date(iso))

/** Días que faltan para el plazo; negativo si ya ha pasado. */
export const daysLeft = (iso: string, now = Date.now()) => Math.ceil((new Date(iso).getTime() - now) / 86_400_000)

/**
 * Como errorMessage, pero sin enseñar el SQL que la API pone en el detalle de
 * los 409 de la base de datos: en su lugar, `conflict`.
 */
export function adminError(e: unknown, fallback: string, conflict = fallback): string {
  const message = errorMessage(e, fallback)
  if (message.includes('SQLSTATE')) return conflict
  if (errorStatus(e) === 404) return 'Ya no existe. Recarga la página para ver cómo está ahora.'
  return message
}

/** Primero lo que espera una decisión; el resto conserva el orden de la API. */
export const pendingFirst = <T extends { status: string }>(items: T[]): T[] =>
  [...items].sort((a, b) => Number(b.status === 'pending') - Number(a.status === 'pending'))

export const nameError = (name: string) => (name.trim() ? '' : 'Escribe el nombre.')
export function yearError(year: string): string {
  const n = Number(year)
  return Number.isInteger(n) && n >= 1 && n <= 6 ? '' : 'Escribe un curso del 1 al 6.'
}
