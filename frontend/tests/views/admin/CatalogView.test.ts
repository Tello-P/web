import { beforeEach, describe, expect, it, vi } from 'vitest'
import { DOMWrapper, flushPromises, type VueWrapper } from '@vue/test-utils'
import CatalogView from '../../../src/views/admin/CatalogView.vue'
import { collection, reply } from '../../support/server'
import { server } from '../../support/context'
import { degree, professor, subject, university } from '../../support/fixtures'
import { button, click, field, fill, mountView, options, pageText } from '../../support/mount'

const violations = reply({ detail: 'x', violations: [{ message: 'Uno.' }, { message: 'Dos.' }] }, 422)

/** Lo común a las cuatro pestañas: alta, edición en línea y borrado. */
const tabs = [
  {
    tab: 'Universidades', name: 'Universidad de Prueba',
    list: 'GET /api/universities', create: 'POST /api/universities', item: '/api/universities/u1',
    add: 'Añadir universidad', other: university({ '@id': '/api/universities/u2', id: 'u2', name: 'Otra' }),
    show: async () => {},
    fillNew: async (w: VueWrapper) => {
      await fill(w, 'Nombre', 'Nueva')
      await fill(w, 'Acrónimo', 'NVA')
      await fill(w, 'Dominio email', 'nva.es')
    },
    created: { name: 'Nueva', acronym: 'NVA', emailDomain: 'nva.es' },
    edited: { name: 'Editado', acronym: 'UDP', emailDomain: 'udp.test' }, entity: university,
  },
  {
    tab: 'Grados', name: 'Informática',
    list: 'GET /api/degrees', create: 'POST /api/degrees', item: '/api/degrees/d1',
    add: 'Añadir grado', other: degree({ '@id': '/api/degrees/d2', id: 'd2', name: 'Otra' }),
    show: async (w: VueWrapper) => { await fill(w, 'Filtrar por universidad', 'u1') },
    fillNew: async (w: VueWrapper) => {
      await fill(w, 'Universidad', 'u1')
      await fill(w, 'Nombre del grado', 'Nueva')
    },
    created: { name: 'Nueva', university: '/api/universities/u1' }, edited: { name: 'Editado' }, entity: degree,
  },
  {
    tab: 'Asignaturas', name: 'Cálculo',
    list: 'GET /api/subjects', create: 'POST /api/subjects', item: '/api/subjects/s1',
    add: 'Añadir asignatura', other: subject({ '@id': '/api/subjects/s2', id: 's2', name: 'Otra' }),
    show: async (w: VueWrapper) => {
      await fill(w, 'Filtrar por universidad', 'u1')
      await fill(w, 'Filtrar por grado', 'd1')
    },
    fillNew: async (w: VueWrapper) => {
      await fill(w, 'Grado', 'd1')
      await fill(w, 'Nombre', 'Nueva')
      await fill(w, 'Año', 4)
    },
    created: { name: 'Nueva', year: 4, degree: '/api/degrees/d1' }, edited: { name: 'Editado', year: 1 }, entity: subject,
  },
  {
    tab: 'Profesores', name: 'Marta Ruiz',
    list: 'GET /api/professors', create: 'POST /api/professors', item: '/api/professors/p1',
    add: 'Añadir', other: professor({ '@id': '/api/professors/p2', id: 'p2', fullName: 'Otra' }),
    show: async () => {},
    fillNew: async (w: VueWrapper) => { await fill(w, 'Nombre completo', 'Nueva') },
    created: { fullName: 'Nueva' }, edited: { fullName: 'Editado' },
    entity: (o: { name?: string }) => professor({ fullName: o.name }),
  },
]

beforeEach(() => {
  server
    .on('GET /api/universities', reply(collection([university(), tabs[0].other])))
    .on('GET /api/degrees', reply(collection([degree(), tabs[1].other])))
    .on('GET /api/subjects', reply(collection([subject(), tabs[2].other])))
    .on('GET /api/professors', reply(collection([professor(), tabs[3].other])))
})

async function setup(tab = 'Universidades') {
  const { wrapper } = await mountView(CatalogView, { path: '/admin/catalog', session: 'admin' })
  await click(wrapper, tab)
  return wrapper
}

const rows = (w: VueWrapper) => w.findAll('tbody tr').map((r) => r.text().replace(/\s+/g, ' '))
const rowOf = (w: VueWrapper, name: string) => w.findAll('tbody tr').find((r) => r.text().includes(name))!
const editing = (w: VueWrapper) => w.findAll('tbody tr').find((r) => r.find('input').exists())!

describe.each(tabs)('$tab', ({ tab, name, list, create, item, add, show, fillNew, created, edited, entity }) => {
  const open = async () => { const w = await setup(tab); await show(w); return w }
  const PUT = `PUT ${item}`
  const DELETE = `DELETE ${item}`

  async function edit(w: VueWrapper) {
    await click(rowOf(w, name), 'Editar')
    await editing(w).find('input').setValue('Editado')
  }

  it('lista los elementos', async () => {
    const w = await open()
    expect(rows(w)).toHaveLength(2)
    expect(rowOf(w, name)).toBeDefined()
  })

  it('crea y recarga la lista', async () => {
    server.on(create, reply({}, 201))
    const w = await open()
    await fillNew(w)
    const before = server.callsTo(list).length
    await click(w, add)
    expect(server.bodies(create)).toEqual([created])
    expect(server.callsTo(list)).toHaveLength(before + 1)
  })

  it.each([
    ['422', violations, 'Uno. Dos.'],
    ['409', reply({ detail: 'Ya existe.' }, 409), 'Ya existe.'],
    ['500', reply(null, 500), 'No se pudo crear.'],
  ])('crear: %s', async (_, r, message) => {
    server.on(create, r)
    const w = await open()
    await fillNew(w)
    await click(w, add)
    expect(pageText()).toContain(message)
  })

  it('mientras crea, bloquea el botón', async () => {
    const pending = server.hold(create)
    const w = await open()
    await fillNew(w)
    await click(w, add)
    expect(button(w, 'Guardando…').attributes('disabled')).toBeDefined()
    pending.resolve(reply(null, 500))
    await flushPromises()
  })

  it('edita en la propia fila', async () => {
    server.on(PUT, reply(entity({ name: 'Editado' })))
    const w = await open()
    await edit(w)
    await click(editing(w), 'Guardar')
    expect(server.bodies(PUT)).toEqual([edited])
    expect(rowOf(w, 'Editado')).toBeDefined()
    expect(rowOf(w, name)).toBeUndefined()
    expect(editing(w)).toBeUndefined()
  })

  it('cancelar la edición no guarda ni cambia nada', async () => {
    const w = await open()
    await edit(w)
    await click(editing(w), 'Cancelar')
    expect(rowOf(w, name)).toBeDefined()
    await click(rowOf(w, name), 'Editar')
    expect(editing(w).find('input').element.value).toBe(name)
  })

  it.each([['422', violations, 'Uno. Dos.'], ['500', reply(null, 500), 'No se pudo guardar.']])('editar: %s', async (_, r, message) => {
    server.on(PUT, r)
    const w = await open()
    await edit(w)
    await click(editing(w), 'Guardar')
    expect(editing(w).text()).toContain(message)
  })

  it('borra solo tras confirmar', async () => {
    server.on(DELETE, reply(null, 204))
    const confirm = vi.spyOn(window, 'confirm').mockReturnValue(false)
    const w = await open()
    await click(rowOf(w, name), 'Eliminar')
    expect(confirm.mock.calls[0][0]).toContain(name)
    expect(server.callsTo(DELETE)).toHaveLength(0)

    confirm.mockReturnValue(true)
    await click(rowOf(w, name), 'Eliminar')
    expect(server.callsTo(DELETE)).toHaveLength(1)
    expect(rows(w)).toHaveLength(1)
    expect(rowOf(w, name)).toBeUndefined()
  })

  it.each([
    ['409', reply({ detail: 'Tiene elementos asociados.' }, 409), 'Tiene elementos asociados.'],
    ['500', reply(null, 500), 'No se pudo eliminar.'],
  ])('borrar: %s conserva la fila', async (_, r, message) => {
    server.on(DELETE, r)
    vi.spyOn(window, 'confirm').mockReturnValue(true)
    const alert = vi.spyOn(window, 'alert').mockImplementation(() => {})
    const w = await open()
    await click(rowOf(w, name), 'Eliminar')
    expect(alert).toHaveBeenCalledWith(message)
    expect(rowOf(w, name)).toBeDefined()
  })
})

describe('listas vacías', () => {
  it('sin universidades', async () => {
    server.on('GET /api/universities', reply(collection([])))
    await setup()
    expect(pageText()).toContain('Sin universidades.')
  })

  it('grados: pide universidad y avisa si no tiene', async () => {
    server.on('GET /api/degrees', reply(collection([])))
    const w = await setup('Grados')
    expect(pageText()).toContain('Selecciona una universidad para ver sus grados.')
    await fill(w, 'Filtrar por universidad', 'u1')
    expect(server.callsTo('GET /api/degrees')[0].params).toEqual({ university: 'u1' })
    expect(pageText()).toContain('Sin grados para esta universidad.')
    await fill(w, 'Filtrar por universidad', '')
    expect(pageText()).toContain('Selecciona una universidad para ver sus grados.')
  })

  it('asignaturas: pide universidad y grado y avisa si no hay', async () => {
    server.on('GET /api/subjects', reply(collection([])))
    const w = await setup('Asignaturas')
    expect(field(w, 'Filtrar por grado').element.disabled).toBe(true)
    expect(pageText()).toContain('Selecciona universidad y grado para ver las asignaturas.')
    await fill(w, 'Filtrar por universidad', 'u1')
    await fill(w, 'Filtrar por grado', 'd1')
    expect(pageText()).toContain('Sin asignaturas para este grado.')
    await fill(w, 'Filtrar por universidad', '')
    expect(field(w, 'Filtrar por grado').element.value).toBe('')
    expect(options(field(w, 'Filtrar por grado'))).toEqual(['Todos'])
  })
})

describe('altas fuera de la lista visible', () => {
  it('crear un grado de otra universidad no recarga el filtro', async () => {
    server.on('POST /api/degrees', reply({}, 201))
    const w = await setup('Grados')
    await fill(w, 'Filtrar por universidad', 'u1')
    await fill(w, 'Universidad', 'u2')
    await fill(w, 'Nombre del grado', 'X')
    await click(w, 'Añadir grado')
    expect(server.callsTo('GET /api/degrees')).toHaveLength(1)
  })

  it('crear una asignatura de otro grado no recarga el filtro', async () => {
    server.on('POST /api/subjects', reply({}, 201))
    const w = await setup('Asignaturas')
    await fill(w, 'Universidad', 'u1')
    await fill(w, 'Filtrar por grado', 'd2')
    await fill(w, 'Grado', 'd1')
    await fill(w, 'Nombre', 'X')
    await click(w, 'Añadir asignatura')
    expect(server.callsTo('GET /api/subjects')).toHaveLength(1)
  })

  it('un grado de la universidad anterior no se puede usar', async () => {
    const w = await setup('Asignaturas')
    await fill(w, 'Universidad', 'u1')
    await fill(w, 'Grado', 'd1')
    await fill(w, 'Nombre', 'X')
    server.on('GET /api/degrees', reply(collection([])))
    await fill(w, 'Universidad', 'u2')
    await click(w, 'Añadir asignatura')
    expect(server.callsTo('POST /api/subjects')).toHaveLength(0)
  })
})

describe('profesores', () => {
  it('se cargan al abrir la pestaña, una sola vez', async () => {
    const w = await setup()
    expect(server.callsTo('GET /api/professors')).toHaveLength(0)
    await click(w, 'Profesores')
    await click(w, 'Grados')
    await click(w, 'Profesores')
    expect(server.callsTo('GET /api/professors')).toHaveLength(1)
  })

  it('filtra por nombre sin distinguir mayúsculas', async () => {
    const w = await setup('Profesores')
    const search = new DOMWrapper(w.find('input[placeholder="Buscar por nombre…"]').element as HTMLInputElement)
    await search.setValue('RUIZ')
    expect(rows(w)).toHaveLength(1)
    await search.setValue('zzz')
    expect(pageText()).toContain('Sin resultados.')
  })

  it.each(['pending', 'published', 'hidden', 'rejected'] as const)('muestra el estado %s y las reseñas', async (status) => {
    server.on('GET /api/professors', reply(collection([professor({ status, reviewCount: 42 })])))
    const w = await setup('Profesores')
    expect(rows(w)[0]).toContain(status)
    expect(rows(w)[0]).toContain('42')
  })
})
