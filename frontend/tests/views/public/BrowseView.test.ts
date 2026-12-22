import { beforeEach, describe, expect, it } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import BrowseView from '../../../src/views/public/BrowseView.vue'
import { collection, networkError, reply } from '../../support/server'
import { server } from '../../support/context'
import { degree, professor, professorSubject, subject, university } from '../../support/fixtures'
import { click, field, link, mountView, page, pageText } from '../../support/mount'

const FULL = '/browse?universidad=u1&grado=d1&asignatura=s1'
beforeEach(() => {
  server.on('GET /api/universities', reply(collection([university()])))
    .on('GET /api/degrees', reply(collection([degree()])))
    .on('GET /api/subjects', reply(collection([subject(), subject({ id: 's2', name: 'Prácticas', year: 7 })])))
    .on('GET /api/professor_subjects', reply(collection([professorSubject(), professorSubject({ professor: '/api/professors/p2' }), professorSubject()])))
    .on('GET /api/professors', reply(collection([professor(), professor({ id: 'p9', fullName: 'Pendiente', status: 'pending' })])))
    .on('GET /api/professors/p1', reply(professor()))
    .on('GET /api/professors/p2', reply(professor({ id: 'p2', fullName: 'Ana Gil' })))
})
const rows = () => page().findAll('a[href^="/professors/"]').map((a) => a.text())

it('sin filtros, las universidades', async () => {
  await mountView(BrowseView, { path: '/browse' })
  expect(page().find('h1').text()).toBe('Explorar')
  expect(page().findAll('a[href="/browse?universidad=u1"]')).toHaveLength(1)
  expect(server.callsTo('GET /api/degrees')).toHaveLength(0)
})

it('un enlace compartido abre directamente la asignatura', async () => {
  await mountView(BrowseView, { path: FULL })
  expect(page().find('h1').text()).toBe('Cálculo')
  expect(document.title).toBe('Cálculo · DocentRate')
  expect(rows().map((r) => r.replace(/\d.*/, ''))).toEqual(['Ana Gil', 'Marta Ruiz'])
  expect(server.callsTo('GET /api/professors/p1')).toHaveLength(1)
})

it('elegir filtros cambia la dirección, y subir de nivel limpia los de abajo', async () => {
  const { router } = await mountView(BrowseView, { path: '/browse' })
  const at = () => router.currentRoute.value.fullPath
  await field(page(), 'Universidad').setValue('u1')
  await flushPromises()
  expect(at()).toBe('/browse?universidad=u1')
  expect(rows()).toHaveLength(1)
  await field(page(), 'Grado').setValue('d1')
  await flushPromises()
  expect(rows()).toHaveLength(0)
  expect(page().findAll('h2').map((h) => h.text())).toEqual(['Primer curso', 'Curso 7'])
  await field(page(), 'Asignatura').setValue('s1')
  await flushPromises()
  expect(at()).toBe(FULL)
  await field(page(), 'Universidad').setValue('')
  await flushPromises()
  expect(at()).toBe('/browse')
})

it('una ficha que no es pública se omite; otro fallo no se esconde', async () => {
  server.on('GET /api/professors/p2', reply(null, 404))
  const { router } = await mountView(BrowseView, { path: FULL })
  expect(rows()).toHaveLength(1)
  server.on('GET /api/professors/p2', reply(null, 500))
  await router.push('/browse?universidad=u1&grado=d1')
  await router.push(FULL)
  await flushPromises()
  expect(pageText()).toContain('No se han podido cargar los docentes.')
  server.on('GET /api/professors/p2', reply(null, 404))
  await click(page(), 'Volver a intentarlo')
  expect(rows()).toHaveLength(1)
})

describe.each([
  ['universidades', 'GET /api/universities', '/browse'], ['grados', 'GET /api/degrees', '/browse?universidad=u1'],
  ['asignaturas', 'GET /api/subjects', '/browse?universidad=u1&grado=d1'],
])('si fallan %s', (what, route, path) => {
  it('se dice y se reintenta', async () => {
    server.on(route, networkError())
    await mountView(BrowseView, { path })
    expect(pageText()).toMatch(new RegExp(`No se han podido cargar l[ao]s ${what}`))
    server.on(route, reply(collection([])))
    await click(page(), 'Volver a intentarlo')
    expect(page().find('[role=alert]').exists()).toBe(false)
  })
})

it('vacíos: ni docentes ni asignaturas', async () => {
  server.on('GET /api/professors', reply(collection([]))).on('GET /api/subjects', reply(collection([])))
  const { router } = await mountView(BrowseView, { path: '/browse?universidad=u1' })
  expect(pageText()).toContain('Aún no hay ninguno.')
  await router.push('/browse?universidad=u1&grado=d1')
  await flushPromises()
  expect(pageText()).toContain('Este grado aún no tiene asignaturas.')
  expect(link(page(), 'Propón que lo añadamos').attributes('href')).toBe('/contribute')
})
