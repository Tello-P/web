import { beforeEach, describe, expect, it } from 'vitest'
import router from '../../src/router'
import { reply } from '../support/server'
import { server } from '../support/context'
import { signIn } from '../support/session'

const PRIVATE = ['/contribute', '/settings', '/mis-resenas', '/mis-resenas/r1/editar', '/resenar/ps1']
const ADMIN = ['/admin/catalog', '/admin/moderation', '/admin/reports', '/admin/data-requests', '/admin/people', '/admin/professors/:id']
const PUBLIC = [
  ['/', 'home'], ['/buscar', 'search'], ['/browse', 'browse'], ['/login', 'login'], ['/register', 'register'],
  ['/reset-password', 'reset-password'], ['/verify-email', 'verify-email'],
  ['/professors/p1', 'professor-detail'], ['/403', 'forbidden'], ['/no/existe', 'not-found'],
  ['/para-docentes', 'teachers'], ['/tus-datos', 'your-data'], ['/confirmar-solicitud', 'confirm-request'], ['/como-calculamos', 'calculation'], ['/como-moderamos', 'moderation-policy'],
  ['/normas', 'rules'], ['/contacto', 'contact'], ['/privacidad', 'privacy'], ['/aviso-legal', 'legal-notice'],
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
  const pattern = (p: string) => p.replace('/no/existe', '/:pathMatch(.*)*').replace('/p1', '/:id').replace('/r1/', '/:id/').replace('/ps1', '/:pairId')
  const known = [...PRIVATE, ...ADMIN, ...PUBLIC.map(([p]) => p)].map(pattern)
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

describe('buscadores', () => {
  const robots = () => document.head.querySelector('meta[name=robots]')?.getAttribute('content')

  it('la ficha de un docente pide no aparecer, y al salir de ella se retira', async () => {
    await go('/professors/p1')
    expect(robots()).toBe('noindex, nofollow')
    await go('/como-calculamos')
    expect(robots()).toBeUndefined()
  })

  it.each([...PRIVATE, ...ADMIN])('%s tampoco se indexa', (path) => {
    expect(router.resolve(path).meta.noindex).toBe(true)
  })
})

describe('título de la pestaña', () => {
  it('cada ruta tiene el suyo, salvo la portada', async () => {
    const untitled = router.getRoutes().filter((r) => !r.meta.title && !r.path.startsWith('/_diseno')).map((r) => r.path)
    expect(untitled).toEqual(['/'])
    await go('/normas')
    expect(document.title).toBe('Normas · DocentRate')
    await go('/')
    expect(document.title).toBe('DocentRate')
  })
})
