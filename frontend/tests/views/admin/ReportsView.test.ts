import { describe, expect, it } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import ReportsView from '../../../src/views/admin/ReportsView.vue'
import { collection, reply } from '../../support/server'
import { server, takeUncaught } from '../../support/context'
import { report } from '../../support/fixtures'
import { button, buttons, click, mountView, pageText } from '../../support/mount'

const LIST = 'GET /api/reports'
const RESOLVE = 'POST /api/reports/rep1/resolve'
const none = { professor: null }
const setup = async () => (await mountView(ReportsView, { session: 'admin' })).wrapper

describe('ReportsView', () => {
  it('carga y lista vacía', async () => {
    const pending = server.hold(LIST)
    await setup()
    expect(pageText()).toContain('Cargando…')
    expect(pageText()).not.toContain('Sin denuncias.')
    pending.resolve(reply(collection([])))
    await flushPromises()
    expect(pageText()).not.toContain('Cargando…')
    expect(pageText()).toContain('Sin denuncias.')
  })

  it.each([
    ['Profesor', {}, 'p1'],
    ['Usuario', { ...none, targetUser: '/api/users/usr1' }, 'usr1'],
    ['Asignatura', { ...none, subject: '/api/subjects/s1' }, 's1'],
    ['Grado', { ...none, degree: '/api/degrees/d1' }, 'd1'],
    ['Reseña', { ...none, review: '/api/reviews/r1' }, 'r1'],
  ])('identifica lo denunciado: %s', async (type, target, id) => {
    server.on(LIST, reply(collection([report(target)])))
    await setup()
    expect(pageText()).toContain(type)
    expect(pageText()).toContain(id)
  })

  it.each([
    ['nombre_inapropiado', 'Nombre inapropiado'], ['nombre_incorrecto', 'Nombre incorrecto'],
    ['spam', 'Spam'], ['otro', 'Otro'], ['motivo_nuevo', 'motivo_nuevo'],
  ])('traduce el motivo %s', async (reason, label) => {
    server.on(LIST, reply(collection([report({ reason, reasonOtherText: 'explicación' })])))
    await setup()
    expect(pageText()).toContain(label)
    expect(pageText()).toContain('explicación')
  })

  it.each([['resolved', 'Resuelto'], ['dismissed', 'Desestimado']] as const)('una %s no admite acciones', async (status, label) => {
    server.on(LIST, reply(collection([report({ status })])))
    const w = await setup()
    expect(pageText()).toContain(label)
    expect(buttons(w, /./)).toHaveLength(0)
  })

  it.each([
    ['Confirmar', 'uphold', 'resolved', 'Resuelto'],
    ['Desestimar', 'dismiss', 'dismissed', 'Desestimado'],
  ] as const)('%s', async (name, action, status, label) => {
    server.on(LIST, reply(collection([report(), report({ id: 'rep2' })]))).on(RESOLVE, reply(report({ status })))
    const w = await setup()
    await click(w, name)
    expect(server.bodies(RESOLVE)).toEqual([{ action }])
    expect(pageText()).toContain(label)
    expect(buttons(w, name)).toHaveLength(1)
    expect(server.callsTo(LIST)).toHaveLength(1)
  })

  it('mientras resuelve, bloquea solo esa denuncia', async () => {
    server.on(LIST, reply(collection([report(), report({ id: 'rep2' })])))
    const pending = server.hold(RESOLVE)
    const w = await setup()
    await click(w, 'Confirmar')
    expect(buttons(w, 'Desestimar').map((b) => b.attributes('disabled') !== undefined)).toEqual([true, false])
    pending.resolve(reply(report({ status: 'resolved' })))
    await flushPromises()
  })

  it('si falla, sigue pendiente y se puede reintentar', async () => {
    server.on(LIST, reply(collection([report()]))).on(RESOLVE, reply(null, 500))
    const w = await setup()
    await click(w, 'Confirmar')
    takeUncaught()
    expect(pageText()).toContain('Pendiente')
    expect(button(w, 'Confirmar').attributes('disabled')).toBeUndefined()
  })

  // BUG ReportsView.vue: sin try/finally, "Cargando…" para siempre.
  it.fails('si la lista no carga, deja de cargar', async () => {
    server.on(LIST, reply(null, 500))
    await setup()
    expect(pageText()).not.toContain('Cargando…')
  })

  // BUG ReportsView.vue: try/finally sin catch; el error se pierde.
  it.fails('si falla, muestra el motivo', async () => {
    server.on(LIST, reply(collection([report()]))).on(RESOLVE, reply({ detail: 'Este report ya está "resolved".' }, 409))
    const w = await setup()
    await click(w, 'Confirmar')
    expect(pageText()).toContain('Este report ya está "resolved".')
  })

  // BUG ReportsView.vue: el motivo existe en la ficha y en ReportReason.php.
  it.fails('traduce el motivo lenguaje_inapropiado', async () => {
    server.on(LIST, reply(collection([report({ reason: 'lenguaje_inapropiado' })])))
    await setup()
    expect(pageText()).toContain('Lenguaje inapropiado')
  })

  // BUG ReportsView.vue: la API denuncia comentarios (Report::reviewComment)
  // y el admin no ve sobre qué está decidiendo.
  it.fails('identifica un comentario denunciado', async () => {
    server.on(LIST, reply(collection([{ ...report(none), reviewComment: '/api/review_comments/c1' }])))
    await setup()
    expect(pageText()).toContain('Comentario')
  })
})
