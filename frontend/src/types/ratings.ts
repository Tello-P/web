/** Formas de la API de la ficha: resumen, reseñas, alta de una reseña y denuncias. */

export type QuestionKey =
  | 'explainsWell' | 'accessible' | 'gradesQuickly' | 'hasRecordedClassesOrOnlineMaterial'
  | 'hasPartialExams' | 'examIsTest' | 'wrongAnswerPenalty' | 'allowsMaterialInExam'
  | 'sharesSampleExams' | 'examMatchesClass'
export type Attendance = 'essential' | 'counts' | 'optional'
export type Measure = 'global' | 'difficulty' | 'workload'

export interface ScoreSummary {
  average: number
  /** Diez posiciones: cuántos estudiantes han puesto un 1, un 2… un 10. */
  distribution: number[]
}
export type Scores = Record<Measure, ScoreSummary>
export interface AnswerCount { key: QuestionKey; yes: number; no: number }
export interface TagCount { id: string; name: string; count: number }
export interface YearSpan { from: number; to: number }
/** Texto plano acordado con el docente y publicado por el administrador. */
export interface TeacherReply { text: string; date: string }

interface SubjectSummaryBase {
  professorSubject: string
  subject: { id: string; name: string; year?: number }
  degree: { id: string; name: string }
  university: { id: string; name: string; acronym: string }
  reviewCount: number
  reply?: TeacherReply | null
  /** Hay una denuncia pendiente. No se sabe de quién, cuántas ni por qué. */
  reported?: boolean
}
export interface PublishedSubject extends SubjectSummaryBase {
  published: true
  scores: Scores
  questions: AnswerCount[]
  attendance: Record<Attendance, number>
  tags: TagCount[]
  academicYears: YearSpan
}
/** Todavía sin ninguna reseña. */
export interface PendingSubject extends SubjectSummaryBase { published: false }
export type SubjectSummary = PublishedSubject | PendingSubject

export interface ProfessorSummary {
  minReviews: number
  reported?: boolean
  overall?: { reviewCount: number; scores: Scores } | null
  subjects: SubjectSummary[]
}

export type Answers = Partial<Record<QuestionKey, boolean | null>>

/** Reseña pública: sin autor ni fecha, solo el curso. */
export interface PublicReview extends Answers {
  publicId: string
  professorSubject: string
  subject: { id: string; name: string }
  academicYear: number
  scoreGlobal: number
  scoreDifficulty: number
  scoreWorkload: number
  attendance?: Attendance | null
  tags: { id: string; name: string }[]
  likeCount: number
  likedByMe?: boolean
  mine?: boolean
  reported?: boolean
}

export interface ReviewInput extends Answers {
  professorSubject: string
  scoreGlobal: number
  scoreDifficulty: number
  scoreWorkload: number
  academicYear: number
  attested: true
  attendance: Attendance | null
  tags: string[]
}

export type ReportReason = 'wrong_data' | 'inappropriate' | 'illegal' | 'other'
export interface ReportInput { reason: ReportReason; reasonOtherText?: string; contactEmail?: string; honeypot: string }
