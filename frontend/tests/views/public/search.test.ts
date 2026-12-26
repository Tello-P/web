import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import HomeView from '../../../src/views/public/HomeView.vue'
import SearchView from '../../../src/views/public/SearchView.vue'
import NotFoundView from '../../../src/views/public/NotFoundView.vue'
import ForbiddenView from '../../../src/views/public/ForbiddenView.vue'
import { collection, networkError, reply } from '../../support/server'
import { server } from '../../support/context'
import { searchResult, university } from '../../support/fixtures'
import { button, buttons, click, link, mountView, page, pageText } from '../../support/mount'

const UNIS = 'GET /api/universities'
const SEARCH = 'GET /api/professors/search'
const unis = (n: number) => reply(collection(Array.from({ length: n }, (_, i) => university({ id: `u${i}`, name: `Universidad ${i}`, acronym: `U${i}` }))))

beforeEach(() => {
  vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] })
  server.on(UNIS, reply(collection([university(), university({ id: 'u2', name: 'Universidad de Málaga', acronym: 'UMA' })])))
    .on(SEARCH, reply(collection([searchResult(), searchResult({ id: 'p2', fullName: 'Marta Oculta', status: 'pending' })])))
})
async function type(text: string) {
  await page().find('[role=combobox]').setValue(text)
  await vi.advanceTimersByTimeAsync(300)
  await flushPromises()
}
const hits = () => page().findAll('[role=option]').map((o) => o.text())

describe('buscador', () => {
  it('la etiqueta dice lo que se puede buscar', async () => {
    await mountView(HomeView)
    expect(page().find('form[role=search] label').text()).toBe('Docente, asignatura o universidad')
  })

  it('docentes publicados y universidades, sin notas; elegir navega', async () => {
    const { router } = await mountView(HomeView)
    await type('ma')
    expect(hits()).toEqual(['Marta RuizUDP: Cálculo', 'Universidad de MálagaUMA'])
    await page().findAll('[role=option]')[1].trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.fullPath).toBe('/browse?universidad=u2')
  })

  it('si coincide la asignatura y no el nombre, dice cuál', async () => {
    server.on(SEARCH, reply(collection([searchResult({ subjectNames: ['Álgebra', 'Cálculo I', 'Cálculo II'] }), searchResult({ id: 'p3', fullName: 'Ana Calculón' }), searchResult({ id: 'p4', fullName: 'Luz Gil', universityAcronyms: [] })])))
    await mountView(HomeView)
    await type('calculo')
    expect(server.callsTo(SEARCH)[0].params).toEqual({ q: 'calculo' })
    expect(hits()).toEqual(['Marta RuizImparte Cálculo I y Cálculo II (UDP)', 'Ana CalculónUDP: Cálculo', 'Luz GilImparte Cálculo'])
  })

  it('por siglas, y sin tildes', async () => {
    await mountView(NotFoundView)
    server.on(SEARCH, reply(collection([])))
    await type('uma')
    expect(hits()).toEqual(['Universidad de MálagaUMA'])
    await type('malaga')
    expect(hits()).toEqual(['Universidad de MálagaUMA'])
  })

  it('enviar lleva a la página de resultados', async () => {
    const { router } = await mountView(HomeView)
    await type('ruiz')
    await page().find('form[role=search]').trigger('submit')
    await flushPromises()
    expect(router.currentRoute.value.fullPath).toBe('/buscar?q=ruiz')
  })

  it('si falla lo dice, y lo de las universidades no lo impide', async () => {
    server.on(UNIS, networkError()).on(SEARCH, networkError())
    await mountView(NotFoundView)
    await type('ruiz')
    expect(pageText()).toContain('No se ha podido buscar.')
  })
})

describe('portada', () => {
  it('enseña unas pocas universidades y enlaza al resto', async () => {
    server.on(UNIS, unis(9))
    await mountView(HomeView)
    expect(page().findAll('section a[href^="/browse?universidad="]')).toHaveLength(6)
    expect(link(page(), 'Ver las 9 universidades').attributes('href')).toBe('/browse')
  })

  it('si no cargan, se puede reintentar', async () => {
    server.on(UNIS, networkError())
    await mountView(HomeView)
    server.on(UNIS, unis(1))
    await click(page(), 'Volver a intentarlo')
    expect(pageText()).toContain('Universidad 0')
  })

  it('la prueba: con pocas reseñas avisa, y se puede repetir', async () => {
    await mountView(HomeView)
    const figure = () => page().find('figure').text()
    expect(figure()).toContain('7,0')
    expect(pageText()).toContain('Solo hay')
    for (let i = 1; i < 5; i++) await click(page(), 'Añadir una reseña')
    expect(figure()).toContain('6,8')
    expect(pageText()).not.toContain('Solo hay')
    for (let i = 5; i < 20; i++) await click(page(), 'Añadir una reseña')
    expect((button(page(), 'Añadir una reseña').element as HTMLButtonElement).disabled).toBe(true)
    await click(page(), 'Volver a empezar')
    expect(figure()).toContain('7,0')
    expect(buttons(page(), 'Volver a empezar')).toHaveLength(0)
  })
})

describe('resultados', () => {
  it('lista por la dirección, sin notas', async () => {
    const full = Array.from({ length: 20 }, (_, i) => searchResult({ id: `p${i}`, subjectNames: ['A', 'B', 'C', 'D'], rating: i ? { average: 7.5, reviewCount: 12 } : null }))
    server.on(SEARCH, reply(collection(full)))
    await mountView(SearchView, { path: '/buscar?q=ruiz' })
    expect(page().find('h1').text()).toBe('Resultados de «ruiz»')
    expect(document.title).toBe('«ruiz» · DocentRate')
    expect(pageText()).toContain('UDP: A, B, C…')
    expect(pageText()).toContain('Aún sin reseñas')
    expect(pageText()).toContain('12\u00a0reseñas'.replace('\u00a0', ' '))
    expect(pageText()).not.toContain('7,5')
    expect(pageText()).toContain('los veinte más parecidos')
  })

  it('sin resultados, qué hacer; con fallo, reintentar; sin texto, solo el buscador', async () => {
    server.on(SEARCH, reply(collection([])))
    const { router } = await mountView(SearchView, { path: '/buscar?q=zz' })
    expect(pageText()).toContain('No hay ningún docente que coincida.')
    server.on(SEARCH, networkError())
    await router.push('/buscar?q=yy')
    await flushPromises()
    await click(page(), 'Volver a intentarlo')
    expect(server.callsTo(SEARCH)).toHaveLength(3)
    await router.push('/buscar')
    await flushPromises()
    expect(page().find('h1').text()).toBe('Buscar')
    expect(server.callsTo(SEARCH)).toHaveLength(3)
  })
})

it('acceso denegado explica qué hacer', async () => {
  await mountView(ForbiddenView)
  expect(link(page(), 'Volver a la portada').attributes('href')).toBe('/')
})
