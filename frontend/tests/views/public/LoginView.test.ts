import { describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import LoginView from '../../../src/views/public/LoginView.vue'
import { useAuthStore } from '../../../src/stores/auth'
import { networkError, reply } from '../../support/server'
import { server } from '../../support/context'
import { makeToken } from '../../support/session'
import { button, click, fill, link, mountView, pageText } from '../../support/mount'

const WRONG = 'Email o contraseña incorrectos, o la cuenta no está verificada.'

async function setup(path = '/login') {
  const m = await mountView(LoginView, { path })
  await fill(m.wrapper, 'Email institucional', 'ana@udp.test')
  await fill(m.wrapper, 'Contraseña', 'secreta')
  return m
}

const denied = () => server.on('POST /login', reply(null, 401))

describe('LoginView', () => {
  it('entra y va a la portada', async () => {
    server.on('POST /login', reply({ token: makeToken() }))
    const { wrapper, router } = await setup()
    await click(wrapper, 'Entrar')

    expect(server.bodies('POST /login')).toEqual([{ email: 'ana@udp.test', password: 'secreta' }])
    expect(useAuthStore().isAuthenticated).toBe(true)
    expect(router.currentRoute.value.fullPath).toBe('/')
  })

  it('vuelve al destino que pidió el guard', async () => {
    server.on('POST /login', reply({ token: makeToken() }))
    const { wrapper, router } = await setup('/login?redirect=/settings?a=1')
    await click(wrapper, 'Entrar')
    expect(router.currentRoute.value.fullPath).toBe('/settings?a=1')
  })

  it('credenciales incorrectas: avisa y no navega', async () => {
    denied()
    const { wrapper, router } = await setup()
    await click(wrapper, 'Entrar')
    expect(pageText()).toContain(WRONG)
    expect(router.currentRoute.value.name).toBe('login')
    expect(button(wrapper, 'Entrar').attributes('disabled')).toBeUndefined()
  })

  it('el aviso desaparece al reintentar', async () => {
    denied()
    const { wrapper } = await setup()
    await click(wrapper, 'Entrar')
    const pending = server.hold('POST /login')
    await click(wrapper, 'Entrar')
    expect(pageText()).not.toContain(WRONG)
    pending.resolve(reply({ token: makeToken() }))
    await flushPromises()
  })

  it('mientras envía, bloquea el botón', async () => {
    const pending = server.hold('POST /login')
    const { wrapper } = await setup()
    await click(wrapper, 'Entrar')
    expect(button(wrapper, 'Entrando…').attributes('disabled')).toBeDefined()
    pending.resolve(reply({ token: makeToken() }))
    await flushPromises()
  })

  it('no envía sin email ni contraseña', async () => {
    const { wrapper } = await mountView(LoginView, { path: '/login' })
    await click(wrapper, 'Entrar')
    expect(server.calls).toHaveLength(0)
  })

  it('enlaza a registro y a recuperación', async () => {
    const { wrapper } = await setup()
    expect(link(wrapper, 'Regístrate').attributes('href')).toBe('/register')
    expect(link(wrapper, '¿Has olvidado tu contraseña?').attributes('href')).toBe('/reset-password')
  })

  it.each([
    ['429', reply({ detail: 'x' }, 429), 'Demasiados intentos.'],
    ['500', reply(null, 500), 'No se pudo iniciar sesión.'],
    ['red caída', networkError(), 'No se pudo iniciar sesión.'],
  ])('%s: no culpa a las credenciales', async (_, r, message) => {
    server.on('POST /login', r)
    const { wrapper } = await setup()
    await click(wrapper, 'Entrar')
    expect(pageText()).toContain(message)
    expect(pageText()).not.toContain(WRONG)
  })

  // Un enlace con ?redirect= lo puede fabricar cualquiera.
  it.each([
    'https://otro.test/', '//otro.test', '/\\otro.test', '/\t/otro.test', '/.//otro.test', 'javascript:alert(1)', 'settings', '//', '',
  ])('un destino que no es una ruta interna (%j) lleva a la portada', async (target) => {
    server.on('POST /login', reply({ token: makeToken() }))
    const { wrapper, router } = await setup(`/login?redirect=${encodeURIComponent(target)}`)
    const push = vi.spyOn(router, 'push')
    await click(wrapper, 'Entrar')
    expect(push.mock.calls).toEqual([['/']])
  })

  it('un redirect repetido se ignora', async () => {
    server.on('POST /login', reply({ token: makeToken() }))
    const { wrapper, router } = await setup('/login?redirect=/settings&redirect=/browse')
    await click(wrapper, 'Entrar')
    expect(router.currentRoute.value.fullPath).toBe('/')
  })
})
