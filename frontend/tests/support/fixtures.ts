import type {
  DataRequest, Degree, ModerationQueueItem, Professor, ProfessorSearchResult,
  ProfessorSubject, Report, ReviewOutput, ReviewTag, Subject, University,
} from '../../src/types/api'

export const university = (o: Partial<University> = {}): University => ({
  '@id': '/api/universities/u1', id: 'u1', name: 'Universidad de Prueba', acronym: 'UDP', emailDomain: 'udp.test', ...o,
})

export const degree = (o: Partial<Degree> = {}): Degree => ({
  '@id': '/api/degrees/d1', id: 'd1', name: 'Informática', university: '/api/universities/u1', ...o,
})

export const subject = (o: Partial<Subject> = {}): Subject => ({
  '@id': '/api/subjects/s1', id: 's1', name: 'Cálculo', year: 1, degree: '/api/degrees/d1', ...o,
})

export const professor = (o: Partial<Professor> = {}): Professor => ({
  '@id': '/api/professors/p1', id: 'p1', fullName: 'Marta Ruiz', status: 'published',
  sumScoreGlobal: 15, reviewCount: 2, globalRatingCache: 7.5, claimed: false, ...o,
})

export const professorSubject = (o: Partial<ProfessorSubject> = {}): ProfessorSubject => ({
  '@id': '/api/professor_subjects/ps1', id: 'ps1', professor: '/api/professors/p1', subject: '/api/subjects/s1', ...o,
})

export const searchResult = (o: Partial<ProfessorSearchResult> = {}): ProfessorSearchResult => ({
  id: 'p1', fullName: 'Marta Ruiz', status: 'published', similarity: 0.9,
  universityAcronyms: ['UDP'], degreeNames: ['Informática'], subjectNames: ['Cálculo'], ...o,
})

export const review = (o: Partial<ReviewOutput> = {}): ReviewOutput => ({
  '@id': '/api/reviews/r1', id: 'r1', username: 'ana', date: '2026-05-01',
  subjectName: 'Cálculo', subjectIri: '/api/subjects/s1', degreeIri: '/api/degrees/d1', degreeName: 'Informática',
  userId: 'usr1', likeCount: 0, likedByMe: false,
  scoreGlobal: 8, scoreDifficulty: null, scoreWorkload: null, scoreExamDifficulty: null,
  attendanceMandatory: null, attendanceCountsForGrade: null, manyAssignments: null, assignmentsWeightMoreThanExam: null,
  allowsNotesInExam: null, participationBoostsGrade: null, explainsWell: null, accessible: null, examIsTest: null,
  givesSecondChances: null, followsFixedSyllabus: null, gradesQuickly: null, repeatsOldExams: null,
  wrongAnswerPenalty: null, wrongAnswerPenaltyAmount: null, reusesOldQuestions: null, givesClosedSyllabus: null,
  unexpectedExams: null, sharesSampleExams: null, allowsCalculatorFormulaSheet: null, roundsUpFinalGrade: null,
  hasPartialExams: null, savesPartialGrades: null, assignmentsBoostGradeALot: null, hasFinalExam: null,
  canPassWithoutAttending: null, extraPoints: null, averagesEvenIfFail: null, reputationHard: null,
  takesAttendance: null, attendanceFrequency: null, penalizesSpelling: null, allowsLateSubmissions: null,
  requiresTutoringSessions: null, hasRecordedClassesOrOnlineMaterial: null, tags: [], ...o,
})

export const reviewTag = (o: Partial<ReviewTag> = {}): ReviewTag => ({
  '@id': '/api/review_tags/t1', id: 't1', name: 'Clases amenas', active: true, ...o,
})

export const queueItem = (o: Partial<ModerationQueueItem> = {}): ModerationQueueItem => ({
  type: 'professor', id: 'p1', summary: 'Marta Ruiz', status: 'pending', reported: false, ...o,
})

/** Como lo manda la API: sin las claves que valen null. */
export function withoutNulls<T extends object>(o: T): T {
  return Object.fromEntries(Object.entries(o).filter(([, v]) => v !== null)) as T
}

export const report = (o: Partial<Report> = {}): Report => ({
  '@id': '/api/reports/rep1', id: 'rep1', review: null, professor: '/api/professors/p1', subject: null, degree: null,
  targetUser: null, reason: 'spam', reasonOtherText: null, status: 'pending', resolutionNote: null,
  createdAt: '2026-05-01T10:00:00+00:00', resolvedAt: null, ...o,
})

export const dataRequest = (o: Partial<DataRequest> = {}): DataRequest => ({
  '@id': '/api/data_requests/dr1', id: 'dr1', type: 'supresion', requesterName: 'Marta Ruiz',
  requesterEmail: 'marta@udp.test', requesterMessage: null, professor: '/api/professors/p1', status: 'pending',
  slaDeadline: '2026-06-30T12:00:00+00:00', resolutionNote: null, ...o,
})
