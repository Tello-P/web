import { reply, collection } from './server'
import { server } from './context'
import { degree, professor, professorSubject, subject } from './fixtures'
import type { ProfessorSummary, PublicReview, PublishedSubject, ScoreSummary } from '../../src/types/ratings'

const score: ScoreSummary = { average: 7.1, distribution: [0, 0, 0, 1, 1, 2, 3, 3, 1, 1] }
const base = {
  degree: { id: 'd1', name: 'Informática' }, university: { id: 'u1', name: 'Universidad de Prueba', acronym: 'UDP' }, reply: null, reported: false,
}

export const publishedSubject = (o: Partial<PublishedSubject> = {}): PublishedSubject => ({
  ...base, professorSubject: '/api/professor_subjects/ps1', subject: { id: 's1', name: 'Cálculo', year: 1 },
  reviewCount: 12, missing: 0, published: true, scores: { global: score, difficulty: score, workload: score },
  questions: [{ key: 'explainsWell', yes: 8, no: 2 }], attendance: { essential: 4, counts: 3, optional: 1 }, tags: [],
  academicYears: { from: 2023, to: 2025 }, ...o,
})

export const summary = (o: Partial<ProfessorSummary> = {}): ProfessorSummary => ({
  minReviews: 5, reported: false,
  overall: { reviewCount: 24, scores: { global: score, difficulty: score, workload: score } },
  subjects: [
    publishedSubject(),
    publishedSubject({ professorSubject: '/api/professor_subjects/ps2', subject: { id: 's2', name: 'Álgebra', year: 2 } }),
    { ...base, professorSubject: '/api/professor_subjects/ps3', subject: { id: 's3', name: 'Física', year: 2 }, reviewCount: 3, missing: 2, published: false },
  ],
  ...o,
})

export const publicReview = (o: Partial<PublicReview> = {}): PublicReview => ({
  publicId: 'pub1', professorSubject: '/api/professor_subjects/ps1', subject: { id: 's1', name: 'Cálculo' }, academicYear: 2025,
  scoreGlobal: 8, scoreDifficulty: 6, scoreWorkload: 7, tags: [], likeCount: 4, reported: false, ...o,
})

export const reviewPage = (items: PublicReview[], total = items.length) => reply({ ...collection(items), totalItems: total })

/** Lo que piden la ficha y el formulario de la pareja ps1. */
export function servePair(): void {
  server
    .on('GET /api/professors/p1', reply(professor()))
    .on('GET /api/professors/p1/summary', reply(summary()))
    .on('GET /api/professor_subjects/ps1', reply(professorSubject()))
    .on('GET /api/subjects/s1', reply(subject()))
    .on('GET /api/degrees/d1', reply(degree()))
}
