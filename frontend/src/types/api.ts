// La API omite los campos null: donde el tipo dice `| null` puede llegar
// undefined. Comparar siempre con `!= null`, nunca con `!== null`.
//
// Refleja los DTOs reales del backend (backend/src/ApiResource), no las
// entidades Doctrine — la API nunca expone las entidades directamente.

export interface University {
  '@id': string
  id: string
  name: string
  acronym: string
  emailDomain?: string
}

export interface User {
  '@id': string
  id: string
  username: string
}

export interface ProfessorSearchResult {
  id: string
  fullName: string
  status: 'pending' | 'published' | 'hidden' | 'rejected'
  similarity: number
  universityAcronyms: string[]
  degreeNames: string[]
  subjectNames: string[]
}

export interface Degree {
  '@id': string
  id: string
  name: string
  university: string
}

export interface Subject {
  '@id': string
  id: string
  name: string
  year: number
  degree: string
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
  active: boolean
}

export interface ReviewOutput {
  '@id': string
  id: string
  username: string
  date: string
  subjectName: string
  subjectIri: string
  degreeIri: string
  degreeName: string
  userId: string
  likeCount: number
  likedByMe: boolean
  scoreGlobal: number
  scoreDifficulty: number | null
  scoreWorkload: number | null
  scoreExamDifficulty: number | null
  // General
  attendanceMandatory: boolean | null
  attendanceCountsForGrade: boolean | null
  manyAssignments: boolean | null
  assignmentsWeightMoreThanExam: boolean | null
  allowsNotesInExam: boolean | null
  participationBoostsGrade: boolean | null
  explainsWell: boolean | null
  accessible: boolean | null
  examIsTest: boolean | null
  givesSecondChances: boolean | null
  followsFixedSyllabus: boolean | null
  gradesQuickly: boolean | null
  // Exámenes
  repeatsOldExams: boolean | null
  wrongAnswerPenalty: boolean | null
  wrongAnswerPenaltyAmount: string | null
  reusesOldQuestions: boolean | null
  givesClosedSyllabus: boolean | null
  unexpectedExams: boolean | null
  sharesSampleExams: boolean | null
  allowsCalculatorFormulaSheet: boolean | null
  roundsUpFinalGrade: boolean | null
  // Trucos para aprobar
  hasPartialExams: boolean | null
  savesPartialGrades: boolean | null
  assignmentsBoostGradeALot: boolean | null
  hasFinalExam: boolean | null
  canPassWithoutAttending: boolean | null
  extraPoints: boolean | null
  averagesEvenIfFail: boolean | null
  reputationHard: boolean | null
  // Logística
  takesAttendance: boolean | null
  attendanceFrequency: string | null
  penalizesSpelling: boolean | null
  allowsLateSubmissions: boolean | null
  requiresTutoringSessions: boolean | null
  hasRecordedClassesOrOnlineMaterial: boolean | null
  // Etiquetas: incluye las retiradas que la reseña ya llevaba
  tags: { id: string; name: string }[]
}

export interface ReviewInputPayload {
  professorSubject: string
  scoreGlobal: number
  scoreDifficulty: number | null
  scoreWorkload: number | null
  scoreExamDifficulty: number | null
  attendanceMandatory: boolean | null
  attendanceCountsForGrade: boolean | null
  manyAssignments: boolean | null
  assignmentsWeightMoreThanExam: boolean | null
  allowsNotesInExam: boolean | null
  participationBoostsGrade: boolean | null
  explainsWell: boolean | null
  accessible: boolean | null
  examIsTest: boolean | null
  givesSecondChances: boolean | null
  followsFixedSyllabus: boolean | null
  gradesQuickly: boolean | null
  repeatsOldExams: boolean | null
  wrongAnswerPenalty: boolean | null
  wrongAnswerPenaltyAmount: string | null
  reusesOldQuestions: boolean | null
  givesClosedSyllabus: boolean | null
  unexpectedExams: boolean | null
  sharesSampleExams: boolean | null
  allowsCalculatorFormulaSheet: boolean | null
  roundsUpFinalGrade: boolean | null
  hasPartialExams: boolean | null
  savesPartialGrades: boolean | null
  assignmentsBoostGradeALot: boolean | null
  hasFinalExam: boolean | null
  canPassWithoutAttending: boolean | null
  extraPoints: boolean | null
  averagesEvenIfFail: boolean | null
  reputationHard: boolean | null
  takesAttendance: boolean | null
  attendanceFrequency: string | null
  penalizesSpelling: boolean | null
  allowsLateSubmissions: boolean | null
  requiresTutoringSessions: boolean | null
  hasRecordedClassesOrOnlineMaterial: boolean | null
  /** IRI de ReviewTag; en un PUT sustituyen a las anteriores */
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
  reviewComment?: string | null
  professor: string | null
  subject: string | null
  degree: string | null
  targetUser: string | null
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
  requesterMessage: string | null
  professor: string | null
  status: 'pending' | 'in_review' | 'resolved' | 'rejected'
  slaDeadline: string
  identityVerifiedAt?: string | null
  resolutionNote: string | null
}

export interface ProfessorClaimPayload {
  type: 'supresion' | 'oposicion' | 'rectificacion'
  requesterName: string
  requesterEmail: string
  message: string
  professor: string
  honeypot: string
}

export interface DataRequestResolutionPayload {
  action: 'move_to_in_review' | 'resolve' | 'reject' | 'revert_to_pending' | 'verify_identity'
  resolutionNote?: string
  professorId?: string
}
