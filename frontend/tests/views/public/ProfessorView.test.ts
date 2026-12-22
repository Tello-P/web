import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import ProfessorView from '../../../src/views/public/ProfessorView.vue'
import { collection, networkError, reply } from '../../support/server'
import { server } from '../../support/context'
import { ownReview, professor, professorSubject, subject } from '../../support/fixtures'
import { button, buttons, click, field, link, mountView, page, pageText } from '../../support/mount'
import { publicReview, reviewPage, servePair, summary } from '../../support/professor'
import type { Session } from '../../support/session'

const REVIEWS = 'GET /api/reviews'
const NOTICE = 'Alguien ha denunciado este contenido. Puede contener errores.'

beforeEach(() => {
  servePair()
  server.on(REVIEWS, reviewPage([publicReview(), publicReview({ publicId: 'pub2', likeCount: 0 })], 12))
})

async function open(path = '/professors/p1', session: Session = 'anon') {
  const view = await mountView(ProfessorView, { path, session, props: { id: 'p1' } })
  await flushPromises()
  return { ...view, panel: () => view.wrapper.find('[role=tabpanel][data-state=active]') }
}

describe('ficha pública', () => {
  it('enseña la asignatura con más reseñas y pide solo las suyas', async () => {
    const { panel } = await open()
    expect(page().find('h1').text()).toBe('Marta Ruiz')
    expect(document.title).toBe('Marta Ruiz · DocentRate')
    expect(panel().find('h2').text()).toBe('Cálculo')
    expect(server.callsTo(REVIEWS).map((c) => c.params)).toEqual([{ professorSubject: 'ps1', page: 1, itemsPerPage: 10 }])
  })

  it('la asignatura abierta va en la dirección, y también se puede llegar con ella', async () => {
    const { wrapper, router, panel } = await open('/professors/p1?asignatura=ps3')
    expect(panel().find('h2').text()).toBe('Física')
    expect(server.callsTo(REVIEWS)).toHaveLength(0)
    await wrapper.findAll('[role=tab]')[1].trigger('mousedown', { button: 0 })
    await flushPromises()
    expect(router.currentRoute.value.query.asignatura).toBe('ps2')
    expect(link(wrapper, 'Escribir una reseña').attributes('href')).toBe('/resenar/ps2')
  })

  it('en conjunto lista las de todas y se quedan las de una', async () => {
    const { panel } = await open('/professors/p1?asignatura=conjunto')
    expect(server.callsTo(REVIEWS)[0].params).toMatchObject({ professor: 'p1' })
    await field(panel(), 'Asignatura').setValue('ps2')
    await flushPromises()
    expect(server.callsTo(REVIEWS)[1].params).toMatchObject({ professorSubject: 'ps2', page: 1 })
  })

  it('ordenar vuelve a empezar; ver más pide la página siguiente sin repetir', async () => {
    const { panel } = await open()
    server.on(REVIEWS, reviewPage([publicReview({ publicId: 'pub2' }), publicReview({ publicId: 'pub3' })], 12))
    await click(panel(), 'Ver 10 más')
    expect(server.callsTo(REVIEWS)[1].params).toMatchObject({ page: 2 })
    expect(panel().text()).toContain('Ves 3 de 12')
    await field(panel(), 'Ordenar por').setValue('recent')
    await flushPromises()
    expect(server.callsTo(REVIEWS)[2].params).toMatchObject({ page: 1, sort: 'recent' })
    expect(panel().text()).toContain('Ves 2 de 12')
  })

  it('en móvil enseña cinco de las diez, y el botón saca primero las que ya tiene', async () => {
    vi.spyOn(window, 'matchMedia').mockReturnValue({ matches: false } as MediaQueryList)
    server.on(REVIEWS, reviewPage(Array.from({ length: 10 }, (_, i) => publicReview({ publicId: `r${i}` })), 12))
    const { panel } = await open()
    expect(panel().text()).toContain('Ves 5 de 12')
    await click(panel(), 'Ver 5 más')
    expect(panel().text()).toContain('Ves 10 de 12')
    expect(document.activeElement).toBe(panel().findAll('ol > li')[5].element)
    expect(server.callsTo(REVIEWS)).toHaveLength(1)
    await click(panel(), 'Ver 2 más')
    expect(server.callsTo(REVIEWS)).toHaveLength(2)
  })

  it('una respuesta atrasada no pisa a la del orden nuevo', async () => {
    const late = server.hold(REVIEWS)
    const { panel } = await open()
    expect(panel().text()).toContain('Cargando…')
    server.on(REVIEWS, reviewPage([publicReview()], 1))
    await field(panel(), 'Ordenar por').setValue('recent')
    await flushPromises()
    late.resolve(reviewPage([publicReview({ publicId: 'x' }), publicReview({ publicId: 'y' })]))
    await flushPromises()
    expect(panel().text()).toContain('Has visto las 1')
  })

  it('si fallan las reseñas, la ficha sigue y se pueden reintentar', async () => {
    server.on(REVIEWS, networkError())
    const { panel } = await open()
    expect(panel().text()).toContain('No se han podido cargar las reseñas.')
    server.on(REVIEWS, reviewPage([publicReview()], 12))
    await click(panel(), 'Volver a intentarlo')
    server.on(REVIEWS, networkError())
    await click(panel(), 'Ver 10 más')
    expect(panel().text()).toContain('No se han podido cargar más.')
    expect(panel().text()).toContain('Ves 1 de 12')
  })
})

describe('útil', () => {
  const useful = (w: ReturnType<typeof page>) => button(w, /^Útil/)

  it('sin sesión lleva a entrar y a volver aquí', async () => {
    const { router } = await open()
    await useful(page()).trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.fullPath).toBe('/login?redirect=/professors/p1')
  })

  it('se marca al momento y manda la respuesta del servidor', async () => {
    const held = server.hold('POST /api/reviews/pub1/like')
    await open('/professors/p1', 'user')
    await useful(page()).trigger('click')
    expect(useful(page()).text()).toBe('Útil5')
    await useful(page()).trigger('click')
    held.resolve(reply({ liked: true }))
    await flushPromises()
    expect(server.callsTo('POST /api/reviews/pub1/like')).toHaveLength(1)
    expect(useful(page()).attributes('aria-pressed')).toBe('true')
  })

  it('si falla, vuelve a como estaba', async () => {
    server.on('POST /api/reviews/pub1/like', reply(null, 429))
    await open('/professors/p1', 'user')
    await useful(page()).trigger('click')
    await flushPromises()
    expect(useful(page()).text()).toBe('Útil4')
    expect(useful(page()).attributes('aria-pressed')).toBe('false')
  })
})

describe('la reseña propia', () => {
  it.each([
    [reply(collection([ownReview({ id: 'interno', publicId: 'pub1' })])), '/mis-resenas/interno/editar'],
    [networkError(), '/mis-resenas'],
  ])('editar busca su id interno en las propias', async (answer, path) => {
    server.on(REVIEWS, reviewPage([publicReview({ mine: true })])).on('GET /api/me/reviews', answer)
    const { router } = await open('/professors/p1', 'user')
    await click(page(), 'Editar')
    expect(router.currentRoute.value.path).toBe(path)
  })
})

describe('avisar de un error', () => {
  const send = () => button(page(), 'Enviar aviso').trigger('submit').then(flushPromises)

  it('pregunta si es la ficha o una asignatura, y refresca el aviso público', async () => {
    server.on('POST /api/reports', reply({}, 201))
    await open()
    await click(page(), 'Avísanos')
    await send()
    expect(pageText()).toContain('Elige qué está mal.')
    await page().find('input[value="subject:s3"]').setValue()
    await page().find('input[value=wrong_data]').setValue()
    server.on('GET /api/professors/p1/summary', reply(summary({ reported: true })))
    await send()
    expect(server.bodies('POST /api/reports')).toEqual([{ subject: '/api/subjects/s3', reason: 'wrong_data', honeypot: '' }])
    expect(pageText()).toContain('Recibido, lo estamos revisando')
    await click(page(), 'Volver a la ficha')
    expect(pageText()).toContain(NOTICE)
  })

  it('una reseña va por su publicId; si se rechaza, se dice por qué', async () => {
    server.on('POST /api/reports', reply({ detail: 'Ya tienes una denuncia pendiente sobre este mismo contenido.' }, 409))
    await open('/professors/p1', 'user')
    await buttons(page(), 'Denunciar')[1].trigger('click')
    await page().find('input[value=inappropriate]').setValue()
    await send()
    expect(server.bodies('POST /api/reports')[0]).toMatchObject({ review: 'pub2' })
    expect(page().find('[role=dialog] [role=alert]').text()).toContain('Ya tienes una denuncia pendiente')
  })

  it('la ficha en sí', async () => {
    server.on('POST /api/reports', reply({}, 201))
    await open()
    await click(page(), 'Avísanos')
    await page().find('input[value=professor]').setValue()
    await page().find('input[value=wrong_data]').setValue()
    server.on('GET /api/professors/p1/summary', networkError())
    await send()
    expect(server.bodies('POST /api/reports')[0]).toMatchObject({ professor: '/api/professors/p1' })
    expect(page().find('h1').text()).toBe('Marta Ruiz')
  })
})

describe('sin ficha pública', () => {
  it('no existe, oculta o suprimida: siempre el mismo texto, sin motivo', async () => {
    server.on('GET /api/professors/p1', reply(null, 404)).on('GET /api/professors/p1/summary', reply(null, 404))
    await open()
    expect(page().find('h1').text()).toBe('Docente no disponible')
    expect(document.title).toBe('Docente no disponible · DocentRate')
    expect(pageText()).not.toMatch(/retirad|ocult|suprimi|modera|eliminad/i)
    expect(page().find('[role=combobox]').exists()).toBe(true)
  })

  it('un fallo de red no es «no disponible»', async () => {
    server.on('GET /api/professors/p1', networkError())
    await open()
    expect(pageText()).toContain('No se ha podido cargar la ficha.')
    server.on('GET /api/professors/p1', reply(professor()))
    await click(page(), 'Volver a intentarlo')
    expect(page().find('h1').text()).toBe('Marta Ruiz')
  })

  it('quien la propuso la ve pendiente y puede reseñar ya', async () => {
    server.on('GET /api/professors/p1', reply(professor({ status: 'pending' }))).on('GET /api/professors/p1/summary', reply(null, 404))
      .on('GET /api/professor_subjects', reply(collection([professorSubject({ status: 'pending' })]))).on('GET /api/subjects/s1', reply(subject()))
    await open('/professors/p1', 'user')
    expect(pageText()).toContain('Pendiente de aprobar')
    expect(link(page(), 'Reseñar').attributes('href')).toBe('/resenar/ps1')
  })

  it('la administración ve que una oculta no es pública; si falla la lista, se reintenta', async () => {
    server.on('GET /api/professors/p1', reply(professor({ status: 'hidden' }))).on('GET /api/professors/p1/summary', reply(null, 404)).on('GET /api/professor_subjects', networkError())
    await open('/professors/p1', 'admin')
    expect(pageText()).toContain('Esta ficha no es pública')
    server.on('GET /api/professor_subjects', reply(collection([professorSubject()])))
    await click(page(), 'Volver a intentarlo')
    expect(pageText()).toContain('Cálculo')
    expect(page().findAll('main a, a').some((a) => a.text() === 'Reseñar')).toBe(false)
  })
})
