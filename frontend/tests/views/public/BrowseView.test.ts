import { beforeEach, describe, expect, it } from 'vitest'
import { flushPromises, type VueWrapper } from '@vue/test-utils'
import BrowseView from '../../../src/views/public/BrowseView.vue'
import { collection, reply } from '../../support/server'
import { server } from '../../support/context'
import { degree, professor, professorSubject, subject, university } from '../../support/fixtures'
import { field, fill, link, mountView, options, pageText } from '../../support/mount'

const LINKS = 'GET /api/professor_subjects'
const EMPTY = 'No hay profesores registrados para esta asignatura aún.'

beforeEach(() => {
  server
    .on('GET /api/universities', reply(collection([university(), university({ id: 'u2', name: 'Otra' })])))
    .on('GET /api/degrees', reply(collection([degree()])))
    .on('GET /api/subjects', reply(collection([subject(), subject({ id: 's2', name: 'Álgebra', year: 0 })])))
    .on(LINKS, reply(collection([professorSubject()])))
    .on('GET /api/professors/p1', reply(professor()))
})

async function pickSubject(w: VueWrapper) {
  await fill(w, 'Universidad', 'u1')
  await fill(w, 'Grado', 'd1')
  await fill(w, 'Asignatura', 's1')
}

describe('selectores', () => {
  it('cada nivel se habilita al elegir el anterior y filtra por él', async () => {
    const { wrapper } = await mountView(BrowseView)
    const disabled = () => ['Universidad', 'Grado', 'Asignatura'].map((l) => field(wrapper, l).element.disabled)

    expect(options(field(wrapper, 'Universidad'))).toEqual(['Selecciona una universidad…', 'Universidad de Prueba', 'Otra'])
    expect(disabled()).toEqual([false, true, true])
    await fill(wrapper, 'Universidad', 'u1')
    expect(disabled()).toEqual([false, false, true])
    expect(options(field(wrapper, 'Grado'))).toEqual(['Selecciona un grado…', 'Informática'])
    await fill(wrapper, 'Grado', 'd1')
    expect(disabled()).toEqual([false, false, false])
    expect(options(field(wrapper, 'Asignatura'))).toEqual(['Selecciona una asignatura…', 'Cálculo (año 1)', 'Álgebra'])

    expect(server.callsTo('GET /api/degrees')[0].params).toEqual({ university: 'u1' })
    expect(server.callsTo('GET /api/subjects')[0].params).toEqual({ degree: 'd1' })
  })

  it('avisa si un nivel está vacío', async () => {
    server.on('GET /api/degrees', reply(collection([])))
    const { wrapper } = await mountView(BrowseView)
    await fill(wrapper, 'Universidad', 'u1')
    expect(pageText()).toContain('No hay grados registrados para esta universidad.')

    server.on('GET /api/degrees', reply(collection([degree()]))).on('GET /api/subjects', reply(collection([])))
    await fill(wrapper, 'Universidad', 'u2')
    await fill(wrapper, 'Grado', 'd1')
    expect(pageText()).toContain('No hay asignaturas registradas para este grado.')
  })

  it('mientras carga un nivel, lo bloquea', async () => {
    const pending = server.hold('GET /api/degrees')
    const { wrapper } = await mountView(BrowseView)
    await fill(wrapper, 'Universidad', 'u1')
    expect(field(wrapper, 'Grado').element.disabled).toBe(true)
    expect(options(field(wrapper, 'Grado'))).toEqual(['Cargando…'])
    pending.resolve(reply(collection([degree()])))
    await flushPromises()
    expect(field(wrapper, 'Grado').element.disabled).toBe(false)
  })

  it('cambiar de universidad reinicia lo que cuelga de ella', async () => {
    const { wrapper } = await mountView(BrowseView)
    await pickSubject(wrapper)
    await fill(wrapper, 'Universidad', 'u2')
    expect(field(wrapper, 'Grado').element.value).toBe('')
    expect(field(wrapper, 'Asignatura').element.disabled).toBe(true)
    expect(pageText()).not.toContain('Marta Ruiz')
  })

  it('volver a "Selecciona…" no consulta nada', async () => {
    const { wrapper } = await mountView(BrowseView)
    await pickSubject(wrapper)
    const before = server.calls.length
    await fill(wrapper, 'Asignatura', '')
    await fill(wrapper, 'Grado', '')
    await fill(wrapper, 'Universidad', '')
    expect(server.calls).toHaveLength(before)
  })
})

describe('profesores', () => {
  it('lista los de la asignatura con nota y número de reseñas', async () => {
    const { wrapper } = await mountView(BrowseView)
    await pickSubject(wrapper)
    expect(server.callsTo(LINKS)[0].params).toEqual({ subject: 's1' })
    const card = link(wrapper, /Marta Ruiz/)
    expect(card.attributes('href')).toBe('/professors/p1')
    expect(card.text()).toContain('7.5 / 10')
    expect(card.text()).toContain('2 reseñas')
  })

  it('no repite un profesor con varios vínculos', async () => {
    server.on(LINKS, reply(collection([professorSubject(), professorSubject({ id: 'ps2' })])))
    const { wrapper } = await mountView(BrowseView)
    await pickSubject(wrapper)
    expect(server.callsTo('GET /api/professors/p1')).toHaveLength(1)
  })

  it('omite los no publicados', async () => {
    server.on('GET /api/professors/p1', reply(professor({ status: 'pending' })))
    const { wrapper } = await mountView(BrowseView, { session: 'user' })
    await pickSubject(wrapper)
    expect(pageText()).toContain(EMPTY)
  })

  it('carga y vacío', async () => {
    const pending = server.hold(LINKS)
    const { wrapper } = await mountView(BrowseView)
    await pickSubject(wrapper)
    expect(pageText()).toContain('Cargando profesores…')
    pending.resolve(reply(collection([])))
    await flushPromises()
    expect(pageText()).not.toContain('Cargando profesores…')
    expect(pageText()).toContain(EMPTY)
  })

  // Para un anónimo la API responde 404 a la ficha de un profesor pendiente
  // (ProfessorVisibilityExtension).
  it('un profesor pendiente no oculta a los demás al anónimo', async () => {
    server
      .on(LINKS, reply(collection([professorSubject(), professorSubject({ id: 'ps2', professor: '/api/professors/p2' })])))
      .on('GET /api/professors/p2', reply(null, 404))
    const { wrapper } = await mountView(BrowseView)
    await pickSubject(wrapper)
    expect(pageText()).toContain('Marta Ruiz')
  })
})

describe('errores', () => {
  it('un fallo desbloquea el selector y se puede reintentar', async () => {
    server.sequence('GET /api/degrees', reply(null, 500), reply(collection([degree()])))
    const { wrapper } = await mountView(BrowseView)
    await fill(wrapper, 'Universidad', 'u1')
    await fill(wrapper, 'Universidad', 'u2')
    expect(options(field(wrapper, 'Grado'))).toContain('Informática')
  })

  it('si no cargan las universidades, lo dice', async () => {
    server.on('GET /api/universities', reply(null, 500))
    await mountView(BrowseView)
    expect(pageText()).toContain('No se pudieron cargar las universidades.')
  })

  it.each([
    ['los grados', 'GET /api/degrees', 'No hay grados registrados'],
    ['las asignaturas', 'GET /api/subjects', 'No hay asignaturas registradas'],
    ['los profesores', LINKS, EMPTY],
    ['los profesores', 'GET /api/professors/p1', EMPTY],
  ])('si no cargan %s (%s), lo dice y no parece una lista vacía', async (what, route, empty) => {
    server.on(route, reply(null, 500))
    const { wrapper } = await mountView(BrowseView)
    await pickSubject(wrapper)
    expect(pageText()).toContain(`No se pudieron cargar ${what}.`)
    expect(pageText()).not.toContain(empty)
  })

  it('los grados de la universidad anterior no pisan a los actuales', async () => {
    const slow = server.hold('GET /api/degrees')
    const { wrapper } = await mountView(BrowseView)
    await fill(wrapper, 'Universidad', 'u1')
    server.on('GET /api/degrees', reply(collection([degree({ id: 'd2', name: 'Derecho' })])))
    await fill(wrapper, 'Universidad', 'u2')
    slow.resolve(reply(collection([degree()])))
    await flushPromises()
    expect(options(field(wrapper, 'Grado'))).toContain('Derecho')
  })
})

it('los profesores de la asignatura anterior no pisan a los actuales', async () => {
  const slow = server.hold(LINKS)
  const { wrapper } = await mountView(BrowseView)
  await pickSubject(wrapper)
  server.on(LINKS, reply(collection([professorSubject({ professor: '/api/professors/p2' })])))
    .on('GET /api/professors/p2', reply(professor({ id: 'p2', fullName: 'Eva Sanz' })))
  await fill(wrapper, 'Asignatura', 's2')
  slow.resolve(reply(collection([professorSubject()])))
  await flushPromises()
  expect(pageText()).toContain('Eva Sanz')
  expect(pageText()).not.toContain('Marta Ruiz')
})

describe('invitación a contribuir', () => {
  it.each([
    ['anon', 'Inicia sesión para añadirlo', '/login?redirect=/contribute'],
    ['user', 'Añadir grado / asignatura / profesor', '/contribute'],
  ] as const)('%s', async (session, text, href) => {
    const { wrapper } = await mountView(BrowseView, { session })
    expect(link(wrapper, text).attributes('href')).toBe(href)
  })
})
