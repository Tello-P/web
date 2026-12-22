import { describe, expect, it } from 'vitest'
import * as auth from '../../src/api/auth'
import * as moderation from '../../src/api/moderation'
import * as professors from '../../src/api/professors'
import * as reviewTags from '../../src/api/reviewTags'
import * as reviews from '../../src/api/reviews'
import * as users from '../../src/api/users'
import type { ReviewInput } from '../../src/types/ratings'
import { collection, reply } from '../support/server'
import { server } from '../support/context'

interface Case {
  name: string
  run: () => Promise<unknown>
  route: string
  params?: Record<string, unknown>
  body?: unknown
  /** member: colección; data: cuerpo tal cual; void: nada; response: respuesta de axios. */
  returns: 'member' | 'data' | 'void' | 'response'
}

const reviewPayload = { professorSubject: '/api/professor_subjects/ps1', scoreGlobal: 8 } as ReviewInput
const claim = {
  type: 'replica' as const, requesterName: 'M', requesterEmail: 'm@udp.test',
  message: 'x', professor: '/api/professors/p1', honeypot: '',
}

const suites: Record<string, { module: object; cases: Case[] }> = {
  auth: {
    module: auth,
    cases: [
      { name: 'register', run: () => auth.register({ email: 'a@udp.test', plainPassword: 'x' }), route: 'POST /register', body: { email: 'a@udp.test', plainPassword: 'x' }, returns: 'response' },
      { name: 'verifyEmail', run: () => auth.verifyEmail('t'), route: 'POST /verify-email', body: { token: 't' }, returns: 'response' },
      { name: 'changePassword', run: () => auth.changePassword('a', 'b'), route: 'POST /password/change', body: { currentPassword: 'a', newPassword: 'b' }, returns: 'response' },
      { name: 'requestPasswordReset', run: () => auth.requestPasswordReset('a@udp.test'), route: 'POST /password/reset-request', body: { email: 'a@udp.test' }, returns: 'response' },
      { name: 'resetPassword', run: () => auth.resetPassword('t', 'n'), route: 'POST /password/reset', body: { token: 't', newPassword: 'n' }, returns: 'response' },
      { name: 'deleteAccount', run: () => auth.deleteAccount('usr1'), route: 'DELETE /api/users/usr1', returns: 'response' },
    ],
  },
  users: {
    module: users,
    cases: [
      { name: 'getMe', run: () => users.getMe(), route: 'GET /api/me', returns: 'data' },
      { name: 'listMyProposals', run: () => users.listMyProposals(), route: 'GET /api/me/proposals', returns: 'member' },
      { name: 'submitReport', run: () => users.submitReport({ review: 'pub1' }, { reason: 'other', reasonOtherText: 'x', honeypot: '' }), route: 'POST /api/reports', body: { review: 'pub1', reason: 'other', reasonOtherText: 'x', honeypot: '' }, returns: 'void' },
      { name: 'submitDataRequest', run: () => users.submitDataRequest(claim), route: 'POST /api/data_requests', body: claim, returns: 'void' },
    ],
  },
  reviews: {
    module: reviews,
    cases: [
      { name: 'listMyReviews', run: () => reviews.listMyReviews(), route: 'GET /api/me/reviews', returns: 'member' },
      { name: 'createReview', run: () => reviews.createReview(reviewPayload), route: 'POST /api/reviews', body: reviewPayload, returns: 'data' },
      { name: 'updateReview', run: () => reviews.updateReview('r1', reviewPayload), route: 'PUT /api/reviews/r1', body: reviewPayload, returns: 'data' },
      { name: 'deleteReview', run: () => reviews.deleteReview('r1'), route: 'DELETE /api/reviews/r1', returns: 'void' },
      { name: 'likeReview', run: () => reviews.likeReview('r1'), route: 'POST /api/reviews/r1/like', returns: 'data' },
    ],
  },
  reviewTags: {
    module: reviewTags,
    cases: [
      { name: 'listReviewTags', run: () => reviewTags.listReviewTags(), route: 'GET /api/review_tags', returns: 'member' },
      { name: 'createReviewTag', run: () => reviewTags.createReviewTag('Amena'), route: 'POST /api/review_tags', body: { name: 'Amena' }, returns: 'data' },
      { name: 'updateReviewTag', run: () => reviewTags.updateReviewTag('/api/review_tags/t1', { name: 'Amena', active: false }), route: 'PUT /api/review_tags/t1', body: { name: 'Amena', active: false }, returns: 'data' },
      { name: 'deleteReviewTag', run: () => reviewTags.deleteReviewTag('/api/review_tags/t1'), route: 'DELETE /api/review_tags/t1', returns: 'void' },
    ],
  },
  moderation: {
    module: moderation,
    cases: [
      { name: 'listModerationQueue', run: () => moderation.listModerationQueue(), route: 'GET /api/admin/moderation', returns: 'member' },
      { name: 'moderateReview', run: () => moderation.moderateReview('r1', 'hide'), route: 'POST /api/reviews/r1/moderate', body: { action: 'hide' }, returns: 'response' },
      { name: 'moderateProfessor', run: () => moderation.moderateProfessor('p1', 'approve'), route: 'POST /api/professors/p1/moderate', body: { action: 'approve' }, returns: 'response' },
      { name: 'listReports', run: () => moderation.listReports(), route: 'GET /api/reports', returns: 'member' },
      { name: 'resolveReport', run: () => moderation.resolveReport('rep1', { action: 'uphold', resolutionNote: 'n' }), route: 'POST /api/reports/rep1/resolve', body: { action: 'uphold', resolutionNote: 'n' }, returns: 'data' },
      { name: 'listDataRequests', run: () => moderation.listDataRequests(), route: 'GET /api/data_requests', returns: 'member' },
      { name: 'resolveDataRequest', run: () => moderation.resolveDataRequest('dr1', { action: 'verify_identity' }), route: 'POST /api/data_requests/dr1/resolve', body: { action: 'verify_identity' }, returns: 'response' },
    ],
  },
  professors: {
    module: professors,
    cases: [
      { name: 'searchProfessors', run: () => professors.searchProfessors('ruiz'), route: 'GET /api/professors/search', params: { name: 'ruiz' }, returns: 'member' },
      { name: 'searchEverywhere', run: () => professors.searchEverywhere('uma'), route: 'GET /api/professors/search', params: { q: 'uma' }, returns: 'member' },
      { name: 'getProfessor', run: () => professors.getProfessor('p1'), route: 'GET /api/professors/p1', returns: 'data' },
      { name: 'listUniversities', run: () => professors.listUniversities(), route: 'GET /api/universities', returns: 'member' },
      { name: 'listProfessorSubjects', run: () => professors.listProfessorSubjects('p1'), route: 'GET /api/professor_subjects', params: { professor: 'p1' }, returns: 'member' },
      { name: 'getByIri', run: () => professors.getByIri('/api/subjects/s1'), route: 'GET /api/subjects/s1', returns: 'data' },
      { name: 'getProfessorSummary', run: () => professors.getProfessorSummary('p1'), route: 'GET /api/professors/p1/summary', returns: 'data' },
      { name: 'listDegreesByUniversity', run: () => professors.listDegreesByUniversity('u1'), route: 'GET /api/degrees', params: { university: 'u1' }, returns: 'member' },
      { name: 'listSubjectsByDegree', run: () => professors.listSubjectsByDegree('d1'), route: 'GET /api/subjects', params: { degree: 'd1' }, returns: 'member' },
      { name: 'listProfessorSubjectsBySubject', run: () => professors.listProfessorSubjectsBySubject('s1'), route: 'GET /api/professor_subjects', params: { subject: 's1' }, returns: 'member' },
      { name: 'createUniversity', run: () => professors.createUniversity({ name: 'U', acronym: 'U' }), route: 'POST /api/universities', body: { name: 'U', acronym: 'U' }, returns: 'data' },
      { name: 'updateUniversity', run: () => professors.updateUniversity('u1', { name: 'V' }), route: 'PUT /api/universities/u1', body: { name: 'V' }, returns: 'data' },
      { name: 'deleteUniversity', run: () => professors.deleteUniversity('u1'), route: 'DELETE /api/universities/u1', returns: 'void' },
      { name: 'createDegree', run: () => professors.createDegree({ name: 'D', university: '/api/universities/u1' }), route: 'POST /api/degrees', body: { name: 'D', university: '/api/universities/u1' }, returns: 'data' },
      { name: 'updateDegree', run: () => professors.updateDegree('/api/degrees/d1', { name: 'D' }), route: 'PUT /api/degrees/d1', body: { name: 'D' }, returns: 'data' },
      { name: 'deleteDegree', run: () => professors.deleteDegree('/api/degrees/d1'), route: 'DELETE /api/degrees/d1', returns: 'void' },
      { name: 'createSubject', run: () => professors.createSubject({ name: 'S', year: 2, degree: '/api/degrees/d1' }), route: 'POST /api/subjects', body: { name: 'S', year: 2, degree: '/api/degrees/d1' }, returns: 'data' },
      { name: 'updateSubject', run: () => professors.updateSubject('/api/subjects/s1', { name: 'S', year: 3 }), route: 'PUT /api/subjects/s1', body: { name: 'S', year: 3 }, returns: 'data' },
      { name: 'deleteSubject', run: () => professors.deleteSubject('/api/subjects/s1'), route: 'DELETE /api/subjects/s1', returns: 'void' },
      { name: 'deleteProfessorSubject', run: () => professors.deleteProfessorSubject('/api/professor_subjects/ps1'), route: 'DELETE /api/professor_subjects/ps1', returns: 'void' },
      { name: 'listProfessors', run: () => professors.listProfessors(), route: 'GET /api/professors', returns: 'member' },
      { name: 'listProfessorsByUniversity', run: () => professors.listProfessorsByUniversity('/api/universities/u1'), route: 'GET /api/professors', params: { 'professorSubjects.subject.degree.university': '/api/universities/u1' }, returns: 'member' },
      { name: 'createProfessor', run: () => professors.createProfessor({ fullName: 'P' }), route: 'POST /api/professors', body: { fullName: 'P' }, returns: 'data' },
      { name: 'updateProfessor', run: () => professors.updateProfessor('p1', { fullName: 'P' }), route: 'PUT /api/professors/p1', body: { fullName: 'P' }, returns: 'data' },
      { name: 'deleteProfessor', run: () => professors.deleteProfessor('p1'), route: 'DELETE /api/professors/p1', returns: 'void' },
      { name: 'createProfessorSubject', run: () => professors.createProfessorSubject({ professor: '/api/professors/p1', subject: '/api/subjects/s1' }), route: 'POST /api/professor_subjects', body: { professor: '/api/professors/p1', subject: '/api/subjects/s1' }, returns: 'data' },
    ],
  },
}

const items = [{ id: '1' }, { id: '2' }]

describe.each(Object.entries(suites))('api/%s', (_, { module, cases }) => {
  it('toda función exportada tiene su caso', () => {
    const functions = Object.entries(module).filter(([, v]) => typeof v === 'function').map(([k]) => k)
    // listPublicReviews devuelve también el total: tiene su prueba aparte.
    expect([...cases.map((c) => c.name), ...('listPublicReviews' in module ? ['listPublicReviews'] : [])].sort()).toEqual(functions.sort())
  })

  it.each(cases)('$name → $route', async ({ run, route, params = {}, body, returns }) => {
    const data = returns === 'member' ? collection(items) : { id: 'x' }
    server.on(route, reply(data))

    const result = await run()

    expect(server.calls).toHaveLength(1)
    expect(server.calls[0].params).toEqual(params)
    expect(server.calls[0].body).toEqual(body)
    if (returns === 'member') expect(result).toEqual(items)
    else if (returns === 'data') expect(result).toEqual(data)
    else if (returns === 'void') expect(result).toBeUndefined()
    else expect(result).toMatchObject({ status: 200, data })
  })

  it.each(cases)('$name propaga el error', async ({ run, route }) => {
    server.on(route, reply({ detail: 'no' }, 422))
    await expect(run()).rejects.toMatchObject({ response: { status: 422, data: { detail: 'no' } } })
  })
})

it('listPublicReviews pide de diez en diez y devuelve el total', async () => {
  server.on('GET /api/reviews', reply({ ...collection(items), totalItems: 40 }))
  expect(await reviews.listPublicReviews({ professorSubject: 'ps1', sort: 'recent', page: 2 })).toEqual({ items, total: 40 })
  expect(server.calls[0].params).toEqual({ professorSubject: 'ps1', sort: 'recent', page: 2, itemsPerPage: 10 })
})

// El backend pagina de 30 en 30 (valor por defecto de API Platform).
it.each([
  ['universidades', 'GET /api/universities', () => professors.listUniversities()],
  ['grados', 'GET /api/degrees', () => professors.listDegreesByUniversity('u1')],
  ['asignaturas', 'GET /api/subjects', () => professors.listSubjectsByDegree('d1')],
  ['asignaturas de un profesor', 'GET /api/professor_subjects', () => professors.listProfessorSubjects('p1')],
  ['profesores de una asignatura', 'GET /api/professor_subjects', () => professors.listProfessorSubjectsBySubject('s1')],
  ['profesores', 'GET /api/professors', () => professors.listProfessors()],
  ['profesores de una universidad', 'GET /api/professors', () => professors.listProfessorsByUniversity('/api/universities/u1')],
  ['denuncias', 'GET /api/reports', () => moderation.listReports()],
  ['solicitudes RGPD', 'GET /api/data_requests', () => moderation.listDataRequests()],
] as const)('la lista de %s incluye lo que pasa de la primera página', async (_, route, run) => {
  const all = Array.from({ length: 31 }, (_, i) => ({ id: String(i) }))
  const url = route.replace('GET ', '')
  const second = `${url}?page=2`
  server.on(route, reply({ ...collection(all.slice(0, 30)), totalItems: 31, view: { '@id': url, next: second } }))
  server.on(`GET ${second}`, reply({ ...collection(all.slice(30)), totalItems: 31 }))

  expect(await run()).toHaveLength(31)
})
