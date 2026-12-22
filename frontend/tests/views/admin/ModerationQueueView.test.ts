import { beforeEach, describe, expect, it } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import ModerationQueueView from '../../../src/views/admin/ModerationQueueView.vue'
import type { ModerationQueueItem } from '../../../src/types/api'
import { collection, reply } from '../../support/server'
import { server } from '../../support/context'
import { degree, professor, queueItem, searchResult, subject } from '../../support/fixtures'
import { adminReview, confirmed, dialog, labels, outcome, row, stubDialogs } from '../../support/admin'
import { click, field, fill, link, mountView, page, pageText } from '../../support/mount'

stubDialogs()

const QUEUE = 'GET /api/admin/moderation'
const reports: ModerationQueueItem['reports'] = [{ id: 'rep1', reason: 'wrong_data', text: 'El apellido es otro.', createdAt: '2026-05-01T10:00:00+00:00' }]
const reported = (o: Partial<ModerationQueueItem>) => queueItem({ status: 'published', reported: true, reports, ...o })
const review = reported({ type: 'review', id: 'r1', summary: 'Reseña sobre Marta Ruiz', context: 'Cálculo · Informática · UDP' })

const setup = () => mountView(ModerationQueueView, { path: '/admin/moderation', session: 'admin' })
/** Primero la cola con `items`; tras la acción, vacía. */
const queue = (...items: ModerationQueueItem[]) => server.sequence(QUEUE, reply(collection(items)), reply(collection([])))

beforeEach(() => {
  server.on('GET /api/professors/search', reply(collection([searchResult()]))).on('GET /api/admin/reviews', reply(collection([adminReview()])))
})

it('vacía, y si no carga lo dice y deja reintentar', async () => {
  server.sequence(QUEUE, reply(null, 500), reply(collection([])))
  await setup()
  expect(pageText()).toContain('No se ha podido cargar la cola.')
  expect(pageText()).not.toContain('No hay nada que revisar')
  await click(page(), 'Volver a intentarlo')
  expect(pageText()).toContain('No hay nada que revisar')
})

it('separa lo denunciado, los picos y lo propuesto', async () => {
  queue(reported({}), queueItem({ type: 'spike', summary: 'Eva Sanz', context: '17 reseñas', status: 'published' }), queueItem({ type: 'degree', id: 'd1', summary: 'Física', proposedBy: { id: 'a1' } }))
  await setup()
  expect(page().findAll('h2').map((h) => h.text().replace(/\s+/g, ' '))).toEqual(['Denunciado 1', 'Picos de reseñas 1', 'Propuesto por estudiantes 1'])
  expect(link(row('Pico de reseñas: Eva Sanz'), 'Ver sus reseñas').attributes('href')).toBe('/admin/professors/p1#resenas')
  expect(link(row('Grado: Física'), 'esta cuenta').attributes('href')).toBe('/admin/people?cuenta=a1')
  expect(row('Docente: Marta Ruiz').text()).toContain('El apellido es otro.')
})

describe('acciones según tipo y estado', () => {
  const REPORT = ['Dar la razón', 'Desestimar', 'Añadir nota interna']
  it.each([
    ['Docente: Marta Ruiz', queueItem(), ['Aprobar', 'Rechazar', 'Corregir datos']],
    ['Docente: Marta Ruiz', reported({}), [...REPORT, 'Dejar como está', 'Ocultar la ficha', 'Rechazar', 'Corregir datos']],
    ['Docente: Marta Ruiz', reported({ status: 'hidden' }), [...REPORT, 'Restaurar la ficha', 'Corregir datos']],
    ['Asignatura: Marta Ruiz', reported({ type: 'subject' }), [...REPORT, 'Retirar', 'Corregir datos']],
    ['Vínculo: Marta Ruiz', queueItem({ type: 'professor_subject' }), ['Aprobar', 'Rechazar']],
    ['Reseña: Reseña sobre Marta Ruiz', review, [...REPORT, 'Ocultar la reseña']],
    ['Reseña: Reseña sobre Marta Ruiz', { ...review, status: 'hidden' }, REPORT],
    ['Pico de reseñas: Marta Ruiz', queueItem({ type: 'spike' }), []],
  ] as [string, ModerationQueueItem, string[]][])('%s', async (name, item, expected) => {
    queue(item)
    await setup()
    expect(labels(row(name))).toEqual(expected)
  })

  it.each([
    ['Aprobar', queueItem(), 'professors/p1', 'approve', 'Aprobado: Marta Ruiz.'],
    ['Aprobar', queueItem({ type: 'professor_subject' }), 'professor_subjects/p1', 'approve', 'Aprobado: Marta Ruiz.'],
    ['Dejar como está', reported({}), 'professors/p1', 'dismiss', 'se queda como estaba'],
    ['Ocultar la ficha', reported({}), 'professors/p1', 'hide', 'está oculta'],
    ['Restaurar la ficha', reported({ status: 'hidden' }), 'professors/p1', 'restore', 'vuelve a ser pública'],
    ['Ocultar la reseña', review, 'reviews/r1', 'hide', 'Reseña oculta'],
  ] as const)('«%s» no pregunta y cuenta en qué queda', async (name, item, path, action, text) => {
    queue(item)
    server.on(`POST /api/${path}/moderate`, reply({}))
    await setup()
    await click(page(), name)
    await flushPromises()
    expect(dialog().exists()).toBe(false)
    expect(server.bodies(`POST /api/${path}/moderate`)).toEqual([{ action }])
    expect(outcome()).toContain(text)
    expect(pageText()).toContain('No hay nada que revisar')
    await page().find('[aria-label="Cerrar aviso"]').trigger('click')
    expect(outcome()).not.toContain(text)
  })

  it.each([
    ['professor', 'professors', 'Rechazar', { proposedBy: { id: 'a1' } }, ['No se puede deshacer', 'Le avisaremos por correo']],
    ['degree', 'degrees', 'Rechazar', {}, ['También se rechazan las asignaturas']],
    ['subject', 'subjects', 'Retirar', { status: 'published', reported: true, reports }, ['Deja de verse', 'Se cierran sus denuncias']],
    ['professor', 'professors', 'Rechazar', { status: 'published', reported: true, reports }, ['No se puede deshacer', 'ocúltala']],
  ] as const)('rechazar (%s) avisa de la consecuencia', async (type, path, name, o, warnings) => {
    queue(queueItem({ type, ...(o as Partial<ModerationQueueItem>) }))
    server.on(`POST /api/${path}/p1/moderate`, reply({}))
    await setup()
    await click(page(), name)
    expect(server.callsTo(`POST /api/${path}/p1/moderate`)).toHaveLength(0)
    await click(dialog(), 'Cancelar')
    const text = await confirmed(page(), name)
    for (const w of warnings) expect(text).toContain(w)
    expect(server.bodies(`POST /api/${path}/p1/moderate`)).toEqual([{ action: 'reject' }])
  })
})

it('si la acción falla, dice por qué en su sitio; el error se quita cuando otra sale bien', async () => {
  server.on(QUEUE, reply(collection([queueItem({ type: 'subject', id: 's1', summary: 'Topología' }), queueItem({ type: 'degree', id: 'd1', summary: 'Física' })])))
    .on('POST /api/subjects/s1/moderate', reply({ detail: 'Aprueba antes el grado.' }, 409)).on('POST /api/degrees/d1/moderate', reply({}))
  await setup()
  await click(row('Asignatura: Topología'), 'Aprobar')
  expect(row('Asignatura: Topología').find('[role=alert]').text()).toBe('Aprueba antes el grado.')
  await click(row('Grado: Física'), 'Aprobar')
  await flushPromises()
  expect(row('Asignatura: Topología').find('[role=alert]').exists()).toBe(false)
})

it('un fallo dentro del diálogo se ve ahí y no lo cierra', async () => {
  queue(queueItem())
  server.on('POST /api/professors/p1/moderate', reply(null, 500))
  await setup()
  await confirmed(page(), 'Rechazar')
  expect(dialog().find('[role=alert]').text()).toBe('No se ha podido hacer. Inténtalo de nuevo.')
})

it('tras decidir, el foco pasa a la fila siguiente', async () => {
  const [a, b] = [queueItem({ type: 'degree', id: 'd1', summary: 'A' }), queueItem({ type: 'degree', id: 'd2', summary: 'B' })]
  server.sequence(QUEUE, reply(collection([a, b])), reply(collection([b]))).on('POST /api/degrees/d1/moderate', reply({}))
  await setup()
  const target = row('Grado: A').findAll('button')[0]
  ;(target.element as HTMLElement).focus()
  await target.trigger('click')
  await flushPromises()
  await flushPromises()
  expect(document.activeElement?.getAttribute('aria-label')).toBe('Grado: B')
})

it('dos clics seguidos son una sola petición', async () => {
  queue(queueItem())
  const pending = server.hold('POST /api/professors/p1/moderate')
  await setup()
  const approve = row('Docente: Marta Ruiz').findAll('button')[0]
  await approve.trigger('click')
  await approve.trigger('click')
  expect(server.callsTo('POST /api/professors/p1/moderate')).toHaveLength(1)
  pending.resolve(reply({}))
  await flushPromises()
})

describe('denuncias', () => {
  const RESOLVE = 'POST /api/reports/rep1/resolve'
  it('dar la razón sobre un docente retira la ficha: pregunta antes', async () => {
    queue(reported({}))
    server.on(RESOLVE, reply({}))
    await setup()
    expect(await confirmed(page(), 'Dar la razón')).toContain('Dar la razón retira la ficha entera')
    expect(server.bodies(RESOLVE)).toEqual([{ action: 'uphold' }])
    expect(outcome()).toContain('La ficha del docente está oculta')
  })
  it.each([[reported({ type: 'subject' }), 'La asignatura sigue publicada'], [review, 'La reseña está oculta'], [reported({ type: 'degree' }), 'El grado sigue publicado']])('sobre lo demás no pregunta', async (item, text) => {
    queue(item)
    server.on(RESOLVE, reply({}))
    await setup()
    await click(page(), 'Dar la razón')
    await flushPromises()
    expect(dialog().exists()).toBe(false)
    expect(outcome()).toContain(text)
  })
  it('desestimar, con nota interna', async () => {
    queue(reported({}))
    server.on(RESOLVE, reply({}))
    await setup()
    await click(page(), 'Añadir nota interna')
    await field(page(), /^Nota interna/).setValue('Corregido')
    await click(page(), 'Desestimar')
    await flushPromises()
    expect(server.bodies(RESOLVE)).toEqual([{ action: 'dismiss', resolutionNote: 'Corregido' }])
    expect(outcome()).toContain('Denuncia desestimada.')
  })
  it('sin explicación lo dice', async () => {
    queue(reported({ reports: [{ ...reports[0], text: undefined }] }))
    await setup()
    expect(pageText()).toContain('Sin explicación.')
  })
})

describe('reseña denunciada', () => {
  it('enseña lo que dice y quién la escribió, sin salir de la cola', async () => {
    server.on('GET /api/professors/search', reply(collection([searchResult({ id: 'p0', fullName: 'Marta Ruizo' }), searchResult({ id: 'p9' }), searchResult()])))
      .on('GET /api/admin/reviews', ({ params }) => reply(collection(params.professor === 'p1' ? [adminReview({ id: 'otra' }), adminReview({ explainsWell: true })] : [])))
    queue(review)
    await setup()
    const text = row('Reseña: Reseña sobre Marta Ruiz').text()
    expect(text).toContain('Curso 2025‑26')
    expect(text).toContain('explica bien')
    expect(link(page(), 'cuenta con 4 reseñas').attributes('href')).toBe('/admin/people?cuenta=a1')
    // Solo se miran los docentes que se llaman exactamente así.
    expect(server.callsTo('GET /api/admin/reviews').map((c) => c.params.professor)).toEqual(['p9', 'p1'])
  })
  it('si no aparece, lo dice y deja reintentar sin bloquear la decisión', async () => {
    server.on('GET /api/admin/reviews', reply(collection([])))
    queue(review)
    await setup()
    expect(pageText()).toContain('No se ha podido cargar lo que dice la reseña.')
    expect(labels(row('Reseña: Reseña sobre Marta Ruiz'))).toContain('Ocultar la reseña')
  })
})

describe('corregir datos', () => {
  it.each([
    ['professor', 'professors/p1', professor(), 'Nombre y apellidos', { fullName: 'Nuevo' }],
    ['degree', 'degrees/p1', degree(), 'Nombre', { name: 'Nuevo' }],
    ['subject', 'subjects/p1', subject(), 'Nombre', { name: 'Nuevo', year: 1 }],
  ] as const)('%s', async (type, path, current, label, body) => {
    server.on(QUEUE, reply(collection([queueItem({ type })]))).on(`GET /api/${path}`, reply(current)).on(`PUT /api/${path}`, reply({}))
    await setup()
    await click(page(), 'Corregir datos')
    await fill(page(), label, ' ')
    await click(page(), 'Guardar')
    expect(pageText()).toContain('Escribe el nombre.')
    await fill(page(), label, ' Nuevo ')
    await click(page(), 'Guardar')
    await flushPromises()
    expect(server.bodies(`PUT /api/${path}`)).toEqual([body])
    expect(outcome()).toContain('Guardado: Nuevo.')
    expect(labels(page())).toContain('Corregir datos')
  })
  it('Escape o cancelar lo dejan como estaba; si no carga, lo dice', async () => {
    server.on(QUEUE, reply(collection([queueItem()]))).sequence('GET /api/professors/p1', reply(null, 500), reply(professor()))
    await setup()
    await click(page(), 'Corregir datos')
    expect(pageText()).toContain('No se han podido cargar los datos.')
    await click(page(), 'Corregir datos')
    await page().find('form').trigger('keydown', { key: 'Escape' })
    expect(page().find('form').exists()).toBe(false)
    await click(page(), 'Corregir datos')
    await click(page(), 'Cancelar')
    expect(page().find('form').exists()).toBe(false)
  })
})
