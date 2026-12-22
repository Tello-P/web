import { beforeEach, describe, expect, it } from 'vitest'
import router from '../../src/router'
import { reply } from '../support/server'
import { server } from '../support/context'
import { signIn } from '../support/session'

const PRIVATE = ['/contribute', '/settings']
const ADMIN = ['/admin/catalog', '/admin/moderation', '/admin/reports', '/admin/data-requests']
const PUBLIC = [
  ['/', 'search'], ['/browse', 'browse'], ['/login', 'login'], ['/register', 'register'],
  ['/reset-password', 'reset-password'], ['/verify-email', 'verify-email'],
  ['/professors/p1', 'professor-detail'], ['/403', 'forbidden'], ['/no/existe', 'not-found'],
]

// La primera navegación intenta restaurar la sesión: aquí no hay cookie.
beforeEach(async () => {
  server.on('POST /token/refresh', reply(null, 401)).on('POST /logout', reply(null, 204))
  await router.push('/?inicio')
})

const go = async (path: string) => {
  await router.push(path)
  return router.currentRoute.value
}

it('ninguna ruta queda fuera de estas listas', () => {
  const known = [...PRIVATE, ...ADMIN, ...PUBLIC.map(([p]) => p.replace('/no/existe', '/:pathMatch(.*)*').replace('p1', ':id'))]
  // /_diseno solo existe en desarrollo, sin datos reales.
  const paths = router.getRoutes().map((r) => r.path).filter((p) => !p.startsWith('/_diseno'))
  expect(paths.sort()).toEqual(known.sort())
})

describe('anónimo', () => {
  it.each(PUBLIC)('%s es pública', async (path, name) => {
    expect((await go(path)).name).toBe(name)
  })

  it.each([...PRIVATE, ...ADMIN])('%s lleva a login recordando el destino', async (path) => {
    const route = await go(path)
    expect(route.name).toBe('login')
    expect(route.query.redirect).toBe(path)
  })

  it('el destino conserva la query', async () => {
    expect((await go('/settings?a=1&b=2')).query.redirect).toBe('/settings?a=1&b=2')
  })
})

describe('usuario', () => {
  beforeEach(() => signIn('user'))

  it.each(PRIVATE)('entra en %s', async (path) => {
    expect((await go(path)).path).toBe(path)
  })

  it.each(ADMIN)('%s le lleva a acceso denegado', async (path) => {
    expect((await go(path)).name).toBe('forbidden')
  })
})

describe('admin', () => {
  beforeEach(() => signIn('admin'))
  it.each([...PRIVATE, ...ADMIN])('entra en %s', async (path) => {
    expect((await go(path)).path).toBe(path)
  })
})

it('la ficha recibe el id como prop', async () => {
  const route = await go('/professors/abc')
  expect(route.params.id).toBe('abc')
  expect(route.matched[0].props.default).toBe(true)
})
