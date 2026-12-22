// Lo que solo usa la administración. La API omite los campos null salvo en
// AdminReview: comparar siempre con `!= null`.
import type {
  DataRequest as BaseDataRequest, Degree, ModerationQueueItem, OwnReview, Professor, ProfessorStatus, ProfessorSubject, ReviewTag, Subject,
  University, UniversityDomain,
} from './api'

export type ModerableType = Exclude<ModerationQueueItem['type'], 'spike'>
export type ModerationAction = 'approve' | 'reject' | 'hide' | 'restore' | 'dismiss'
export type ReportTarget = 'professor' | 'degree' | 'subject' | 'review'
/** En `spike`, `id` es el del docente. */
export type QueueItem = ModerationQueueItem & { status: ProfessorStatus; review?: AdminReview | null }
export type QueueReport = QueueItem['reports'][number]

export type DataRequest = BaseDataRequest & { createdAt?: string; resolvedAt?: string | null }
export type DataRequestAction = 'move_to_in_review' | 'verify_identity' | 'revert_to_pending' | 'resolve' | 'reject'

export type AdminReview = OwnReview & { author: NonNullable<OwnReview['author']> }

/** GET /api/users. Nunca lleva el correo. */
export interface Account {
  id: string
  university?: { name: string; acronym: string } | null
  isVerified: boolean
  isBanned: boolean
  reviewCount?: number | null
}

export type DomainKind = UniversityDomain['kind']

export interface CatalogTypes {
  universities: University
  university_domains: UniversityDomain
  degrees: Degree
  subjects: Subject
  professors: Professor
  professor_subjects: ProfessorSubject
  review_tags: ReviewTag
}
