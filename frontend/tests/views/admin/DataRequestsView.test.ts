import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import DataRequestsView from '../../../src/views/admin/DataRequestsView.vue'
import type { DataRequest } from '../../../src/types/admin'
import { collection, reply } from '../../support/server'
import { server } from '../../support/context'
import { professor, searchResult, withoutNulls } from '../../support/fixtures'
import { confirmed, dialog, labels, outcome, request, row, stubDialogs } from '../../support/admin'
import { click, fill, link, mountView, page, pageText } from '../../support/mount'

stubDialogs()
const LIST = 'GET /api/data_requests'
const STEP = 'POST /api/data_requests/dr1/resolve'
const SEARCH = 'GET /api/professors/search'
const verified = { status: 'in_review', identityVerifiedAt: '2026-05-20T10:00:00+00:00' } as const

const setup = () => mountView(DataRequestsView, { path: '/admin/data-requests', session: 'admin' })
const list = (...rs: Partial<DataRequest>[]) => server.on(LIST, reply(collection(rs.map((r) => withoutNulls(request(r))))))

beforeEach(() => {
  vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout', 'Date'], now: new Date('2026-06-01T12:00:00Z') })
  server.on('GET /api/professors/p1', reply(professor())).on(STEP, reply({}))
})

it('enseña quién, qué, el mensaje privado y la ficha', async () => {
  list({ requesterMessage: 'No soy yo' })
  await setup()
  const r = row('Supresión, Marta Ruiz')
  for (const t of ['marta@udp.test', 'No soy yo', 'Mensaje privado: no se publica.', 'Sin empezar']) expect(r.text()).toContain(t)
  expect(link(r, 'Marta Ruiz').attributes('href')).toBe('/admin/professors/p1')
  expect(link(r, 'marta@udp.test').attributes('href')).toBe('mailto:marta@udp.test')
})

it.each([
  ['2026-06-11T12:00:00Z', 'Quedan 10 días, hasta el 11 de junio de 2026'], ['2026-06-02T12:00:00Z', 'Queda 1 día'],
  ['2026-06-01T12:00:00Z', 'Vence hoy'], ['2026-05-01T12:00:00Z', 'Venció el 1 de mayo de 2026'],
])('plazo %s', async (slaDeadline, text) => {
  list({ slaDeadline })
  await setup()
  expect(pageText().replace(/\u00a0/g, ' ')).toContain(text)
})

it.each([
  ['pending', { status: 'pending' }, ['Asociar otra ficha', 'Pasar a revisión', 'Rechazar']],
  ['in_review', { status: 'in_review' }, ['Asociar otra ficha', 'Añadir nota interna', 'Verificar identidad', 'Devolver a sin empezar', 'Rechazar']],
  ['verificada', verified, ['Asociar otra ficha', 'Añadir nota interna', 'Suprimir y resolver', 'Devolver a sin empezar', 'Rechazar']],
  ['resuelta', { status: 'resolved', resolvedAt: '2026-05-30T10:00:00+00:00', resolutionNote: 'Por teléfono' }, []],
  ['rechazada', { status: 'rejected', professor: null }, []],
] as [string, Partial<DataRequest>, string[]][])('acciones: %s', async (_, r, expected) => {
  list(r)
  await setup()
  expect(labels(row('Supresión, Marta Ruiz'))).toEqual(expected)
  if (r.resolutionNote) expect(pageText()).toContain('Nota interna: Por teléfono')
})

it.each([
  ['Pasar a revisión', { status: 'pending' }, 'move_to_in_review', 'está en revisión'],
  ['Devolver a sin empezar', { status: 'in_review' }, 'revert_to_pending', 'vuelve a estar sin empezar'],
] as const)('«%s» no pregunta', async (name, r, action, text) => {
  list(r)
  await setup()
  await click(page(), name)
  await flushPromises()
  expect(server.bodies(STEP)).toEqual([{ action }])
  expect(outcome()).toContain(text)
})

it.each([
  ['Verificar identidad', { status: 'in_review' }, 'verify_identity', 'No se puede retirar'],
  ['Rechazar', { status: 'pending' }, 'reject', 'la nota interna no se le envía'],
  ['Suprimir y resolver', verified, 'resolve', 'Se va a borrar la ficha de Marta Ruiz. No se puede deshacer.'],
  ['Retirar y resolver', { ...verified, type: 'oposicion' }, 'resolve', 'No se podrá volver a publicar'],
  ['Cerrar la petición', { ...verified, type: 'replica' }, 'resolve', 'No publica ningún texto'],
  ['Marcar resuelta', { ...verified, type: 'rectificacion' }, 'resolve', '¿Has corregido ya los datos?'],
  ['Marcar resuelta', { ...verified, type: 'acceso', professor: null }, 'resolve', '¿Le has enviado ya sus datos?'],
] as [string, Partial<DataRequest>, string, string][])('«%s» pregunta y dice la consecuencia', async (name, r, action, warning) => {
  list(r)
  await setup()
  expect(await confirmed(page(), name)).toContain(warning)
  expect(server.bodies(STEP)).toEqual([{ action }])
  expect(server.callsTo(LIST)).toHaveLength(2)
})

it('sin identidad verificada no ofrece resolver y dice por qué', async () => {
  list({ status: 'in_review', type: 'rectificacion' })
  await setup()
  expect(labels(page())).not.toContain('Marcar resuelta')
  expect(pageText()).toContain('Antes de resolverla tienes que verificar su identidad.')
})

it('una réplica lleva a donde se publica', async () => {
  list({ ...verified, type: 'replica' })
  await setup()
  expect(link(page(), 'Marta Ruiz').attributes('href')).toBe('/admin/professors/p1#respuestas')
})

it('la nota se manda solo si cambia', async () => {
  list({ status: 'in_review', resolutionNote: 'Antes' })
  await setup()
  await click(page(), 'Devolver a sin empezar')
  await fill(page(), /^Nota interna/, 'Ahora')
  await click(page(), 'Devolver a sin empezar')
  expect(server.bodies(STEP)).toEqual([{ action: 'revert_to_pending' }, { action: 'revert_to_pending', resolutionNote: 'Ahora' }])
})

describe('elegir la ficha', () => {
  const PICK = 'Buscar la ficha del docente'
  async function search(text: string) {
    await fill(page(), PICK, text)
    vi.advanceTimersByTime(250)
    await flushPromises()
  }

  it('hace falta para una supresión u oposición sin ficha, y se manda al resolver', async () => {
    list({ ...verified, professor: null })
    server.on(SEARCH, reply(collection([searchResult(), searchResult({ id: 'p2', fullName: 'Marta Rey', status: 'hidden', subjectNames: [] })])))
    await setup()
    expect(pageText()).toContain('Elige antes la ficha que hay que retirar.')
    await search('marta')
    expect(page().findAll('fieldset label').map((l) => l.text().replace(/\s+/g, ' '))).toEqual(['Marta RuizCálculo (UDP)', 'Marta Rey, ocultoSin asignaturas'])
    await page().findAll('input[type=radio]')[1].setValue()
    expect(await confirmed(page(), 'Suprimir y resolver')).toContain('la ficha que has elegido')
    expect(server.bodies(STEP)).toEqual([{ action: 'resolve', professorId: 'p2' }])
  })

  // Suprimir la ficha equivocada no tiene vuelta atrás.
  it('cambiar la búsqueda anula la elegida', async () => {
    list({ ...verified, professor: null })
    server.on(SEARCH, reply(collection([searchResult()])))
    await setup()
    await search('marta')
    await page().find('input[type=radio]').setValue()
    expect(labels(page())).toContain('Suprimir y resolver')
    await fill(page(), PICK, 'eva')
    expect(labels(page())).not.toContain('Suprimir y resolver')
  })

  it('se puede cambiar la que indicó', async () => {
    list({ status: 'pending' })
    server.on(SEARCH, reply(collection([searchResult({ id: 'p2' })])))
    await setup()
    await click(page(), 'Asociar otra ficha')
    await search('marta')
    await page().find('input[type=radio]').setValue()
    await click(page(), 'Pasar a revisión')
    expect(server.bodies(STEP)).toEqual([{ action: 'move_to_in_review', professorId: 'p2' }])
  })

  it.each([['sin resultados', reply(collection([])), 'No hay ninguna ficha con ese nombre.'], ['con un error', reply(null, 500), 'No se pudo buscar.']])('%s lo dice', async (_, r, text) => {
    list({ status: 'in_review', professor: null })
    server.on(SEARCH, r)
    await setup()
    await search('marta')
    expect(pageText()).toContain(text)
  })
})

it('si el paso falla, dice por qué dentro del diálogo', async () => {
  list(verified)
  server.on(STEP, reply({ detail: 'Esta solicitud ya está cerrada.' }, 409))
  await setup()
  await confirmed(page(), 'Suprimir y resolver')
  expect(dialog().find('[role=alert]').text()).toBe('Esta solicitud ya está cerrada.')
})

it('una ficha que no carga no bloquea la solicitud', async () => {
  list({})
  server.on('GET /api/professors/p1', reply(null, 500))
  await setup()
  expect(pageText()).toContain('Ficha: no se ha podido cargar.')
})

it('abiertas y cerradas van aparte; ninguna, vacía; un fallo, reintento', async () => {
  server.sequence(LIST, reply(null, 500), reply(collection([])))
  const { wrapper } = await setup()
  await click(page(), 'Volver a intentarlo')
  expect(pageText()).toContain('No ha llegado ninguna solicitud')
  wrapper.unmount()

  list({ id: 'a', status: 'resolved', professor: null, resolvedAt: '2026-05-01T00:00:00Z', requesterName: 'Vieja' }, { id: 'b', status: 'rejected', professor: null, resolvedAt: '2026-05-09T00:00:00Z', requesterName: 'Nueva' })
  await setup()
  expect(pageText()).toContain('No hay ninguna esperando.')
  expect(page().findAll('h2').at(-1)!.text()).toContain('Cerradas')
  expect(pageText().indexOf('Nueva')).toBeLessThan(pageText().indexOf('Vieja'))
})

it('sin confirmar el correo no se puede verificar la identidad', async () => {
  list({ status: 'in_review', emailConfirmedAt: null, about: 'UDP, Cálculo' })
  await setup()
  expect(pageText()).toContain('Correo sin confirmar.')
  expect(pageText()).toContain('Cómo encontrar sus datos: UDP, Cálculo')
  expect(labels(row('Supresión, Marta Ruiz'))).not.toContain('Verificar identidad')
  expect(pageText()).toContain('Falta que abra el enlace')
})

it.each([
  [{ kind: 'staff', matchesProfessor: true }, 'Es un correo de personal de UDP.', false],
  [{ kind: 'student', matchesProfessor: false }, 'Es un correo de estudiante de UDP.', true],
] as const)('de quién es el correo %#', async (at, text, warns) => {
  list({ institutionalEmail: { university: 'UDP', ...at } })
  await setup()
  expect(pageText()).toContain(text)
  expect(pageText().includes('No es la universidad de la ficha.')).toBe(warns)
})

it('desde una cuenta: sin correo ni ficha, y la nota es la respuesta', async () => {
  list({ ...verified, subject: 'account', type: 'rectificacion', requesterName: 'Cuenta de estudiante', requesterEmail: '', professor: null, account: '/api/users/a1' })
  await setup()
  expect(link(page(), 'esta cuenta').attributes('href')).toBe('/admin/people?cuenta=a1')
  expect(pageText()).not.toContain('Ficha:')
  expect(pageText()).toContain('contéstale en la nota')
  await click(page(), 'Marcar resuelta')
  expect(dialog().text()).toContain('lo que hayas escrito en la nota')
})

it('de otra persona: suprimir borra su contacto', async () => {
  list({ ...verified, subject: 'other', professor: null })
  await setup()
  expect(pageText()).toContain('Al resolverla se borran su correo')
  await click(page(), 'Marcar resuelta')
  expect(dialog().text()).toContain('ese correo es el último')
})
