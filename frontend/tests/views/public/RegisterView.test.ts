import { describe, expect, it } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import RegisterView from '../../../src/views/public/RegisterView.vue'
import { networkError, reply } from '../../support/server'
import { server } from '../../support/context'
import { button, click, field, fill, link, mountView, pageText } from '../../support/mount'

async function setup() {
  const m = await mountView(RegisterView, { path: '/register' })
  await fill(m.wrapper, 'Email institucional', 'ana@udp.test')
  await fill(m.wrapper, 'Nombre de usuario público', 'ana')
  await fill(m.wrapper, 'Contraseña', 'una-clave-larga')
  return m
}

describe('RegisterView', () => {
  it('registra y pide revisar el correo, sin ir a login', async () => {
    server.on('POST /register', reply({ username: 'ana' }, 201))
    const { wrapper, router } = await setup()
    await click(wrapper, 'Crear cuenta')

    expect(server.bodies('POST /register')).toEqual([{ email: 'ana@udp.test', username: 'ana', plainPassword: 'una-clave-larga' }])
    expect(pageText()).toContain('Revisa tu correo')
    expect(pageText()).toContain('ana@udp.test')
    expect(wrapper.find('form').exists()).toBe(false)
    expect(router.currentRoute.value.name).toBe('register')
  })

  it('422: muestra todos los motivos y conserva lo escrito', async () => {
    server.on('POST /register', reply({ errors: { email: 'Dominio no admitido.', username: 'Alias en uso.' } }, 422))
    const { wrapper } = await setup()
    await click(wrapper, 'Crear cuenta')
    expect(pageText()).toContain('Dominio no admitido. Alias en uso.')
    expect(field(wrapper, 'Email institucional').element.value).toBe('ana@udp.test')
  })

  it.each([['429', reply({ detail: 'x' }, 429)], ['500', reply(null, 500)], ['red caída', networkError()]])('%s: mensaje genérico', async (_, r) => {
    server.on('POST /register', r)
    const { wrapper } = await setup()
    await click(wrapper, 'Crear cuenta')
    expect(pageText()).toContain('No se pudo registrar.')
  })

  it('mientras envía, bloquea el botón', async () => {
    const pending = server.hold('POST /register')
    const { wrapper } = await setup()
    await click(wrapper, 'Crear cuenta')
    expect(button(wrapper, 'Creando…').attributes('disabled')).toBeDefined()
    pending.resolve(reply({}, 201))
    await flushPromises()
  })

  it('exige los campos y declara los mínimos del backend', async () => {
    const { wrapper } = await mountView(RegisterView)
    await click(wrapper, 'Crear cuenta')
    expect(server.calls).toHaveLength(0)
    expect(field(wrapper, 'Contraseña').attributes('minlength')).toBe('12')
    expect(field(wrapper, 'Nombre de usuario público').attributes('minlength')).toBe('3')
  })

  it('enlaza a login', async () => {
    const { wrapper } = await setup()
    expect(link(wrapper, 'Entra').attributes('href')).toBe('/login')
  })
})
