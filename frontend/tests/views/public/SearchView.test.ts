import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, type VueWrapper } from '@vue/test-utils'
import SearchView from '../../../src/views/public/SearchView.vue'
import { collection, deferred, reply } from '../../support/server'
import { server } from '../../support/context'
import { searchResult } from '../../support/fixtures'
import { link, mountView, pageText } from '../../support/mount'

const SEARCH = 'GET /api/professors/search'
const NOT_FOUND = 'en nuestra base de datos'

beforeEach(() => { vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] }) })

async function type(wrapper: VueWrapper, text: string) {
  await wrapper.find('input[type="search"]').setValue(text)
  vi.advanceTimersByTime(250)
  await flushPromises()
}

describe('SearchView', () => {
  it('sin texto no busca; invita a registrarse solo al anónimo', async () => {
    const { wrapper } = await mountView(SearchView)
    expect(server.calls).toHaveLength(0)
    expect(link(wrapper, 'Crear cuenta').attributes('href')).toBe('/register')
    wrapper.unmount()

    await mountView(SearchView, { session: 'user' })
    expect(pageText()).not.toContain('Crear cuenta')
  })

  it('muestra los resultados y enlaza a la ficha', async () => {
    server.on(SEARCH, reply(collection([
      searchResult({ universityAcronyms: ['UDP', 'UPM'], subjectNames: ['Cálculo', 'Álgebra'] }),
      searchResult({ id: 'p2', fullName: 'Marta Rey', universityAcronyms: [], subjectNames: [] }),
    ])))
    const { wrapper } = await mountView(SearchView)
    await type(wrapper, '  marta ')

    expect(server.calls.map((c) => c.params)).toEqual([{ name: 'marta' }])
    const found = link(wrapper, /Marta Ruiz/)
    expect(found.attributes('href')).toBe('/professors/p1')
    expect(found.text()).toContain('UDP · UPM')
    expect(found.text()).toContain('Cálculo · Álgebra')
    expect(link(wrapper, 'Marta Rey').attributes('href')).toBe('/professors/p2')
  })

  it.each(['pending', 'hidden', 'rejected'] as const)('no enseña profesores en estado %s', async (status) => {
    server.on(SEARCH, reply(collection([searchResult({ status })])))
    const { wrapper } = await mountView(SearchView)
    await type(wrapper, 'marta')
    expect(pageText()).not.toContain('Marta Ruiz')
    expect(pageText()).toContain(NOT_FOUND)
  })

  it('indica que está buscando', async () => {
    const pending = server.hold(SEARCH)
    const { wrapper } = await mountView(SearchView)
    await type(wrapper, 'marta')
    expect(pageText()).toContain('Buscando…')
    expect(pageText()).not.toContain(NOT_FOUND)
    pending.resolve(reply(collection([searchResult()])))
    await flushPromises()
    expect(pageText()).not.toContain('Buscando…')
  })

  it('sin resultados, el anónimo pasa por login y el usuario va a contribuir', async () => {
    server.on(SEARCH, reply(collection([])))
    const anon = await mountView(SearchView)
    await type(anon.wrapper, 'nadie')
    expect(pageText()).toContain('No encontramos a nadie en nuestra base de datos.')
    expect(link(anon.wrapper, 'Inicia sesión para añadirlo').attributes('href')).toBe('/login?redirect=/contribute')
    anon.wrapper.unmount()

    const user = await mountView(SearchView, { session: 'user' })
    await type(user.wrapper, 'nadie')
    expect(link(user.wrapper, 'Añadir profesor').attributes('href')).toBe('/contribute')
  })

  it('borrar el texto quita los resultados sin buscar', async () => {
    server.on(SEARCH, reply(collection([searchResult()])))
    const { wrapper } = await mountView(SearchView)
    await type(wrapper, 'marta')
    await type(wrapper, '')
    expect(pageText()).not.toContain('Marta Ruiz')
    expect(server.calls).toHaveLength(1)
  })

  it('tras un error deja de cargar y la siguiente búsqueda funciona', async () => {
    server.sequence(SEARCH, reply(null, 500), reply(collection([searchResult()])))
    const { wrapper } = await mountView(SearchView)
    await type(wrapper, 'mart')
    expect(pageText()).not.toContain('Buscando…')
    await type(wrapper, 'marta')
    expect(pageText()).toContain('Marta Ruiz')
  })

  it('un error de la API no se presenta como "no encontrado"', async () => {
    server.on(SEARCH, reply(null, 500))
    const { wrapper } = await mountView(SearchView)
    await type(wrapper, 'marta')
    expect(pageText()).not.toContain(NOT_FOUND)
    expect(pageText()).toContain('No se pudo buscar.')
    await type(wrapper, '')
    expect(pageText()).not.toContain('No se pudo buscar.')
  })

  it('teclear seguido hace una sola petición, 250 ms después de parar', async () => {
    server.on(SEARCH, reply(collection([searchResult()])))
    const { wrapper } = await mountView(SearchView)
    const input = wrapper.find('input[type="search"]')
    for (const text of ['m', 'ma', 'mar']) {
      await input.setValue(text)
      vi.advanceTimersByTime(249)
    }
    expect(server.calls).toHaveLength(0)
    expect(pageText()).toContain('Buscando…')
    vi.advanceTimersByTime(1)
    await flushPromises()
    expect(server.calls.map((c) => c.params)).toEqual([{ name: 'mar' }])
  })

  it('salir antes de que venza la espera cancela la búsqueda', async () => {
    const { wrapper } = await mountView(SearchView)
    await wrapper.find('input[type="search"]').setValue('marta')
    wrapper.unmount()
    vi.runAllTimers()
    expect(server.calls).toHaveLength(0)
  })

  it('una respuesta atrasada no pisa a la búsqueda actual', async () => {
    const slow = deferred()
    server.on(SEARCH, ({ params }) => (params.name === 'ma'
      ? slow.promise
      : reply(collection([searchResult({ fullName: 'Marta Ruiz' })]))))
    const { wrapper } = await mountView(SearchView)
    await type(wrapper, 'ma')
    await type(wrapper, 'marta')
    slow.resolve(reply(collection([searchResult({ id: 'p9', fullName: 'Manuel Gil' })])))
    await flushPromises()
    expect(pageText()).toContain('Marta Ruiz')
    expect(pageText()).not.toContain('Manuel Gil')
  })
})
