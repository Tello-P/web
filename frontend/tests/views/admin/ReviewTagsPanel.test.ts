import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, type VueWrapper } from '@vue/test-utils'
import CatalogView from '../../../src/views/admin/CatalogView.vue'
import { collection, networkError, reply } from '../../support/server'
import { server } from '../../support/context'
import { reviewTag } from '../../support/fixtures'
import { button, buttons, click, field, fill, mountView, pageText } from '../../support/mount'

const LIST = 'GET /api/review_tags'
const CREATE = 'POST /api/review_tags'
const UPDATE = 'PUT /api/review_tags/t1'
const DELETE = 'DELETE /api/review_tags/t1'
const DUPLICATED = 'Ya existe una etiqueta con ese nombre.'
const violations = reply({ detail: 'x', violations: [{ message: 'Uno.' }, { message: 'Dos.' }] }, 422)

const confirm = vi.fn<(message?: string) => boolean>()

beforeEach(() => {
  vi.stubGlobal('confirm', confirm.mockReset().mockReturnValue(true))
  server.on('GET /api/universities', reply(collection([]))).on(LIST, reply(collection([reviewTag()])))
})

async function setup() {
  const { wrapper } = await mountView(CatalogView, { path: '/admin/catalog', session: 'admin' })
  await click(wrapper, 'Etiquetas')
  return wrapper
}
const alert = (w: VueWrapper) => w.find('[role="alert"]').text()
const editing = (w: VueWrapper) => w.find('input[aria-label="Nombre de la etiqueta"]')

describe('pestaña de etiquetas', () => {
  it('lista las activas y las retiradas', async () => {
    server.on(LIST, reply(collection([reviewTag(), reviewTag({ id: 't2', '@id': '/api/review_tags/t2', name: 'Vieja', active: false })])))
    const w = await setup()
    expect(w.findAll('tbody tr').map((r) => r.findAll('td').slice(0, 2).map((c) => c.text())))
      .toEqual([['Clases amenas', 'Activa'], ['Vieja', 'Retirada']])
  })

  it('vacía', async () => {
    server.on(LIST, reply(collection([])))
    await setup()
    expect(pageText()).toContain('Sin etiquetas.')
  })

  it('si no carga, lo dice', async () => {
    server.on(LIST, reply(null, 500))
    expect(alert(await setup())).toBe('No se pudieron cargar las etiquetas.')
  })

  it('crea una con el nombre recortado, recarga y vacía el campo', async () => {
    server.sequence(LIST, reply(collection([])), reply(collection([reviewTag({ name: 'Exigente' })]))).on(CREATE, reply({}, 201))
    const w = await setup()
    await fill(w, 'Nombre', '   ')
    expect(button(w, 'Añadir').attributes('disabled')).toBeDefined()
    await fill(w, 'Nombre', ' Exigente ')
    await click(w, 'Añadir')
    expect(server.bodies(CREATE)).toEqual([{ name: 'Exigente' }])
    expect(pageText()).toContain('Exigente')
    expect(field(w, 'Nombre').element.value).toBe('')
  })

  it.each([
    ['409', reply({ detail: 'x' }, 409), DUPLICATED], ['422', violations, 'Uno. Dos.'],
    ['red caída', networkError(), 'No se pudo guardar el cambio.'],
  ])('crear con %s: avisa y conserva lo escrito', async (_, r, message) => {
    server.on(CREATE, r)
    const w = await setup()
    await fill(w, 'Nombre', 'Exigente')
    await click(w, 'Añadir')
    expect(alert(w)).toBe(message)
    expect(field(w, 'Nombre').element.value).toBe('Exigente')
  })

  it('renombrar conserva el estado', async () => {
    server.on(LIST, reply(collection([reviewTag({ active: false })]))).on(UPDATE, reply({}))
    const w = await setup()
    await click(w, 'Editar')
    await editing(w).setValue(' Amena ')
    await click(w, 'Guardar')
    expect(server.bodies(UPDATE)).toEqual([{ name: 'Amena', active: false }])
    expect(editing(w).exists()).toBe(false)
  })

  it('si renombrar falla, sigue en edición; cancelar no guarda', async () => {
    server.on(UPDATE, reply(null, 409))
    const w = await setup()
    await click(w, 'Editar')
    await click(w, 'Guardar')
    expect(alert(w)).toBe(DUPLICATED)
    expect(editing(w).exists()).toBe(true)
    await click(w, 'Cancelar')
    expect(editing(w).exists()).toBe(false)
    expect(server.callsTo(UPDATE)).toHaveLength(1)
  })

  it.each([['Retirar', true], ['Reactivar', false]])('%s cambia solo el estado', async (name, active) => {
    server.on(LIST, reply(collection([reviewTag({ active })]))).on(UPDATE, reply({}))
    const w = await setup()
    await click(w, name)
    expect(server.bodies(UPDATE)).toEqual([{ name: 'Clases amenas', active: !active }])
  })

  it('eliminar pide confirmación', async () => {
    server.sequence(LIST, reply(collection([reviewTag()])), reply(collection([]))).on(DELETE, reply(null, 204))
    const w = await setup()
    confirm.mockReturnValueOnce(false)
    await click(w, 'Eliminar')
    expect(server.callsTo(DELETE)).toHaveLength(0)
    await click(w, 'Eliminar')
    expect(confirm).toHaveBeenLastCalledWith('¿Eliminar la etiqueta "Clases amenas"?')
    expect(server.callsTo(DELETE)).toHaveLength(1)
    expect(pageText()).toContain('Sin etiquetas.')
  })

  it('una etiqueta en uso no se elimina: propone retirarla', async () => {
    server.on(DELETE, reply({ detail: 'x' }, 409))
    const w = await setup()
    await click(w, 'Eliminar')
    expect(alert(w)).toContain('Retírala en lugar de eliminarla.')
    expect(pageText()).toContain('Clases amenas')
  })

  it('mientras guarda, bloquea las acciones', async () => {
    const pending = server.hold(UPDATE)
    const w = await setup()
    await click(w, 'Retirar')
    for (const name of ['Editar', 'Retirar', 'Eliminar', 'Añadir']) {
      expect(buttons(w, name)[0].attributes('disabled'), name).toBeDefined()
    }
    pending.resolve(reply({}))
    await flushPromises()
  })
})
