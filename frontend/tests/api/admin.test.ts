import { describe, expect, it } from 'vitest'
import * as admin from '../../src/api/admin'
import { collection, networkError, reply } from '../support/server'
import { server } from '../support/context'

interface Case { name: string; run: () => Promise<unknown>; route: string; params?: object; body?: unknown }

const cases: Case[] = [
  { name: 'cola', run: () => admin.listQueue(), route: 'GET /api/admin/moderation' },
  ...(['professor', 'degree', 'subject', 'professor_subject', 'review'] as const).map((type) => ({
    name: `moderar ${type}`, run: () => admin.moderate(type, 'x', 'hide'),
    route: `POST /api/${{ professor: 'professors', degree: 'degrees', subject: 'subjects', professor_subject: 'professor_subjects', review: 'reviews' }[type]}/x/moderate`,
    body: { action: 'hide' },
  })),
  { name: 'denuncias', run: () => admin.listReports('pending'), route: 'GET /api/reports', params: { status: 'pending' } },
  { name: 'resolver sin nota', run: () => admin.resolveReport('x', 'dismiss', '  '), route: 'POST /api/reports/x/resolve', body: { action: 'dismiss' } },
  { name: 'corregida', run: () => admin.resolveReport('x', 'correct'), route: 'POST /api/reports/x/resolve', body: { action: 'correct' } },
  { name: 'resolver con nota', run: () => admin.resolveReport('x', 'uphold', ' n '), route: 'POST /api/reports/x/resolve', body: { action: 'uphold', resolutionNote: 'n' } },
  { name: 'solicitudes', run: () => admin.listDataRequests(), route: 'GET /api/data_requests' },
  { name: 'paso de solicitud', run: () => admin.advanceDataRequest('x', 'resolve', { professorId: 'p1', note: 'n' }), route: 'POST /api/data_requests/x/resolve', body: { action: 'resolve', professorId: 'p1', resolutionNote: 'n' } },
  { name: 'paso sin más', run: () => admin.advanceDataRequest('x', 'reject'), route: 'POST /api/data_requests/x/resolve', body: { action: 'reject' } },
  { name: 'reseñas de un docente', run: () => admin.listReviewsOf('p1'), route: 'GET /api/admin/reviews', params: { professor: 'p1' } },
  { name: 'publicar respuesta', run: () => admin.saveReply('l1', 'Hola'), route: 'PUT /api/admin/professor_subjects/l1/reply', body: { text: 'Hola' } },
  { name: 'borrar respuesta', run: () => admin.deleteReply('l1'), route: 'DELETE /api/admin/professor_subjects/l1/reply' },
  { name: 'cuentas', run: () => admin.listAccounts(2, false), route: 'GET /api/users', params: { page: 2 } },
  { name: 'cuentas suspendidas', run: () => admin.listAccounts(1, true), route: 'GET /api/users', params: { page: 1, isBanned: true } },
  { name: 'una cuenta', run: () => admin.getAccount('a1'), route: 'GET /api/users/a1' },
  { name: 'mi id', run: () => admin.getOwnId(), route: 'GET /api/me' },
  { name: 'suspender', run: () => admin.setBanned('a1', true), route: 'POST /api/users/a1/ban', body: { action: 'ban' } },
  { name: 'reactivar', run: () => admin.setBanned('a1', false), route: 'POST /api/users/a1/ban', body: { action: 'unban' } },
  { name: 'listar catálogo', run: () => admin.listCatalog('degrees', { university: 'u1' }), route: 'GET /api/degrees', params: { university: 'u1' } },
  { name: 'leer por IRI', run: () => admin.getCatalogItem('degrees', '/api/degrees/d1'), route: 'GET /api/degrees/d1' },
  { name: 'crear', run: () => admin.createCatalogItem('review_tags', { name: 'n' }), route: 'POST /api/review_tags', body: { name: 'n' } },
  { name: 'guardar', run: () => admin.updateCatalogItem('degrees', 'd1', { name: 'n' }), route: 'PUT /api/degrees/d1', body: { name: 'n' } },
  { name: 'borrar', run: () => admin.deleteCatalogItem('degrees', 'd1'), route: 'DELETE /api/degrees/d1' },
]

describe('api/admin', () => {
  it.each(cases)('$name → $route', async ({ run, route, params = {}, body }) => {
    server.on(route, reply(collection([])))
    await run()
    expect(server.calls).toHaveLength(1)
    expect(server.calls[0].params).toEqual(params)
    expect(server.calls[0].body).toEqual(body)
  })

  it.each(cases)('$name propaga el error', async ({ run, route }) => {
    server.on(route, reply({ detail: 'no' }, 422))
    await expect(run()).rejects.toMatchObject({ response: { status: 422 } })
  })

  it('las cuentas dicen cuántas hay y si quedan más', async () => {
    server.on('GET /api/users', reply({ ...collection([{ id: 'a' }]), totalItems: 31, view: { '@id': 'x', next: 'y' } }))
    await expect(admin.listAccounts(1, false)).resolves.toEqual({ accounts: [{ id: 'a' }], total: 31, more: true })
  })
})

it('una respuesta que no existe es null; otro fallo no se disfraza de eso', async () => {
  const REPLY = 'GET /api/admin/professor_subjects/l1/reply'
  server.sequence(REPLY, reply({ text: 'Hola', date: '2026-01-01' }), reply(null, 404), networkError())
  await expect(admin.getReply('l1')).resolves.toEqual({ text: 'Hola', date: '2026-01-01' })
  await expect(admin.getReply('l1')).resolves.toBeNull()
  await expect(admin.getReply('l1')).rejects.toThrow()
})
