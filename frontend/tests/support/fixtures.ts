import type {
  DataRequest, Degree, ModerationQueueItem, Professor, ProfessorSearchResult,
  OwnReview, ProfessorSubject, Report, ReviewTag, Subject, University,
} from '../../src/types/api'

export const university = (o: Partial<University> = {}): University => ({
  '@id': '/api/universities/u1', id: 'u1', name: 'Universidad de Prueba', acronym: 'UDP', ...o,
})

export const degree = (o: Partial<Degree> = {}): Degree => ({
  '@id': '/api/degrees/d1', id: 'd1', name: 'Informática', status: 'published', university: '/api/universities/u1', ...o,
})

export const subject = (o: Partial<Subject> = {}): Subject => ({
  '@id': '/api/subjects/s1', id: 's1', name: 'Cálculo', year: 1, status: 'published', degree: '/api/degrees/d1', ...o,
})

export const professor = (o: Partial<Professor> = {}): Professor => ({
  '@id': '/api/professors/p1', id: 'p1', fullName: 'Marta Ruiz', status: 'published',
  rating: { average: 7.5, reviewCount: 12 }, reported: false, needsReview: false, ...o,
})

export const professorSubject = (o: Partial<ProfessorSubject> = {}): ProfessorSubject => ({
  '@id': '/api/professor_subjects/ps1', id: 'ps1', professor: '/api/professors/p1', subject: '/api/subjects/s1', status: 'published', ...o,
})

export const searchResult = (o: Partial<ProfessorSearchResult> = {}): ProfessorSearchResult => ({
  id: 'p1', fullName: 'Marta Ruiz', status: 'published', similarity: 0.9,
  universityAcronyms: ['UDP'], degreeNames: ['Informática'], subjectNames: ['Cálculo'], ...o,
})

export const ownReview = (o: Partial<OwnReview> = {}): OwnReview => ({
  id: 'r1', publicId: 'pub1', professorSubject: '/api/professor_subjects/ps1',
  professor: { id: 'p1', fullName: 'Marta Ruiz' }, subject: { id: 's1', name: 'Cálculo' },
  status: 'published', availability: 'public', updatedAt: '2026-05-01', academicYear: 2025,
  scoreGlobal: 8, scoreDifficulty: 6, scoreWorkload: 7, tags: [], ...o,
})

export const reviewTag = (o: Partial<ReviewTag> = {}): ReviewTag => ({
  '@id': '/api/review_tags/t1', id: 't1', name: 'Clases amenas', active: true, ...o,
})

export const queueItem = (o: Partial<ModerationQueueItem> = {}): ModerationQueueItem => ({
  type: 'professor', id: 'p1', summary: 'Marta Ruiz', context: '', status: 'pending', reported: false, reports: [], ...o,
})

/** Como lo manda la API: sin las claves que valen null. */
export function withoutNulls<T extends object>(o: T): T {
  return Object.fromEntries(Object.entries(o).filter(([, v]) => v !== null)) as T
}

export const report = (o: Partial<Report> = {}): Report => ({
  '@id': '/api/reports/rep1', id: 'rep1', target: { type: 'professor', id: 'p1', label: 'Marta Ruiz', professorId: 'p1' },
  reason: 'wrong_data', reasonOtherText: null, status: 'pending', resolutionNote: null,
  createdAt: '2026-05-01T10:00:00+00:00', resolvedAt: null, ...o,
})

export const dataRequest = (o: Partial<DataRequest> = {}): DataRequest => ({
  '@id': '/api/data_requests/dr1', id: 'dr1', subject: 'professor', type: 'supresion', requesterName: 'Marta Ruiz',
  requesterEmail: 'marta@udp.test', requesterMessage: null, professor: '/api/professors/p1', status: 'pending',
  slaDeadline: '2026-06-30T12:00:00+00:00', emailConfirmedAt: '2026-05-02T10:00:00+00:00', resolutionNote: null, ...o,
})
