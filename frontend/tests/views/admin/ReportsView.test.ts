import { beforeEach, describe, expect, it } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import ReportsView from '../../../src/views/admin/ReportsView.vue'
import type { Report } from '../../../src/types/api'
import { collection, reply, type Reply } from '../../support/server'
import { server } from '../../support/context'
import { report, withoutNulls } from '../../support/fixtures'
import { labels, outcome, stubDialogs } from '../../support/admin'
import { buttons, click, link, mountView, page, pageText } from '../../support/mount'

stubDialogs()
const LIST = 'GET /api/reports'
let answers: Partial<Record<Report['status'], Reply>>
const setup = () => mountView(ReportsView, { path: '/admin/reports', session: 'admin' })
const list = (...reports: Partial<Report>[]) => reply(collection(reports.map((r) => withoutNulls(report(r)))))

beforeEach(() => {
  answers = {}
  server.on(LIST, ({ params }) => answers[params.status as Report['status']] ?? list())
})

it('identifica lo denunciado y enlaza con el docente', async () => {
  answers.pending = list(
    {}, { id: 'b', target: { type: 'subject', id: 's1', label: 'Cálculo' } }, { id: 'c', target: { type: 'degree', id: 'd1', label: 'Informática' } },
    { id: 'd', target: { type: 'review', id: 'r1', label: 'Reseña sobre Eva Sanz en Cálculo', professorId: 'p2' } }, { id: 'e', target: { type: 'review', id: 'r2', label: 'Reseña borrada por su autor' } },
  )
  await setup()
  for (const t of ['Docente: Marta Ruiz', 'Asignatura: Cálculo', 'Grado: Informática', 'Reseña borrada por su autor']) expect(pageText()).toContain(t)
  expect(link(page(), 'Marta Ruiz').attributes('href')).toBe('/admin/professors/p1')
  expect(link(page(), 'Reseña sobre Eva Sanz en Cálculo').attributes('href')).toBe('/admin/professors/p2')
})

it('al decidir se actualizan las pendientes y el historial', async () => {
  answers.pending = list({})
  server.on('POST /api/reports/rep1/resolve', () => {
    answers = { resolved: list({ status: 'resolved', resolvedAt: '2026-05-02T10:00:00+00:00' }) }
    return reply({})
  })
  await setup()
  expect(labels(page())).toEqual(['Ya lo he corregido', 'Dar la razón', 'Desestimar', 'Añadir nota interna'])
  await click(page(), 'Ya lo he corregido')
  await flushPromises()
  expect(server.bodies('POST /api/reports/rep1/resolve')).toEqual([{ action: 'correct' }])
  expect(outcome()).toContain('no se retira nada')
  expect(pageText()).toContain('No hay ninguna denuncia esperando.')
  expect(pageText()).toContain('Aceptada')
})

it('dar la razón sobre una reseña ya borrada no intenta ocultarla: la API fallaría', async () => {
  answers.pending = list({ target: { type: 'review', id: 'r1', label: 'Reseña borrada por su autor' } })
  server.on('POST /api/reports/rep1/resolve', reply({}))
  await setup()
  await click(page(), 'Dar la razón')
  await flushPromises()
  expect(server.bodies('POST /api/reports/rep1/resolve')).toEqual([{ action: 'correct' }])
  expect(outcome()).toContain('ya estaba borrada')
})

describe('historial', () => {
  it('va de lo último a lo primero, sin acciones y por partes', async () => {
    const day = (n: number) => `2026-05-${String(n).padStart(2, '0')}T10:00:00+00:00`
    answers.resolved = list(...Array.from({ length: 20 }, (_, i) => ({ id: `r${i}`, status: 'resolved' as const, reasonOtherText: `texto ${i}.`, resolvedAt: day(i + 1) })))
    answers.dismissed = list({ id: 'x', status: 'dismissed', reasonOtherText: 'la última.', resolutionNote: 'Sin motivo', resolvedAt: day(25) })
    await setup()
    for (const t of ['Desestimada', 'Aceptada', 'Nota interna: Sin motivo']) expect(pageText()).toContain(t)
    expect(pageText().indexOf('la última.')).toBeLessThan(pageText().indexOf('texto 19.'))
    expect(pageText()).not.toContain('texto 0.')
    expect(buttons(page(), /./).map((b) => b.text())).toEqual(['Ver más'])
    await click(page(), 'Ver más')
    expect(pageText()).toContain('texto 0.')
  })
  it('si falla, las pendientes se pueden decidir igual', async () => {
    answers = { pending: list({}), resolved: reply(null, 500) }
    await setup()
    expect(pageText()).toContain('No se ha podido cargar el historial.')
    expect(labels(page())).toContain('Desestimar')
    answers.resolved = undefined
    await click(page(), 'Volver a intentarlo')
    expect(pageText()).toContain('Todavía no se ha cerrado ninguna.')
  })
})

it('si fallan las pendientes, lo dice y deja reintentar', async () => {
  answers.pending = reply(null, 500)
  await setup()
  expect(pageText()).toContain('No se han podido cargar las denuncias pendientes.')
  answers = {}
  await click(page(), 'Volver a intentarlo')
  expect(pageText()).toContain('No hay ninguna denuncia esperando.')
})
