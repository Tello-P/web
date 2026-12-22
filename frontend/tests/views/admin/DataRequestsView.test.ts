import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import DataRequestsView from '../../../src/views/admin/DataRequestsView.vue'
import { collection, reply } from '../../support/server'
import { server } from '../../support/context'
import { dataRequest, searchResult, withoutNulls } from '../../support/fixtures'
import { button, buttons, click, field, fill, mountView, options, pageText } from '../../support/mount'

const LIST = 'GET /api/data_requests'
const RESOLVE = 'POST /api/data_requests/dr1/resolve'
const setup = async () => (await mountView(DataRequestsView, { session: 'admin' })).wrapper
const list = (o: Parameters<typeof dataRequest>[0]) =>
  server.on(LIST, reply(collection([withoutNulls(dataRequest(o))])))
const verified = { status: 'in_review', identityVerifiedAt: '2026-05-20T10:00:00+00:00' } as const
const names = (w: Awaited<ReturnType<typeof setup>>) => buttons(w, /./).map((b) => b.text())

beforeEach(() => {
  vi.useFakeTimers({ toFake: ['Date'], now: new Date('2026-06-01T12:00:00Z') })
})

describe('DataRequestsView', () => {
  it('carga y lista vacía', async () => {
    const pending = server.hold(LIST)
    await setup()
    expect(pageText()).toContain('Cargando…')
    pending.resolve(reply(collection([])))
    await flushPromises()
    expect(pageText()).not.toContain('Cargando…')
    expect(pageText()).toContain('Sin solicitudes.')
  })

  it('muestra solicitante, tipo, estado y mensaje', async () => {
    server.on(LIST, reply(collection([dataRequest({ requesterMessage: 'No soy yo' })])))
    await setup()
    for (const t of ['supresion', 'pending', 'Marta Ruiz', 'marta@udp.test', '"No soy yo"', 'SLA:']) {
      expect(pageText()).toContain(t)
    }
  })

  it.each([
    ['2026-06-06T12:00:00Z', false], ['2026-06-06T11:59:59Z', true], ['2026-05-01T00:00:00Z', true],
  ])('plazo %s → urgente: %s', async (slaDeadline, urgent) => {
    server.on(LIST, reply(collection([dataRequest({ slaDeadline })])))
    await setup()
    expect(pageText().includes('Urgente')).toBe(urgent)
  })

  it.each([
    ['pendiente', { status: 'pending' }, ['Pasar a revisión', 'Rechazar']],
    ['en revisión', { status: 'in_review' }, ['Verificar identidad', 'Marcar resuelta', 'Volver a pendiente', 'Rechazar']],
    ['con identidad verificada', verified, ['Marcar resuelta', 'Volver a pendiente', 'Rechazar']],
    ['resuelta', { status: 'resolved' }, []], ['rechazada', { status: 'rejected' }, []],
  ] as const)('acciones: %s', async (_, state, expected) => {
    list(state)
    expect(names(await setup())).toEqual(expected)
  })

  it.each([
    ['pendiente', { status: 'pending' }, 'Pasar a revisión', 'move_to_in_review'],
    ['pendiente', { status: 'pending' }, 'Rechazar', 'reject'],
    ['en revisión', { status: 'in_review' }, 'Verificar identidad', 'verify_identity'],
    ['en revisión', { status: 'in_review' }, 'Volver a pendiente', 'revert_to_pending'],
    ['en revisión', { status: 'in_review' }, 'Rechazar', 'reject'],
    ['verificada', verified, 'Marcar resuelta', 'resolve'],
  ] as const)('%s: "%s" manda %s y recarga', async (_, state, name, action) => {
    list(state)
    server.on(RESOLVE, reply({}))
    const w = await setup()
    await click(w, name)
    expect(server.bodies(RESOLVE)).toEqual([{ action }])
    expect(server.callsTo(LIST)).toHaveLength(2)
  })

  // El backend exige acreditarla para resolver cualquier tipo de solicitud.
  it('sin identidad verificada no deja resolver y dice por qué', async () => {
    list({ status: 'in_review', type: 'rectificacion' })
    const w = await setup()
    expect(pageText()).toContain('Identidad sin verificar')
    expect(pageText()).toContain('verifica antes la identidad')
    expect(button(w, 'Marcar resuelta').attributes('disabled')).toBeDefined()
  })

  it('tras verificarla, lo muestra y deja resolver', async () => {
    server.sequence(LIST, reply(collection([dataRequest({ status: 'in_review' })])), reply(collection([dataRequest(verified)])))
      .on(RESOLVE, reply({}))
    const w = await setup()
    await click(w, 'Verificar identidad')
    expect(pageText()).toContain('Identidad verificada el 20/5/2026')
    expect(button(w, 'Marcar resuelta').attributes('disabled')).toBeUndefined()
  })

  it('si la acción falla, muestra el motivo y deja reintentar', async () => {
    const detail = 'No se puede aplicar la acción en este estado.'
    list(verified)
    server.on(RESOLVE, reply({ detail }, 409))
    const w = await setup()
    await click(w, 'Marcar resuelta')
    expect(pageText()).toContain(detail)
    expect(button(w, 'Marcar resuelta').attributes('disabled')).toBeUndefined()
  })

  it('si la lista no carga, lo dice y deja reintentar', async () => {
    server.sequence(LIST, reply(null, 500), reply(collection([])))
    const w = await setup()
    expect(pageText()).not.toContain('Cargando…')
    expect(pageText()).not.toContain('Sin solicitudes.')
    expect(pageText()).toContain('No se pudieron cargar las solicitudes.')
    await click(w, 'Reintentar')
    expect(pageText()).toContain('Sin solicitudes.')
  })
})

describe('supresión sin ficha asociada', () => {
  const SEARCH = 'GET /api/professors/search'
  const NAME = 'Buscar la ficha del profesor'
  const CHOICE = 'Ficha afectada'

  beforeEach(() => {
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout', 'Date'], now: new Date('2026-06-01T12:00:00Z') })
    list({ ...verified, professor: null })
  })

  async function search(w: Awaited<ReturnType<typeof setup>>, text: string) {
    await fill(w, NAME, text)
    vi.advanceTimersByTime(250)
    await flushPromises()
  }
  const blocked = (w: Awaited<ReturnType<typeof setup>>) => button(w, 'Marcar resuelta').attributes('disabled') !== undefined

  it('pide la ficha y la manda al resolver', async () => {
    server.on(SEARCH, reply(collection([searchResult(), searchResult({ id: 'p2', fullName: 'Marta Rey', subjectNames: [] })])))
      .on(RESOLVE, reply({}))
    const w = await setup()
    expect(pageText()).toContain('indica antes qué ficha')
    expect(blocked(w)).toBe(true)

    await search(w, 'marta')
    expect(options(field(w, CHOICE))).toEqual(['Selecciona…', 'Marta Ruiz · UDP · Cálculo', 'Marta Rey · UDP'])
    await fill(w, CHOICE, 'p2')
    await click(w, 'Marcar resuelta')
    expect(server.bodies(RESOLVE)).toEqual([{ action: 'resolve', professorId: 'p2' }])
  })

  // Suprimir la ficha equivocada no tiene vuelta atrás.
  it('cambiar la búsqueda anula la ficha elegida', async () => {
    server.on(SEARCH, reply(collection([searchResult()])))
    const w = await setup()
    await search(w, 'marta')
    await fill(w, CHOICE, 'p1')
    expect(blocked(w)).toBe(false)
    await fill(w, NAME, 'eva')
    expect(blocked(w)).toBe(true)
  })

  it.each([
    ['sin resultados', reply(collection([])), 'No hay ninguna ficha con ese nombre.'],
    ['con un error', reply(null, 500), 'No se pudo buscar.'],
  ])('%s lo dice', async (_, r, message) => {
    server.on(SEARCH, r)
    const w = await setup()
    await search(w, 'marta')
    expect(pageText()).toContain(message)
  })

  it.each(['oposicion', 'rectificacion'] as const)('una %s no la necesita', async (type) => {
    list({ ...verified, type, professor: null })
    const w = await setup()
    expect(w.findAll('input')).toHaveLength(0)
    expect(blocked(w)).toBe(false)
  })
})
