// La API omite los campos null: donde el tipo dice `?` o `| null` puede llegar
// undefined. Comparar siempre con `!= null`, nunca con `!== null`.
//
// Refleja lo que devuelve el backend (src/Entity y src/ApiResource). Las formas
// de la ficha y las reseñas están en ./ratings.
import type { Attendance, QuestionKey, ReportReason } from './ratings'

export type CatalogStatus = 'pending' | 'published' | 'rejected'
export type ProfessorStatus = CatalogStatus | 'hidden'

/** Nota pública: solo existe si alguna asignatura llega a 5 reseñas. */
export interface Rating { average: number; reviewCount: number }

export interface University {
  '@id': string
  id: string
  name: string
  acronym: string
}

export interface UniversityDomain {
  '@id': string
  id: string
  domain: string
  kind: 'student' | 'alumni' | 'staff'
  university: string
}

/** GET /api/me. Sin correo: no sale nunca por la API. */
export interface Me {
  id: string
  university?: { id: string; name: string; acronym: string } | null
  roles: string[]
}

export interface ProfessorSearchResult {
  id: string
  fullName: string
  status: ProfessorStatus
  similarity: number
  rating?: Rating | null
  universityAcronyms: string[]
  degreeNames: string[]
  subjectNames: string[]
}

export interface Degree {
  '@id': string
  id: string
  name: string
  status: CatalogStatus
  university: string
}

export interface Subject {
  '@id': string
  id: string
  name: string
  year: number
  status: CatalogStatus
  degree: string
}

/** `professor` y `subject` llegan como IRI, sin desplegar. */
export interface ProfessorSubject {
  '@id': string
  id: string
  professor: string
  subject: string
  status: CatalogStatus
}

export interface Professor {
  '@id': string
  id: string
  fullName: string
  status: ProfessorStatus
  rating?: Rating | null
  reported?: boolean
  needsReview?: boolean
}

/** GET /api/me/proposals: lo propio que sigue sin aprobar. */
export interface Proposal {
  type: 'professor' | 'degree' | 'subject' | 'professor_subject'
  id: string
  /** En un vínculo, el docente; `context` es entonces la asignatura. */
  name: string
  context: string
}

export interface ReviewTag {
  '@id': string
  id: string
  name: string
  active: boolean
}

/** Reseña completa: la ven su autor (/api/me/reviews) y la administración. */
export interface OwnReview extends Partial<Record<QuestionKey, boolean | null>> {
  /** UUID interno: sirve para editar, borrar y moderar. Nunca enseñarlo en público. */
  id: string
  publicId: string
  professorSubject: string
  professor: { id: string; fullName: string }
  subject: { id: string; name: string }
  status: 'published' | 'hidden'
  /** Qué parte se ha retirado, si se ha retirado algo; `pending` si falta aprobarlo. */
  availability: 'public' | 'pending' | 'professor' | 'degree' | 'subject' | 'link'
  updatedAt: string
  academicYear: number
  scoreGlobal: number
  scoreDifficulty: number
  scoreWorkload: number
  attendance?: Attendance | null
  tags: { id: string; name: string }[]
  /** Solo en /api/admin/reviews. */
  author?: { id: string; reviewCount: number; isBanned: boolean } | null
}

export interface RegisterPayload {
  email: string
  plainPassword: string
}

export interface LoginPayload {
  email: string
  password: string
}

export interface LoginResponse {
  token: string
}

// GET /api/admin/moderation: lo denunciado, los picos y lo propuesto por usuarios.
export interface ModerationQueueItem {
  type: 'professor' | 'degree' | 'subject' | 'professor_subject' | 'review' | 'spike'
  id: string
  summary: string
  context: string
  status: string
  reported: boolean
  reports: { id: string; reason: ReportReason; text?: string | null; createdAt: string }[]
  professor?: { id: string; fullName: string } | null
  /** Solo en las de tipo `review`: su contenido completo. */
  review?: OwnReview | null
  proposedBy?: { id: string } | null
}

export interface Report {
  '@id': string
  id: string
  /** Qué se denunció, aunque ya no sea público. */
  target?: { type: 'professor' | 'degree' | 'subject' | 'review'; id: string; label: string; professorId?: string } | null
  reason: ReportReason
  reasonOtherText?: string | null
  status: 'pending' | 'resolved' | 'dismissed'
  resolutionNote?: string | null
  createdAt: string
  resolvedAt?: string | null
}

export type DataRequestType = 'acceso' | 'rectificacion' | 'oposicion' | 'supresion' | 'replica'

/** De quién son los datos: docente con ficha, quien tiene cuenta u otra persona. */
export type DataSubject = 'professor' | 'account' | 'other'

export interface DataRequest {
  '@id': string
  id: string
  type: DataRequestType
  requesterName: string
  requesterEmail?: string | null
  requesterMessage?: string | null
  subject: DataSubject
  /** Cómo encontrar sus datos, si no indicó una ficha. */
  about?: string | null
  /** IRI de la cuenta, si la envió desde ella. Su correo no se enseña. */
  account?: string | null
  emailConfirmedAt?: string | null
  institutionalEmail?: { university: string; kind: 'student' | 'alumni' | 'staff'; matchesProfessor: boolean } | null
  professor?: string | null
  status: 'pending' | 'in_review' | 'resolved' | 'rejected'
  slaDeadline: string
  identityVerifiedAt?: string | null
  resolutionNote?: string | null
}

export interface DataRequestPayload {
  subject: DataSubject
  type: DataRequestType
  requesterName: string
  requesterEmail: string
  message: string
  about?: string
  /** IRI; el servidor responde igual exista o no. */
  professor?: string
  /** Campo trampa: una persona siempre lo deja vacío. */
  honeypot: string
}
