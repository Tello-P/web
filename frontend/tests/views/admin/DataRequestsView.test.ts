import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import DataRequestsView from '../../../src/views/admin/DataRequestsView.vue'
import { collection, reply } from '../../support/server'
import { server } from '../../support/context'
import { dataRequest } from '../../support/fixtures'
import { buttons, click, mountView, pageText } from '../../support/mount'

const LIST = 'GET /api/data_requests'
const RESOLVE = 'POST /api/data_requests/dr1/resolve'
const setup = async () => (await mountView(DataRequestsView, { session: 'admin' })).wrapper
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
    ['pending', ['Pasar a revisión', 'Rechazar']], ['resolved', []], ['rejected', []],
  ] as const)('acciones de una %s', async (status, expected) => {
    server.on(LIST, reply(collection([dataRequest({ status })])))
    expect(names(await setup())).toEqual(expected)
  })

  it.each([
    ['pending', 'Pasar a revisión', 'move_to_in_review'], ['pending', 'Rechazar', 'reject'],
    ['in_review', 'Marcar resuelta', 'resolve'], ['in_review', 'Rechazar', 'reject'],
  ] as const)('%s: "%s" manda %s y recarga', async (status, name, action) => {
    server.on(LIST, reply(collection([dataRequest({ status })]))).on(RESOLVE, reply({}))
    const w = await setup()
    await click(w, name)
    expect(server.bodies(RESOLVE)).toEqual([{ action }])
    expect(server.callsTo(LIST)).toHaveLength(2)
  })

  // BUG DataRequestsView.vue: el backend exige verify_identity antes de
  // resolver (DataRequestResolutionProcessor) y la vista no lo ofrece: ninguna
  // solicitud RGPD se puede resolver desde la web, siempre 409.
  it.fails('una solicitud en revisión permite acreditar la identidad', async () => {
    server.on(LIST, reply(collection([dataRequest({ status: 'in_review' })])))
    expect(names(await setup()).join()).toMatch(/identidad/i)
  })

  // BUG DataRequestsView.vue: el 409 anterior tampoco se muestra.
  it.fails('si la acción falla, muestra el motivo', async () => {
    const detail = 'No se puede resolver sin verificar antes la identidad del solicitante.'
    server.on(LIST, reply(collection([dataRequest({ status: 'in_review' })]))).on(RESOLVE, reply({ detail }, 409))
    const w = await setup()
    await click(w, 'Marcar resuelta')
    expect(pageText()).toContain(detail)
  })

  // BUG DataRequestsView.vue: sin try/finally, "Cargando…" para siempre.
  it.fails('si la lista no carga, deja de cargar', async () => {
    server.on(LIST, reply(null, 500))
    await setup()
    expect(pageText()).not.toContain('Cargando…')
  })
})
