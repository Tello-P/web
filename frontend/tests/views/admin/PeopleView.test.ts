import { beforeEach, expect, it } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import PeopleView from '../../../src/views/admin/PeopleView.vue'
import { collection, reply } from '../../support/server'
import { server } from '../../support/context'
import { account, confirmed, labels, outcome, row, stubDialogs } from '../../support/admin'
import { click, field, fill, mountView, page, pageText } from '../../support/mount'

stubDialogs()
const LIST = 'GET /api/users'
const ID = '9ed6bbaa-87c0-42c3-8f83-1514d0c53096'
const setup = (path = '/admin/people') => mountView(PeopleView, { path, session: 'admin' })

beforeEach(() => { server.on('GET /api/me', reply({ id: 'yo' })).on(LIST, reply(collection([account()]))) })

it('enseña lo necesario para decidir y nunca un correo', async () => {
  server.on(LIST, reply(collection([account(), account({ id: 'a2', isVerified: false, isBanned: true, university: undefined, reviewCount: undefined })])))
  await setup()
  const text = (id: string) => row(`Cuenta ${id}`).text().replace(/\u00a0/g, ' ')
  expect(text('a1')).toContain('UDP, 4 reseñas')
  expect(text('a2')).toContain('Suspendida. Sin verificar')
  expect(text('a2')).toContain('Sin universidad, 0 reseñas')
  expect(pageText()).not.toContain('@')
})

it('no deja suspender la cuenta propia', async () => {
  server.on(LIST, reply(collection([account({ id: 'yo' })])))
  await setup()
  expect(row('Cuenta yo').text()).toContain('Es tu cuenta')
  expect(labels(row('Cuenta yo'))).toEqual([])
})

it('si no se sabe cuál es la propia, la lista sigue sirviendo', async () => {
  server.on('GET /api/me', reply(null, 500))
  await setup()
  expect(labels(row('Cuenta a1'))).toEqual(['Suspender la cuenta'])
})

it('suspender pregunta; reactivar no', async () => {
  server.sequence(LIST, reply(collection([account({ reviewCount: 0 })])), reply(collection([account({ isBanned: true })]))).on('POST /api/users/a1/ban', reply({}))
  await setup()
  expect(await confirmed(page(), 'Suspender la cuenta')).toContain('No tiene reseñas publicadas.')
  expect(outcome()).toContain('Cuenta suspendida.')
  await click(page(), 'Reactivar la cuenta')
  await flushPromises()
  expect(server.bodies('POST /api/users/a1/ban')).toEqual([{ action: 'ban' }, { action: 'unban' }])
  expect(outcome()).toContain('Cuenta reactivada.')
})

it('busca por identificador completo y vuelve a la lista', async () => {
  server.on(`GET /api/users/${ID}`, reply(account({ id: ID })))
  const { router } = await setup()
  await fill(page(), 'Identificador de la cuenta', '9ed6')
  await click(page(), 'Buscar')
  expect(pageText()).toContain('Pega el identificador completo')
  await fill(page(), 'Identificador de la cuenta', ` ${ID} `)
  await click(page(), 'Buscar')
  expect(router.currentRoute.value.query).toEqual({ cuenta: ID })
  expect(row(`Cuenta ${ID}`)).toBeDefined()
  await click(page(), 'Ver todas las cuentas')
  expect(row('Cuenta a1')).toBeDefined()
  expect(field(page(), 'Identificador de la cuenta').element.value).toBe('')
})

it('llega con la cuenta puesta desde otra página; si no existe, lo dice', async () => {
  server.on(`GET /api/users/${ID}`, reply(null, 404))
  await setup(`/admin/people?cuenta=${ID}`)
  expect(field(page(), 'Identificador de la cuenta').element.value).toBe(ID)
  expect(pageText()).toContain('Ya no existe.')
  expect(server.callsTo(LIST)).toHaveLength(0)
})

it('filtra las suspendidas y carga más páginas', async () => {
  server.on(LIST, ({ params }) => reply({ ...collection([account({ id: `p${params.page}` })]), totalItems: 2, ...(params.page === 1 && { view: { '@id': 'x', next: 'y' } }) }))
  const { router } = await setup()
  await click(page(), 'Ver más')
  expect([row('Cuenta p1'), row('Cuenta p2')]).toHaveLength(2)
  expect(labels(page())).not.toContain('Ver más')
  await fill(page(), 'Mostrar', 'banned')
  await flushPromises()
  expect(router.currentRoute.value.query).toEqual({ estado: 'suspendidas' })
  expect(server.callsTo(LIST).at(-1)!.params).toEqual({ page: 1, isBanned: true })
  await fill(page(), 'Mostrar', 'all')
  await flushPromises()
  expect(server.callsTo(LIST).at(-1)!.params).toEqual({ page: 1 })
})
