import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, type VueWrapper } from '@vue/test-utils'
import ContributeView from '../../../src/views/user/ContributeView.vue'
import { collection, deferred, networkError, reply } from '../../support/server'
import { server } from '../../support/context'
import { degree, professor, professorSubject, searchResult, subject, university } from '../../support/fixtures'
import { button, buttons, click, field, fill, mountView, options, pageText } from '../../support/mount'

const SEARCH = 'GET /api/professors/search'
const CREATE = 'POST /api/professors'
const LINK = 'POST /api/professor_subjects'
const violations = reply({ detail: 'x', violations: [{ message: 'Uno.' }, { message: 'Dos.' }] }, 422)

beforeEach(() => {
  vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] })
  server
    .on('GET /api/universities', reply(collection([university(), university({ '@id': '/api/universities/u2', id: 'u2', acronym: 'OTR', name: 'Otra' })])))
    .on('GET /api/degrees', reply(collection([degree()])))
    .on('GET /api/subjects', reply(collection([subject()])))
    .on(SEARCH, reply(collection([searchResult()])))
    .on(CREATE, reply(professor({ '@id': '/api/professors/p9', id: 'p9', fullName: 'Eva Sanz', status: 'pending' }), 201))
    .on(LINK, reply(professorSubject(), 201))
})

async function setup(tab?: string) {
  const { wrapper } = await mountView(ContributeView, { path: '/contribute', session: 'user' })
  if (tab) await click(wrapper, tab)
  return wrapper
}

async function search(w: VueWrapper, label: string, text: string) {
  await fill(w, label, text)
  vi.advanceTimersByTime(250)
  await flushPromises()
}

async function pickSubject(w: VueWrapper) {
  await fill(w, 'Universidad', 'u1')
  await fill(w, 'Grado', 'd1')
  await fill(w, 'Asignatura', 's1')
}

it('las pestañas muestran un formulario cada una', async () => {
  const wrapper = await setup()
  for (const [tab, title] of [
    ['Crear profesor', 'Añadir un profesor a una asignatura'], ['Asignatura → Profesor', 'Vincular una asignatura con un profesor'],
    ['Nueva asignatura', 'Añadir una asignatura'], ['Nuevo grado', 'Añadir un grado'],
  ]) {
    await click(wrapper, tab)
    expect(wrapper.findAll('h2').map((h) => h.text())).toEqual([title])
  }
})

describe('nuevo grado', () => {
  const POST = 'POST /api/degrees'

  async function ready() {
    const w = await setup('Nuevo grado')
    await fill(w, 'Universidad', 'u1')
    await fill(w, 'Nombre del grado', 'Física')
    return w
  }

  it('pide universidad antes que nombre', async () => {
    const w = await setup('Nuevo grado')
    expect(options(field(w, 'Universidad'))).toEqual(['Selecciona…', 'UDP — Universidad de Prueba', 'OTR — Otra'])
    expect(field(w, 'Nombre del grado').element.disabled).toBe(true)
    expect(button(w, 'Añadir grado').attributes('disabled')).toBeDefined()
  })

  it('lo crea y vacía el formulario', async () => {
    server.on(POST, reply(degree({ name: 'Física' }), 201))
    const w = await ready()
    await click(w, 'Añadir grado')
    expect(server.bodies(POST)).toEqual([{ name: 'Física', university: '/api/universities/u1' }])
    expect(pageText()).toContain('Grado "Física" añadido correctamente.')
    expect(field(w, 'Universidad').element.value).toBe('')
    expect(field(w, 'Nombre del grado').element.value).toBe('')
  })

  it.each([
    ['422', violations, 'Uno. Dos.'],
    ['409', reply({ detail: 'Ya existe.' }, 409), 'Ya existe.'],
    ['red caída', networkError(), 'No se pudo crear el grado.'],
  ])('%s', async (_, r, message) => {
    server.on(POST, r)
    const w = await ready()
    await click(w, 'Añadir grado')
    expect(pageText()).toContain(message)
    expect(field(w, 'Nombre del grado').element.value).toBe('Física')
  })

  it('mientras guarda, bloquea el botón', async () => {
    const pending = server.hold(POST)
    const w = await ready()
    await click(w, 'Añadir grado')
    expect(button(w, 'Guardando…').attributes('disabled')).toBeDefined()
    pending.resolve(reply(degree(), 201))
    await flushPromises()
  })
})

describe('nueva asignatura', () => {
  const POST = 'POST /api/subjects'

  async function ready() {
    const w = await setup('Nueva asignatura')
    await fill(w, 'Universidad', 'u1')
    await fill(w, 'Grado', 'd1')
    await fill(w, 'Nombre de la asignatura', 'Óptica')
    await fill(w, 'Año del grado', 3)
    return w
  }

  it('la crea con el año como número y conserva el grado para seguir', async () => {
    server.on(POST, reply(subject({ name: 'Óptica' }), 201))
    const w = await ready()
    await click(w, 'Añadir asignatura')
    expect(server.bodies(POST)).toEqual([{ name: 'Óptica', year: 3, degree: '/api/degrees/d1' }])
    expect(pageText()).toContain('Asignatura "Óptica" añadida correctamente.')
    expect(field(w, 'Grado').element.value).toBe('d1')
    expect(field(w, 'Año del grado').element.value).toBe('1')
  })

  it('cambiar de universidad obliga a elegir grado otra vez', async () => {
    const w = await ready()
    await fill(w, 'Universidad', 'u2')
    expect(field(w, 'Grado').element.value).toBe('')
    expect(button(w, 'Añadir asignatura').attributes('disabled')).toBeDefined()
    await fill(w, 'Universidad', '')
    expect(field(w, 'Grado').element.disabled).toBe(true)
  })

  it.each([
    ['422', violations, 'Uno. Dos.'],
    ['409', reply({ detail: 'Ya existe.' }, 409), 'Ya existe.'],
    ['500', reply(null, 500), 'No se pudo crear la asignatura.'],
  ])('%s', async (_, r, message) => {
    server.on(POST, r)
    const w = await ready()
    await click(w, 'Añadir asignatura')
    expect(pageText()).toContain(message)
  })
})

// Los dos flujos comparten búsqueda; cambian el orden y los textos.
const flows = [
  {
    flow: 'crear profesor', tab: 'Crear profesor', label: 'Nombre del profesor',
    open: async () => setup('Crear profesor'), finish: pickSubject,
    submitExisting: 'Añadir a asignatura', submitNew: 'Crear y añadir a asignatura',
    okExisting: '"Marta Ruiz" añadido a "Cálculo".',
    okNew: 'Profesor "Eva Sanz" creado y añadido a "Cálculo". Será revisado por un moderador.',
  },
  {
    flow: 'asignatura → profesor', tab: 'Asignatura → Profesor', label: 'Profesor a vincular',
    open: async () => { const w = await setup('Asignatura → Profesor'); await pickSubject(w); return w },
    finish: async () => {},
    submitExisting: 'Vincular', submitNew: 'Crear y vincular',
    okExisting: '"Marta Ruiz" vinculado a "Cálculo".',
    okNew: 'Profesor "Eva Sanz" creado y vinculado a "Cálculo".',
  },
]

describe.each(flows)('$flow', ({ label, open, finish, submitExisting, submitNew, okExisting, okNew }) => {
  const NEW = /^\+ Crear "/

  it('espera a que se deje de escribir y busca una vez', async () => {
    const w = await open()
    await fill(w, label, 'mar')
    vi.advanceTimersByTime(249)
    await fill(w, label, ' marta ')
    vi.advanceTimersByTime(249)
    expect(server.callsTo(SEARCH)).toHaveLength(0)
    vi.advanceTimersByTime(1)
    await flushPromises()
    expect(server.callsTo(SEARCH).map((c) => c.params)).toEqual([{ name: 'marta' }])
  })

  it('no busca con el campo vacío o en blanco', async () => {
    const w = await open()
    await search(w, label, 'marta')
    await search(w, label, '')
    await search(w, label, '  ')
    expect(server.callsTo(SEARCH)).toHaveLength(1)
    expect(pageText()).not.toContain('Marta Ruiz')
  })

  it('indica que está buscando', async () => {
    const pending = server.hold(SEARCH)
    const w = await open()
    await search(w, label, 'marta')
    expect(pageText()).toContain('Buscando…')
    pending.resolve(reply(collection([])))
    await flushPromises()
    expect(pageText()).not.toContain('Buscando…')
    expect(pageText()).toContain('No encontramos a nadie con ese nombre.')
  })

  it('añade un profesor existente sin crearlo', async () => {
    const w = await open()
    await search(w, label, 'marta')
    expect(button(w, /Marta Ruiz/).text()).toContain('Da: Cálculo')
    await click(w, /Marta Ruiz/)
    await finish(w)
    await click(w, submitExisting)

    expect(server.bodies(LINK)).toEqual([{ professor: '/api/professors/p1', subject: '/api/subjects/s1' }])
    expect(server.callsTo(CREATE)).toHaveLength(0)
    expect(pageText()).toContain(okExisting)
    expect(buttons(w, submitExisting)).toHaveLength(0)
  })

  it('crea uno nuevo y lo vincula con la IRI recibida', async () => {
    const w = await open()
    await search(w, label, ' Eva Sanz ')
    await click(w, NEW)
    await finish(w)
    await click(w, submitNew)

    expect(server.bodies(CREATE)).toEqual([{ fullName: 'Eva Sanz' }])
    expect(server.bodies(LINK)).toEqual([{ professor: '/api/professors/p9', subject: '/api/subjects/s1' }])
    expect(pageText()).toContain(okNew)
  })

  it('un pendiente se muestra pero no se elige, ni se duplica con el mismo nombre', async () => {
    server.on(SEARCH, reply(collection([searchResult({ fullName: 'Eva Sanz', status: 'pending' })])))
    const w = await open()
    await search(w, label, 'eva sanz')
    expect(pageText()).toContain('Pendiente de revisión')
    expect(buttons(w, /Eva Sanz/)).toHaveLength(0)
    expect(buttons(w, NEW)).toHaveLength(0)

    await search(w, label, 'eva san')
    expect(buttons(w, NEW)).toHaveLength(1)
  })

  it('un resultado sin asignaturas lo dice', async () => {
    server.on(SEARCH, reply(collection([searchResult({ subjectNames: [], universityAcronyms: [] })])))
    const w = await open()
    await search(w, label, 'marta')
    expect(button(w, /Marta Ruiz/).text()).toContain('Sin asignaturas registradas')
  })

  it('volver a pulsar deshace la elección', async () => {
    const w = await open()
    await search(w, label, 'marta')
    for (const [choice, submit] of [[/^Marta Ruiz/, submitExisting], [NEW, submitNew]] as const) {
      await click(w, choice)
      expect(buttons(w, submit)).toHaveLength(1)
      await click(w, choice)
      expect(buttons(w, submit)).toHaveLength(0)
    }
  })

  it('cambiar el nombre descarta la elección', async () => {
    const w = await open()
    await search(w, label, 'marta')
    await click(w, /^Marta Ruiz/)
    await fill(w, label, 'martina')
    expect(buttons(w, submitExisting)).toHaveLength(0)
  })

  it('mientras guarda, bloquea el botón', async () => {
    const pending = server.hold(LINK)
    const w = await open()
    await search(w, label, 'marta')
    await click(w, /^Marta Ruiz/)
    await finish(w)
    await click(w, submitExisting)
    expect(button(w, 'Guardando…').attributes('disabled')).toBeDefined()
    pending.resolve(reply(professorSubject(), 201))
    await flushPromises()
  })

  it('un error de búsqueda no la deja bloqueada', async () => {
    server.sequence(SEARCH, reply(null, 500), reply(collection([searchResult()])))
    const w = await open()
    await search(w, label, 'mart')
    expect(pageText()).not.toContain('Buscando…')
    await search(w, label, 'marta')
    expect(pageText()).toContain('Marta Ruiz')
  })

  it('un error de búsqueda no se presenta como "no encontrado"', async () => {
    server.on(SEARCH, reply(null, 500))
    const w = await open()
    await search(w, label, 'marta')
    expect(pageText()).not.toContain('No encontramos a nadie')
    expect(buttons(w, NEW)).toHaveLength(0)
    expect(pageText()).toContain('No se pudo buscar.')
  })

  it('una respuesta atrasada no pisa a la búsqueda actual', async () => {
    const slow = deferred()
    server.on(SEARCH, ({ params }) => (params.name === 'ma' ? slow.promise : reply(collection([searchResult()]))))
    const w = await open()
    await search(w, label, 'ma')
    await search(w, label, 'marta')
    slow.resolve(reply(collection([searchResult({ id: 'p2', fullName: 'Manuel Gil' })])))
    await flushPromises()
    expect(pageText()).not.toContain('Manuel Gil')
  })

  it('reintentar tras fallar el vínculo no duplica el profesor', async () => {
    server.sequence(LINK, reply(null, 500), reply(professorSubject(), 201))
    const w = await open()
    await search(w, label, 'Eva Sanz')
    await click(w, NEW)
    await finish(w)
    await click(w, submitNew)
    expect(pageText()).toContain('La ficha está creada, pero falta añadirle la asignatura.')
    await click(w, submitNew)
    expect(server.callsTo(LINK)).toHaveLength(2)
    expect(server.bodies(LINK)[1]).toEqual({ professor: '/api/professors/p9', subject: '/api/subjects/s1' })
    expect(server.callsTo(CREATE)).toHaveLength(1)
    expect(pageText()).toContain(okNew)
  })

  it('la ficha a medias se retoma aunque la búsqueda ya la dé por pendiente', async () => {
    server.sequence(LINK, reply(null, 500), reply(professorSubject(), 201))
    const w = await open()
    await search(w, label, 'Eva Sanz')
    await click(w, NEW)
    await finish(w)
    await click(w, submitNew)

    server.on(SEARCH, reply(collection([searchResult({ id: 'p9', fullName: 'Eva Sanz', status: 'pending' })])))
    await search(w, label, 'Eva')
    await search(w, label, 'Eva Sanz')
    await click(w, NEW)
    await click(w, submitNew)
    expect(server.callsTo(CREATE)).toHaveLength(1)
    expect(pageText()).toContain(okNew)
  })

  it('otro nombre sí crea otra ficha', async () => {
    server.on(LINK, reply(null, 500))
    const w = await open()
    for (const name of ['Eva Sanz', 'Luis Gil']) {
      await search(w, label, name)
      await click(w, NEW)
      await finish(w)
      await click(w, submitNew)
    }
    expect(server.bodies(CREATE)).toEqual([{ fullName: 'Eva Sanz' }, { fullName: 'Luis Gil' }])
  })
})

describe('errores al vincular', () => {
  async function submitProfessor() {
    const w = await setup()
    await search(w, 'Nombre del profesor', 'marta')
    await click(w, /^Marta Ruiz/)
    await pickSubject(w)
    await click(w, 'Añadir a asignatura')
  }

  it.each([
    ['422', violations, 'Uno. Dos.'],
    ['409', reply({ detail: 'Ya vinculado.' }, 409), 'Ya vinculado.'],
    ['500', reply(null, 500), 'No se pudo completar la operación.'],
  ])('desde el profesor: %s', async (_, r, message) => {
    server.on(LINK, r)
    await submitProfessor()
    expect(pageText()).toContain(message)
  })

  it('desde la asignatura: mensaje genérico', async () => {
    server.on(LINK, reply({ detail: 'x' }, 409))
    const w = await setup('Asignatura → Profesor')
    await pickSubject(w)
    await search(w, 'Profesor a vincular', 'marta')
    await click(w, /^Marta Ruiz/)
    await click(w, 'Vincular')
    expect(pageText()).toContain('No se pudo vincular. Puede que ya exista esa combinación.')
  })
})

describe('selectores encadenados', () => {
  it.each(['Crear profesor', 'Asignatura → Profesor'])('%s: deshacer un nivel vacía los siguientes', async (tab) => {
    const w = await setup(tab)
    if (tab === 'Crear profesor') {
      await search(w, 'Nombre del profesor', 'marta')
      await click(w, /^Marta Ruiz/)
    }
    await pickSubject(w)
    await fill(w, 'Grado', '')
    expect(field(w, 'Asignatura').element.value).toBe('')
    expect(field(w, 'Asignatura').element.disabled).toBe(true)
    await fill(w, 'Universidad', '')
    expect(field(w, 'Grado').element.disabled).toBe(true)
    expect(options(field(w, 'Grado'))).toEqual(['Selecciona…'])
  })
})
