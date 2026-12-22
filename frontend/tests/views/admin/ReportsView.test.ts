import { expect, it } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import ReportsView from '../../../src/views/admin/ReportsView.vue'
import type { Report } from '../../../src/types/api'
import { collection, reply } from '../../support/server'
import { server } from '../../support/context'
import { degree, professor, professorSubject, report, subject, withoutNulls } from '../../support/fixtures'
import { outcome, stubDialogs } from '../../support/admin'
import { buttons, click, link, mountView, page, pageText } from '../../support/mount'

stubDialogs()
const LIST = 'GET /api/reports'
const setup = () => mountView(ReportsView, { path: '/admin/reports', session: 'admin' })
const list = (...reports: Partial<Report>[]) => server.on(LIST, reply(collection(reports.map((r) => withoutNulls(report(r))))))
const closed = { status: 'resolved', resolvedAt: '2026-05-02T10:00:00+00:00' } as const

it.each([
  ['Docente: Marta Ruiz', {}, '/admin/professors/p1'],
  ['Asignatura: Cálculo', { professor: null, subject: '/api/subjects/s1' }, null],
  ['Grado: Informática', { professor: null, degree: '/api/degrees/d1' }, null],
  ['Reseña: Sobre Marta Ruiz, en Cálculo', { professor: null, review: '/api/reviews/pub1' }, '/admin/professors/p1'],
])('%s', async (text, target, href) => {
  list(target)
  server.on('GET /api/professors/p1', reply(professor())).on('GET /api/subjects/s1', reply(subject())).on('GET /api/degrees/d1', reply(degree()))
    .on('GET /api/professor_subjects/ps1', reply(professorSubject()))
    .on('GET /api/reviews/pub1', reply({ professorSubject: '/api/professor_subjects/ps1', subject: { id: 's1', name: 'Cálculo' } }))
  await setup()
  expect(pageText()).toContain(text)
  if (href) expect(link(page(), text.split(': ')[1]).attributes('href')).toBe(href)
})

it('lo que ya no se puede leer no impide cerrar la denuncia', async () => {
  list({ professor: null, review: '/api/reviews/pub1' }, { id: 'rep2', professor: null, degree: '/api/degrees/d1' })
  server.on('GET /api/reviews/pub1', reply(null, 404)).on('GET /api/degrees/d1', reply(null, 404)).on('POST /api/reports/rep1/resolve', reply({}))
  await setup()
  expect(pageText()).toContain('Una reseña que ya no es pública')
  expect(pageText()).toContain('Algo que ya no existe')
  await click(page(), 'Desestimar')
  await flushPromises()
  expect(server.bodies('POST /api/reports/rep1/resolve')).toEqual([{ action: 'dismiss' }])
  expect(outcome()).toContain('Denuncia desestimada.')
})

it('el historial va de lo último a lo primero, sin acciones y por partes', async () => {
  server.on('GET /api/professors/p1', reply(professor()))
  list(...Array.from({ length: 21 }, (_, i) => ({
    ...closed, id: `r${i}`, reasonOtherText: `texto ${i}.`, resolutionNote: i === 20 ? 'Corregido' : null,
    status: i === 20 ? 'dismissed' as const : 'resolved' as const, resolvedAt: `2026-05-${String(i + 1).padStart(2, '0')}T10:00:00+00:00`,
  })))
  await setup()
  expect(pageText()).toContain('No hay ninguna denuncia esperando.')
  expect(pageText().indexOf('texto 20.')).toBeLessThan(pageText().indexOf('texto 19.'))
  for (const t of ['Desestimada', 'Aceptada', 'Nota interna: Corregido']) expect(pageText()).toContain(t)
  expect(pageText()).not.toContain('texto 0.')
  expect(buttons(page(), /./).map((b) => b.text())).toEqual(['Ver más'])
  await click(page(), 'Ver más')
  expect(pageText()).toContain('texto 0.')
})

it('vacía, y si no carga lo dice y deja reintentar', async () => {
  server.sequence(LIST, reply(null, 500), reply(collection([])))
  await setup()
  expect(pageText()).toContain('No se han podido cargar las denuncias.')
  await click(page(), 'Volver a intentarlo')
  expect(pageText()).toContain('Todavía no se ha cerrado ninguna.')
})
