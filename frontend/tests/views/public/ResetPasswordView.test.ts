import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import ResetPasswordView from '../../../src/views/public/ResetPasswordView.vue'
import { reply } from '../../support/server'
import { server } from '../../support/context'
import { button, click, fill, link, mountView, pageText } from '../../support/mount'

const REQUEST = 'POST /password/reset-request'
const RESET = 'POST /password/reset'

describe('pedir el enlace (sin token)', () => {
  async function setup() {
    const m = await mountView(ResetPasswordView, { path: '/reset-password' })
    await fill(m.wrapper, 'Email institucional', 'ana@udp.test')
    return m
  }

  it('confirma sin revelar si la cuenta existe', async () => {
    server.on(REQUEST, reply(null, 204))
    const { wrapper } = await setup()
    await click(wrapper, 'Enviarme el enlace')
    expect(server.bodies(REQUEST)).toEqual([{ email: 'ana@udp.test' }])
    expect(pageText()).toContain('Si esa dirección tiene una cuenta')
    expect(wrapper.find('form').exists()).toBe(false)
  })

  it.each([
    [429, 'Demasiadas solicitudes. Espera un momento antes de volver a intentarlo.'],
    [500, 'No se pudo enviar la solicitud.'],
  ])('%i: mensaje propio y se puede reintentar', async (status, message) => {
    server.on(REQUEST, reply(null, status))
    const { wrapper } = await setup()
    await click(wrapper, 'Enviarme el enlace')
    expect(pageText()).toContain(message)
    expect(button(wrapper, 'Enviarme el enlace').attributes('disabled')).toBeUndefined()
  })

  it('mientras envía, bloquea el botón', async () => {
    const pending = server.hold(REQUEST)
    const { wrapper } = await setup()
    await click(wrapper, 'Enviarme el enlace')
    expect(button(wrapper, 'Enviando…').attributes('disabled')).toBeDefined()
    pending.resolve(reply(null, 204))
    await flushPromises()
  })

  it('enlaza a login', async () => {
    const { wrapper } = await setup()
    expect(link(wrapper, 'Volver a iniciar sesión').attributes('href')).toBe('/login')
  })
})

describe('elegir contraseña (con token)', () => {
  beforeEach(() => { vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] }) })

  async function setup() {
    const m = await mountView(ResetPasswordView, { path: '/reset-password?token=abc' })
    await fill(m.wrapper, 'Contraseña nueva', 'una-clave-larga')
    return m
  }

  it('guarda, avisa y lleva a login', async () => {
    server.on(RESET, reply(null, 204))
    const { wrapper, router } = await setup()
    await click(wrapper, 'Guardar contraseña')

    expect(server.bodies(RESET)).toEqual([{ token: 'abc', newPassword: 'una-clave-larga' }])
    expect(pageText()).toContain('Contraseña actualizada.')
    expect(router.currentRoute.value.name).toBe('reset-password')
    vi.runAllTimers()
    await flushPromises()
    expect(router.currentRoute.value.name).toBe('login')
  })

  it('422: muestra los motivos', async () => {
    server.on(RESET, reply({ errors: { newPassword: 'Demasiado corta.' } }, 422))
    const { wrapper } = await setup()
    await click(wrapper, 'Guardar contraseña')
    expect(pageText()).toContain('Demasiado corta.')
  })

  it('sin detalle: enlace no válido', async () => {
    server.on(RESET, reply(null, 400))
    const { wrapper } = await setup()
    await click(wrapper, 'Guardar contraseña')
    expect(pageText()).toContain('El enlace no es válido o ha caducado.')
  })

  it('mientras guarda, bloquea el botón', async () => {
    const pending = server.hold(RESET)
    const { wrapper } = await setup()
    await click(wrapper, 'Guardar contraseña')
    expect(button(wrapper, 'Guardando…').attributes('disabled')).toBeDefined()
    pending.resolve(reply(null, 400))
    await flushPromises()
  })

  // BUG ResetPasswordView.vue: el temporizador no se cancela al salir.
  it.fails('si el usuario ya se ha ido, no le arrastra a login', async () => {
    server.on(RESET, reply(null, 204))
    const { wrapper, router } = await setup()
    await click(wrapper, 'Guardar contraseña')
    await router.push('/browse')
    wrapper.unmount()
    vi.runAllTimers()
    await flushPromises()
    expect(router.currentRoute.value.name).toBe('browse')
  })
})
