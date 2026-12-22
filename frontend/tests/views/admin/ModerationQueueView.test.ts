import { describe, expect, it } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import ModerationQueueView from '../../../src/views/admin/ModerationQueueView.vue'
import { collection, reply } from '../../support/server'
import { server } from '../../support/context'
import { queueItem } from '../../support/fixtures'
import { buttons, click, mountView, pageText } from '../../support/mount'

const QUEUE = 'GET /api/admin/moderation'
const setup = async () => (await mountView(ModerationQueueView, { session: 'admin' })).wrapper
const reviewItem = queueItem({ type: 'review', id: 'r1', summary: 'Reseña de ana', status: 'published', reported: true })

describe('ModerationQueueView', () => {
  it('carga y cola vacía', async () => {
    const pending = server.hold(QUEUE)
    await setup()
    expect(pageText()).toContain('Cargando…')
    pending.resolve(reply(collection([])))
    await flushPromises()
    expect(pageText()).not.toContain('Cargando…')
    expect(pageText()).toContain('Cola vacía.')
  })

  it('distingue tipo, estado y si está denunciado', async () => {
    server.on(QUEUE, reply(collection([queueItem()])))
    const w = await setup()
    for (const t of ['Profesor', 'pending', 'Marta Ruiz']) expect(pageText()).toContain(t)
    expect(pageText()).not.toContain('Denunciado')
    w.unmount()

    server.on(QUEUE, reply(collection([reviewItem])))
    await setup()
    for (const t of ['Denunciado', 'Reseña', 'Reseña de ana']) expect(pageText()).toContain(t)
  })

  it.each([
    ['profesor pendiente', 'Aprobar', queueItem(), 'POST /api/professors/p1/moderate', 'approve'],
    ['profesor pendiente', 'Rechazar', queueItem(), 'POST /api/professors/p1/moderate', 'reject'],
    ['profesor publicado', 'Confirmar', queueItem({ status: 'published' }), 'POST /api/professors/p1/moderate', 'dismiss'],
    ['profesor publicado', 'Rechazar', queueItem({ status: 'published' }), 'POST /api/professors/p1/moderate', 'reject'],
    ['profesor oculto', 'Restaurar', queueItem({ status: 'hidden' }), 'POST /api/professors/p1/moderate', 'restore'],
    ['reseña', 'Ocultar', reviewItem, 'POST /api/reviews/r1/moderate', 'hide'],
    ['reseña oculta', 'Restaurar', { ...reviewItem, status: 'hidden' as const }, 'POST /api/reviews/r1/moderate', 'restore'],
  ])('%s: "%s"', async (_, name, item, route, action) => {
    server.sequence(QUEUE, reply(collection([item])), reply(collection([]))).on(route, reply({}))
    const w = await setup()
    await click(w, name)
    expect(server.bodies(route)).toEqual([{ action }])
    expect(server.callsTo(QUEUE)).toHaveLength(2)
    expect(pageText()).toContain('Cola vacía.')
  })

  it('actúa sobre el elemento pulsado', async () => {
    server.on(QUEUE, reply(collection([queueItem(), queueItem({ id: 'p2', summary: 'Otro' })])))
      .on('POST /api/professors/p2/moderate', reply({}))
    const w = await setup()
    await buttons(w, 'Aprobar')[1].trigger('click')
    await flushPromises()
    expect(server.callsTo('POST /api/professors/p2/moderate')).toHaveLength(1)
  })

  it('si la cola no carga, lo dice y deja reintentar', async () => {
    server.sequence(QUEUE, reply(null, 500), reply(collection([])))
    const w = await setup()
    expect(pageText()).not.toContain('Cargando…')
    expect(pageText()).not.toContain('Cola vacía.')
    expect(pageText()).toContain('No se pudo cargar la cola de moderación.')
    await click(w, 'Reintentar')
    expect(pageText()).toContain('Cola vacía.')
  })

  it('si la acción falla, muestra el motivo', async () => {
    server.on(QUEUE, reply(collection([queueItem()])))
      .on('POST /api/professors/p1/moderate', reply({ detail: 'No se puede aplicar la acción.' }, 409))
    const w = await setup()
    await click(w, 'Aprobar')
    expect(pageText()).toContain('No se puede aplicar la acción.')
    expect(buttons(w, 'Aprobar')[0].attributes('disabled')).toBeUndefined()
  })

  // La acción que no corresponde al estado devuelve 409.
  it.each([
    ['profesor pendiente', queueItem(), ['Aprobar', 'Rechazar']],
    ['profesor publicado', queueItem({ status: 'published' }), ['Confirmar', 'Rechazar']],
    ['profesor oculto', queueItem({ status: 'hidden' }), ['Restaurar']],
    ['reseña publicada', reviewItem, ['Ocultar']],
    ['reseña oculta', { ...reviewItem, status: 'hidden' as const }, ['Restaurar']],
  ])('%s: solo ofrece lo que admite su estado', async (_, item, expected) => {
    server.on(QUEUE, reply(collection([item])))
    expect(buttons(await setup(), /./).map((b) => b.text())).toEqual(expected)
  })

  it('mientras actúa, bloquea los botones', async () => {
    server.on(QUEUE, reply(collection([queueItem()])))
    const pending = server.hold('POST /api/professors/p1/moderate')
    const w = await setup()
    await click(w, 'Aprobar')
    expect(buttons(w, /./).every((b) => b.attributes('disabled') !== undefined)).toBe(true)
    pending.resolve(reply({}))
    await flushPromises()
  })
})
