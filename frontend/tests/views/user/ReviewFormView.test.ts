import { beforeEach, describe, expect, it } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import ReviewFormView from '../../../src/views/user/ReviewFormView.vue'
import { collection, networkError, reply } from '../../support/server'
import { server } from '../../support/context'
import { degree, ownReview, reviewTag } from '../../support/fixtures'
import { button, click, link, mountView, page, pageText } from '../../support/mount'
import { publishedSubject, servePair, summary } from '../../support/professor'

const MINE = 'GET /api/me/reviews'
const KEY = 'docentrate:borrador:usr1:ps1'
const me = { id: 'usr1', university: { id: 'u1', name: 'Universidad de Prueba', acronym: 'UDP' }, roles: ['ROLE_USER'] }

beforeEach(() => {
  servePair()
  server.on('GET /api/me', reply(me)).on(MINE, reply(collection([])))
    .on('GET /api/review_tags', reply(collection([reviewTag(), reviewTag({ '@id': '/api/review_tags/t2', id: 't2', name: 'Retirada', active: false })])))
})

const create = () => mountView(ReviewFormView, { path: '/resenar/ps1', session: 'user', props: { pairId: 'ps1' } })
const edit = (id = 'r1') => mountView(ReviewFormView, { path: `/mis-resenas/${id}/editar`, session: 'user', props: { reviewId: id } })
const group = (i: number) => page().findAll('[role=radiogroup]')[i]
async function fillIn() {
  for (const i of [0, 1, 2]) await group(i).findAll('input')[7].setValue()
  await group(3).findAll('input')[1].setValue()
  await page().find('input[type=checkbox]').setValue()
}
const send = () => page().find('form').trigger('submit').then(flushPromises)
const title = () => page().find('h1').text()

describe('reseña nueva', () => {
  it('se envía, borra el borrador y enseña tu punto entre los demás', async () => {
    server.on('POST /api/reviews', reply(ownReview(), 201))
    await create()
    expect(pageText()).toContain('Cálculo, con Marta Ruiz')
    expect(pageText()).not.toContain('Retirada')
    await fillIn()
    expect(sessionStorage.getItem(KEY)).toContain('"global":8')
    await send()
    expect(server.bodies('POST /api/reviews')[0]).toMatchObject({ professorSubject: '/api/professor_subjects/ps1', scoreGlobal: 8, attested: true })
    expect(title()).toBe('Ya está tu punto')
    expect(pageText()).toContain('sois 12 estudiantes en Cálculo')
    expect(page().findAll('.dot-you')).toHaveLength(1)
    expect(sessionStorage.getItem(KEY)).toBeNull()
    expect(link(page(), 'Volver a la ficha').attributes('href')).toBe('/professors/p1?asignatura=ps1')
  })

  it.each([
    [{ reviewCount: 4, missing: 1 }, 'Cuando llegue una reseña más'], [{ reviewCount: 2, missing: 3 }, 'Cuando lleguen 3 reseñas más'],
  ])('por debajo de cinco %j', async (counts, text) => {
    const few = { ...publishedSubject(), ...counts, published: false as const }
    server.on('POST /api/reviews', reply(ownReview(), 201)).on('GET /api/professors/p1/summary', reply(summary({ subjects: [few] })))
    await create()
    await fillIn()
    await send()
    expect(pageText()).toContain(text)
  })

  it('sobre algo pendiente de aprobar no hay cifras todavía', async () => {
    server.on('POST /api/reviews', reply(ownReview(), 201)).on('GET /api/professors/p1/summary', reply(null, 404))
    await create()
    await fillIn()
    await send()
    expect(pageText()).toContain('Se verá cuando aprobemos la propuesta.')
  })

  it('si ya hay una, se va a editarla', async () => {
    server.on(MINE, reply(collection([ownReview()])))
    const { router } = await create()
    expect(router.currentRoute.value.fullPath).toBe('/mis-resenas/r1/editar')
  })

  it.each([
    [reply({ detail: 'Ya has reseñado.', reviewId: 'r7' }, 409), 'Ya has reseñado.', '/mis-resenas/r7/editar'],
    [reply(null, 403), 'Solo puedes reseñar a docentes de tu universidad.', null],
    [reply(null, 404), 'Este docente ya no está disponible.', null],
    [networkError(), 'Lo que has contestado sigue aquí', null],
    [reply({ detail: 'Demasiadas reseñas.' }, 429), 'Demasiadas reseñas.', null],
  ])('fallo %#: explica y no borra nada', async (answer, text, href) => {
    server.on('POST /api/reviews', answer)
    await create()
    await fillIn()
    await send()
    const alert = page().find('form [role=alert]')
    expect(alert.text()).toContain(text)
    expect(alert.find('a').exists() ? alert.find('a').attributes('href') : null).toBe(href)
    expect(sessionStorage.getItem(KEY)).not.toBeNull()
  })

  it('sesión caducada: entrar de nuevo vuelve aquí con el borrador', async () => {
    server.on('POST /api/reviews', reply(null, 401)).on('POST /token/refresh', reply(null, 401)).on('POST /logout', reply(null, 204))
    await create()
    await fillIn()
    await send()
    expect(link(page(), 'Entrar de nuevo').attributes('href')).toBe('/login?redirect=/resenar/ps1')
    expect(sessionStorage.getItem(KEY)).not.toBeNull()
  })
})

describe('borrador', () => {
  it('se recupera al volver y se puede empezar de cero', async () => {
    const first = await create()
    await group(0).findAll('input')[2].setValue()
    first.wrapper.unmount()
    await create()
    expect(pageText()).toContain('Hemos recuperado lo que dejaste a medias')
    expect((group(0).findAll('input')[2].element as HTMLInputElement).checked).toBe(true)
    await click(page(), 'Empezar de cero')
    expect(page().findAll('input:checked')).toHaveLength(0)
    expect(sessionStorage.getItem(KEY)).toBeNull()
  })

  it('uno ilegible se ignora, y sin espacio el formulario sigue', async () => {
    sessionStorage.setItem(KEY, '{roto')
    await create()
    expect(pageText()).not.toContain('Hemos recuperado')
    const set = Storage.prototype.setItem
    Storage.prototype.setItem = () => { throw new Error('lleno') }
    await group(0).findAll('input')[2].setValue()
    Storage.prototype.setItem = set
    expect(pageText()).toContain('3\u00a0/\u00a010'.replaceAll('\u00a0', ' '))
  })
})

describe('editar', () => {
  const mine = ownReview({ explainsWell: true, attendance: 'counts', academicYear: 1999, tags: [{ id: 't2', name: 'Retirada' }] })
  beforeEach(() => { server.on(MINE, reply(collection([mine]))) })

  it('parte de lo que había, con sus etiquetas retiradas; un curso ya cerrado se vuelve a pedir', async () => {
    server.on('PUT /api/reviews/r1', reply(mine))
    await edit()
    expect(title()).toBe('Editar tu reseña')
    expect(pageText()).toContain('Falta: el curso.')
    await group(3).findAll('input')[1].setValue()
    await button(page(), 'Guardar cambios').trigger('submit')
    await flushPromises()
    expect(server.bodies('PUT /api/reviews/r1')[0]).toMatchObject({ scoreGlobal: 8, explainsWell: true, attendance: 'counts', tags: ['/api/review_tags/t2'], attested: true })
    expect(title()).toBe('Reseña guardada')
  })

  it('una que no es mía no se puede abrir', async () => {
    await edit('ajena')
    expect(title()).toBe('No se puede reseñar')
  })
})

describe('cuando no se puede', () => {
  it.each([[me, 'tu cuenta es de Universidad de Prueba'], [{ id: 'usr1', roles: [] }, 'tu cuenta no tiene ninguna asignada']])('otra universidad %#', async (account, text) => {
    server.on('GET /api/me', reply(account)).on('GET /api/degrees/d1', reply(degree({ university: '/api/universities/u9' })))
    await create()
    expect(pageText()).toContain(text)
    expect(page().find('form').exists()).toBe(false)
  })
  it('la asignatura no existe', async () => {
    server.on('GET /api/professor_subjects/ps1', reply(null, 404))
    await create()
    expect(title()).toBe('No se puede reseñar')
  })
  it('fallo de red: reintentar', async () => {
    server.on(MINE, networkError())
    await create()
    server.on(MINE, reply(collection([])))
    await click(page(), 'Volver a intentarlo')
    expect(page().find('form').exists()).toBe(true)
  })
})
