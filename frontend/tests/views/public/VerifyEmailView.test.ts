import { expect, it } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import VerifyEmailView from '../../../src/views/public/VerifyEmailView.vue'
import ForbiddenView from '../../../src/views/public/ForbiddenView.vue'
import { networkError, reply } from '../../support/server'
import { server } from '../../support/context'
import { click, link, mountView, pageText } from '../../support/mount'

it('verifica el token al entrar y ofrece iniciar sesión', async () => {
  const pending = server.hold('POST /verify-email')
  const { wrapper } = await mountView(VerifyEmailView, { path: '/verify-email?token=abc' })
  expect(pageText()).toContain('Verificando tu cuenta…')

  pending.resolve(reply({ verified: true }))
  await flushPromises()
  expect(server.bodies('POST /verify-email')).toEqual([{ token: 'abc' }])
  expect(pageText()).toContain('¡Cuenta verificada!')
  expect(link(wrapper, 'Ir a iniciar sesión').attributes('href')).toBe('/login')
})

it('token rechazado', async () => {
  server.on('POST /verify-email', reply({ error: 'Token inválido o expirado.' }, 400))
  const { wrapper } = await mountView(VerifyEmailView, { path: '/verify-email?token=abc' })
  expect(pageText()).toContain('Token inválido o expirado')
  expect(link(wrapper, 'Volver al inicio').attributes('href')).toBe('/')
})

it('sin token no llama a la API', async () => {
  await mountView(VerifyEmailView, { path: '/verify-email' })
  expect(pageText()).toContain('Token inválido o expirado')
  expect(server.calls).toHaveLength(0)
})

it.each([['500', reply(null, 500)], ['red caída', networkError()]])('%s: no culpa al enlace y deja reintentar', async (_, r) => {
  server.sequence('POST /verify-email', r, reply({ verified: true }))
  const { wrapper } = await mountView(VerifyEmailView, { path: '/verify-email?token=abc' })
  expect(pageText()).toContain('No se pudo verificar la cuenta')
  expect(pageText()).not.toContain('Token inválido o expirado')
  await click(wrapper, 'Reintentar')
  expect(pageText()).toContain('¡Cuenta verificada!')
})

it('ForbiddenView explica el motivo y deja volver', async () => {
  const { wrapper } = await mountView(ForbiddenView)
  expect(wrapper.find('h1').text()).toBe('Acceso denegado')
  expect(link(wrapper, 'Volver al inicio').attributes('href')).toBe('/')
})
