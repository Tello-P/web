import { describe, expect, it } from 'vitest'
import { http } from '../../src/api/http'
import { useAuthStore } from '../../src/stores/auth'
import { flushPromises } from '@vue/test-utils'
import { networkError, reply } from '../support/server'
import { server } from '../support/context'
import { makeToken, signIn } from '../support/session'

const anonymous = { accessToken: null, roles: [], userIdentifier: null, me: null }

describe('login', () => {
  it('guarda token, roles e identificador', async () => {
    const token = makeToken(['ROLE_USER', 'ROLE_ADMIN'], 'admin@udp.test')
    server.on('POST /login', reply({ token }))
    const auth = useAuthStore()
    expect(auth.isAuthenticated).toBe(false)

    await auth.login({ email: 'admin@udp.test', password: 'secreta' })

    expect(server.bodies('POST /login')).toEqual([{ email: 'admin@udp.test', password: 'secreta' }])
    expect(auth.$state).toEqual({ accessToken: token, roles: ['ROLE_USER', 'ROLE_ADMIN'], userIdentifier: 'admin@udp.test', me: null })
    expect(auth.isAuthenticated).toBe(true)
  })

  it('si falla, sigue sin sesión', async () => {
    server.on('POST /login', reply(null, 429))
    const auth = useAuthStore()
    await expect(auth.login({ email: 'a', password: 'b' })).rejects.toMatchObject({ response: { status: 429 } })
    expect(auth.$state).toEqual(anonymous)
  })
})

describe('roles', () => {
  it('hasRole solo reconoce los del token', () => {
    signIn('user')
    const auth = useAuthStore()
    expect(auth.hasRole('ROLE_USER')).toBe(true)
    expect(auth.hasRole('ROLE_ADMIN')).toBe(false)
  })

  it('un token sin roles no concede ninguno', () => {
    const auth = useAuthStore()
    const [head, , sign] = makeToken().split('.')
    const body = Buffer.from(JSON.stringify({ user_identifier: 'x', exp: 1 })).toString('base64url')
    auth.setAccessToken(`${head}.${body}.${sign}`)
    expect(auth.roles).toEqual([])
    expect(auth.isAuthenticated).toBe(true)
  })

  it('un token nuevo sustituye los roles anteriores', () => {
    signIn('admin')
    signIn('user')
    expect(useAuthStore().hasRole('ROLE_ADMIN')).toBe(false)
  })
})

describe('refresco', () => {
  it('no manda cuerpo y actualiza la sesión', async () => {
    const token = makeToken(['ROLE_ADMIN'])
    server.on('POST /token/refresh', reply({ token }))
    const auth = useAuthStore()

    await expect(auth.refresh()).resolves.toBe(token)
    expect(server.calls[0].body).toBeUndefined()
    expect(auth.hasRole('ROLE_ADMIN')).toBe(true)
  })

  it('un access token caducado se renueva sin que la llamada lo note', async () => {
    signIn('user')
    const token = makeToken(['ROLE_USER'], 'ana@udp.test', 'renovado')
    server.sequence('GET /api/me', reply(null, 401), reply({ id: '1' }))
    server.on('POST /token/refresh', reply({ token }))

    const { data } = await http.get('/api/me')

    expect(data).toEqual({ id: '1' })
    expect(useAuthStore().accessToken).toBe(token)
    expect(server.callsTo('GET /api/me')[1].headers.Authorization).toBe(`Bearer ${token}`)
  })

  it('si la cookie también ha caducado, cierra la sesión', async () => {
    signIn('user')
    server.on('GET /api/me', reply(null, 401)).on('POST /token/refresh', reply(null, 401)).on('POST /logout', reply(null, 204))

    await expect(http.get('/api/me')).rejects.toMatchObject({ response: { status: 401 } })
    await flushPromises()
    expect(useAuthStore().$state).toEqual(anonymous)
    expect(server.callsTo('POST /token/refresh')).toHaveLength(1)
  })
})

describe('logout', () => {
  it('limpia la sesión y avisa a la API', async () => {
    signIn('admin')
    server.on('POST /logout', reply(null, 204))
    const auth = useAuthStore()
    await auth.logout()
    expect(auth.$state).toEqual(anonymous)
    expect(server.callsTo('POST /logout')).toHaveLength(1)
  })

  it('limpia antes de que responda la API', async () => {
    signIn('user')
    const pending = server.hold('POST /logout')
    const auth = useAuthStore()
    const done = auth.logout()
    expect(auth.isAuthenticated).toBe(false)
    pending.resolve(reply(null, 204))
    await done
  })

  it.each([['500', reply(null, 500)], ['red caída', networkError()]])('cierra igualmente si la API falla (%s)', async (_, r) => {
    signIn('user')
    server.on('POST /logout', r)
    const auth = useAuthStore()
    await expect(auth.logout()).resolves.toBeUndefined()
    expect(auth.$state).toEqual(anonymous)
  })
})

describe('restaurar sesión', () => {
  it('con cookie válida recupera la sesión', async () => {
    server.on('POST /token/refresh', reply({ token: makeToken() }))
    const auth = useAuthStore()
    await auth.tryRestoreSession()
    expect(auth.isAuthenticated).toBe(true)
    expect(server.callsTo('POST /logout')).toHaveLength(0)
  })

  it.each([['sin cookie', reply(null, 401)], ['red caída', networkError()]])('%s: queda anónimo sin lanzar', async (_, r) => {
    server.on('POST /token/refresh', r).on('POST /logout', reply(null, 204))
    const auth = useAuthStore()
    await expect(auth.tryRestoreSession()).resolves.toBeUndefined()
    await flushPromises()
    expect(auth.$state).toEqual(anonymous)
  })
})

describe('mi cuenta', () => {
  it('se pide una vez por sesión y se olvida al salir', async () => {
    signIn('user')
    server.on('GET /api/me', reply({ id: 'usr1', roles: [] })).on('POST /logout', reply(null, 204))
    const auth = useAuthStore()
    await auth.loadMe()
    expect((await auth.loadMe()).id).toBe('usr1')
    expect(server.callsTo('GET /api/me')).toHaveLength(1)
    await auth.logout()
    expect(auth.me).toBeNull()
  })
})

describe('borradores', () => {
  const draft = 'docentrate:borrador:usr1:ps1'
  it('salir los borra; que caduque la sesión, no', async () => {
    server.on('POST /logout', reply(null, 204))
    sessionStorage.setItem(draft, '{}')
    sessionStorage.setItem('otra', '1')
    await useAuthStore().endSession()
    expect(sessionStorage.getItem(draft)).toBe('{}')
    await useAuthStore().logout()
    expect(sessionStorage.getItem(draft)).toBeNull()
    expect(sessionStorage.getItem('otra')).toBe('1')
  })
})
