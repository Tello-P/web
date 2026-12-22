import { describe, expect, it } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import LoginView from '../../../src/views/public/LoginView.vue'
import RegisterView from '../../../src/views/public/RegisterView.vue'
import ResetPasswordView from '../../../src/views/public/ResetPasswordView.vue'
import VerifyEmailView from '../../../src/views/public/VerifyEmailView.vue'
import { networkError, reply } from '../../support/server'
import { server } from '../../support/context'
import { makeToken } from '../../support/session'
import { button, click, fill, link, mountView, page, pageText } from '../../support/mount'

const send = () => page().find('main form, form').trigger('submit').then(flushPromises)
const title = () => page().find('h1').text()

describe('entrar', () => {
  const credentials = async () => { await fill(page(), 'Correo de la universidad', 'ana@udp.test'); await fill(page(), 'Contraseña', 'secreta') }

  it.each([['/login', '/'], ['/login?redirect=/resenar/ps1', '/resenar/ps1'], ['/login?redirect=//otro.com', '/']])('%s → %s', async (path, target) => {
    server.on('POST /login', reply({ token: makeToken() }))
    const { router } = await mountView(LoginView, { path })
    await credentials()
    await send()
    expect(server.bodies('POST /login')).toEqual([{ email: 'ana@udp.test', password: 'secreta' }])
    expect(router.currentRoute.value.fullPath).toBe(target)
  })

  it.each([
    [reply({ message: 'Credenciales no válidas.' }, 401), 'El correo o la contraseña no son correctos.'],
    [reply({ message: 'Invalid credentials.' }, 401), 'El correo o la contraseña no son correctos.'],
    [reply({ message: 'La cuenta todavía no ha sido verificada.' }, 401), 'La cuenta todavía no ha sido verificada.'],
    [reply(null, 429), 'Espera un minuto'], [reply(null, 503), 'No hemos podido conectar.'], [networkError(), 'No hemos podido conectar.'],
  ])('fallo %#', async (answer, text) => {
    server.on('POST /login', answer)
    await mountView(LoginView, { path: '/login' })
    await credentials()
    await send()
    expect(page().find('[role=alert]').text()).toContain(text)
  })
})

describe('crear cuenta', () => {
  const submit = async () => { await fill(page(), 'Correo de la universidad', 'ana@udp.test'); await fill(page(), 'Contraseña', 'una frase larga'); await send() }

  it('pide solo correo y contraseña, y explica el siguiente paso', async () => {
    server.on('POST /register', reply({ verificationSent: true }, 201))
    await mountView(RegisterView)
    await submit()
    expect(server.bodies('POST /register')).toEqual([{ email: 'ana@udp.test', plainPassword: 'una frase larga' }])
    expect(title()).toBe('Mira tu correo')
    await click(page(), 'Me he equivocado de correo')
    expect(title()).toBe('Crear cuenta')
  })

  it.each([
    ['Este correo es de personal docente. En la página «Para docentes» puedes pedir una réplica.', 'Ir a Para docentes', '/para-docentes'],
    ['El correo debe ser de una universidad registrada.', 'Mi universidad no está', '/contacto'],
  ])('%s', async (message, text, href) => {
    server.on('POST /register', reply({ errors: { email: message } }, 422))
    await mountView(RegisterView)
    await submit()
    expect(pageText()).toContain(message)
    expect(link(page(), text).attributes('href')).toBe(href)
  })

  it.each([[reply({ detail: 'Demasiados registros desde esta IP.' }, 429), 'Demasiados registros'], [networkError(), 'No hemos podido crear la cuenta.']])('otro fallo %#', async (answer, text) => {
    server.on('POST /register', answer)
    await mountView(RegisterView)
    await submit()
    expect(page().find('[role=alert]').text()).toContain(text)
  })
})

describe('recuperar la contraseña', () => {
  it('no dice si la cuenta existe', async () => {
    server.on('POST /password/reset-request', reply(null, 204))
    await mountView(ResetPasswordView, { path: '/reset-password' })
    await fill(page(), 'Correo de la universidad', 'ana@udp.test')
    await send()
    expect(title()).toBe('Mira tu correo')
    expect(pageText()).toContain('Si ana@udp.test tiene cuenta')
  })

  it.each([[reply(null, 429), 'dentro de una hora'], [networkError(), 'No hemos podido conectar.']])('fallo %#', async (answer, text) => {
    server.on('POST /password/reset-request', answer)
    await mountView(ResetPasswordView, { path: '/reset-password' })
    await send()
    expect(page().find('[role=alert]').text()).toContain(text)
  })

  it.each([
    [reply(null, 204), 'Contraseña cambiada'], [reply({ errors: { token: 'Enlace inválido o caducado.' } }, 400), 'El enlace ha caducado'],
    [reply({ errors: { newPassword: 'Aparece en filtraciones.' } }, 422), 'Elige otra contraseña'],
  ])('con el enlace del correo %#', async (answer, heading) => {
    server.on('POST /password/reset', answer)
    await mountView(ResetPasswordView, { path: '/reset-password?token=t1' })
    await fill(page(), 'Contraseña nueva', 'otra frase larga')
    await send()
    expect(server.bodies('POST /password/reset')).toEqual([{ token: 't1', newPassword: 'otra frase larga' }])
    expect(title()).toBe(heading)
  })
})

describe('activar la cuenta', () => {
  it.each([
    [reply({ verified: true }), 'Cuenta activada'], [reply({ error: 'Token inválido o expirado.' }, 400), 'El enlace ya no sirve'],
    [networkError(), 'No hemos podido comprobarlo'], [reply(null, 500), 'No hemos podido comprobarlo'],
  ])('respuesta %#', async (answer, heading) => {
    server.on('POST /verify-email', answer)
    await mountView(VerifyEmailView, { path: '/verify-email?token=t1' })
    expect(title()).toBe(heading)
  })
  it('sin token no pregunta; tras un fallo de red se reintenta', async () => {
    const { wrapper } = await mountView(VerifyEmailView, { path: '/verify-email' })
    expect(title()).toBe('El enlace ya no sirve')
    wrapper.unmount()
    server.sequence('POST /verify-email', networkError(), reply({ verified: true }))
    await mountView(VerifyEmailView, { path: '/verify-email?token=t1' })
    await button(page(), 'Volver a intentarlo').trigger('click')
    await flushPromises()
    expect(title()).toBe('Cuenta activada')
  })
})
