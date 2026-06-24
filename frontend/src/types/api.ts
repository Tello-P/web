// Refleja los DTOs reales del backend (backend/src/ApiResource), no las
// entidades Doctrine — la API nunca expone las entidades directamente.

export interface University {
  '@id': string
  id: string
  name: string
  acronym: string
}

export interface ProfessorSearchResult {
  id: string
  fullName: string
  status: 'pending' | 'published' | 'hidden' | 'rejected'
  similarity: number
}

export interface Subject {
  '@id': string
  id: string
  name: string
  year: number
}

// ProfessorSubject (backend/src/Entity/ProfessorSubject.php) no tiene
// output DTO propio: serializa professor/subject como IRIs (strings), no
// expandidos — hace falta un segundo fetch a Subject para mostrar su
// nombre en el formulario de reseña.
export interface ProfessorSubject {
  '@id': string
  id: string
  professor: string
  subject: string
}

// Verificado contra el servidor real: el getter isClaimed() se serializa
// como 'claimed' (convención del normalizer de Symfony para getters is*),
// no como 'isClaimed'.
export interface Professor {
  '@id': string
  id: string
  fullName: string
  status: 'pending' | 'published' | 'hidden' | 'rejected'
  sumScoreGlobal: number
  reviewCount: number
  globalRatingCache: number
  claimed: boolean
}

export interface ReviewTag {
  '@id': string
  id: string
  name: string
}

// Salida real de ReviewOutputProvider::map(): username (nunca email),
// date truncada a día (formato 'Y-m-d', ej. "2026-06-23", sin hora).
export interface ReviewOutput {
  id: string
  username: string
  scoreGlobal: number
  scoreEase: number
  scoreLearning: number
  description: string
  tips: string
  date: string
  tags: string[]
}

// Contrato real de ReviewInput (backend/src/ApiResource/ReviewInput.php):
// professorSubject es una IRI ('/api/professor_subjects/{id}'), tags son
// IDs UUID *no* IRIs — asimetría real del backend, no un error de tipado.
export interface ReviewInputPayload {
  professorSubject: string
  scoreGlobal: number
  scoreEase: number
  scoreLearning: number
  description: string
  tips: string
  academicYear: number
  tags: string[]
}

// Contrato real de RegisterInput (backend/src/Dto/RegisterInput.php).
export interface RegisterPayload {
  email: string
  username: string
  plainPassword: string
}

export interface LoginPayload {
  email: string
  password: string
}

export interface LoginResponse {
  token: string
}

// GET /admin/moderation (backend/src/ApiResource/ModerationQueueItem.php):
// cola combinada Report pending + Professor pending, 'reported' marca si
// hay al menos una denuncia pendiente sobre el item.
export interface ModerationQueueItem {
  type: 'review' | 'professor'
  id: string
  summary: string
  status: string
  reported: boolean
}

export interface Report {
  '@id': string
  id: string
  review: string | null
  professor: string | null
  reason: string
  reasonOtherText: string | null
  status: 'pending' | 'resolved' | 'dismissed'
  resolutionNote: string | null
  createdAt: string
  resolvedAt: string | null
}

// action de POST /reports/{id}/resolve: 'uphold' oculta/rechaza el
// contenido denunciado y marca el Report resolved; 'dismiss' lo deja
// intacto y marca dismissed.
export interface ReportResolutionPayload {
  action: 'uphold' | 'dismiss'
  resolutionNote?: string
}

export interface DataRequest {
  '@id': string
  id: string
  type: string
  requesterName: string
  requesterEmail: string
  professor: string | null
  status: 'pending' | 'in_review' | 'resolved' | 'rejected'
  slaDeadline: string
  resolutionNote: string | null
}

export interface DataRequestResolutionPayload {
  action: 'move_to_in_review' | 'resolve' | 'reject' | 'revert_to_pending' | 'verify_identity'
  resolutionNote?: string
  professorId?: string
}
