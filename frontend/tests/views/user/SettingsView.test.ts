import { beforeEach, describe, expect, it } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import SettingsView from '../../../src/views/user/SettingsView.vue'
import { useAuthStore } from '../../../src/stores/auth'
import { networkError, reply } from '../../support/server'
import { server } from '../../support/context'
import { button, click, field, fill, mountView, pageText } from '../../support/mount'

const me = { '@id': '/api/users/usr1', id: 'usr1', username: 'ana' }
const setup = async () => (await mountView(SettingsView, { path: '/settings', session: 'user' }))

beforeEach(() => { server.on('GET /api/me', reply(me)) })

describe('alias', () => {
  const PATCH = 'PATCH /api/users/usr1'
  const SAVE = 'Guardar cambios'

  it('parte del alias actual y solo deja guardar si cambia', async () => {
    const { wrapper } = await setup()
    expect(field(wrapper, 'Nombre de usuario').element.value).toBe('ana')
    expect(button(wrapper, SAVE).attributes('disabled')).toBeDefined()
    await fill(wrapper, 'Nombre de usuario', '    ')
    expect(button(wrapper, SAVE).attributes('disabled')).toBeDefined()
    await fill(wrapper, 'Nombre de usuario', 'ana2')
    expect(button(wrapper, SAVE).attributes('disabled')).toBeUndefined()
  })

  it('guarda el nuevo alias', async () => {
    server.on(PATCH, reply({ ...me, username: 'ana2' }))
    const { wrapper } = await setup()
    await fill(wrapper, 'Nombre de usuario', 'ana2')
    await click(wrapper, SAVE)
    expect(server.bodies(PATCH)).toEqual([{ username: 'ana2' }])
    expect(pageText()).toContain('Nombre de usuario actualizado correctamente.')
    expect(button(wrapper, SAVE).attributes('disabled')).toBeDefined()
  })

  it.each([
    ['422 con violaciones', reply({ detail: 'username: En uso', violations: [{ message: 'Ese alias ya está en uso.' }] }, 422), 'Ese alias ya está en uso.'],
    ['409 con detalle', reply({ detail: 'Conflicto de alias.' }, 409), 'Conflicto de alias.'],
    ['500', reply(null, 500), 'No se pudo actualizar el nombre de usuario.'],
  ])('%s', async (_, r, message) => {
    server.on(PATCH, r)
    const { wrapper } = await setup()
    await fill(wrapper, 'Nombre de usuario', 'ana2')
    await click(wrapper, SAVE)
    expect(pageText()).toContain(message)
    expect(pageText()).not.toContain('actualizado correctamente')
  })

  it('mientras guarda, bloquea el botón', async () => {
    const pending = server.hold(PATCH)
    const { wrapper } = await setup()
    await fill(wrapper, 'Nombre de usuario', 'ana2')
    await click(wrapper, SAVE)
    expect(button(wrapper, 'Guardando…').attributes('disabled')).toBeDefined()
    pending.resolve(reply(me))
    await flushPromises()
  })
})

describe('contraseña', () => {
  const CHANGE = 'POST /password/change'
  const SAVE = 'Cambiar contraseña'

  async function fillPasswords() {
    const m = await setup()
    await fill(m.wrapper, 'Contraseña actual', 'la-de-siempre')
    await fill(m.wrapper, 'Contraseña nueva', 'una-clave-larga')
    return m
  }

  it('exige las dos contraseñas', async () => {
    const { wrapper } = await setup()
    expect(button(wrapper, SAVE).attributes('disabled')).toBeDefined()
    await fill(wrapper, 'Contraseña nueva', 'una-clave-larga')
    expect(button(wrapper, SAVE).attributes('disabled')).toBeDefined()
  })

  it('la cambia y vacía los campos', async () => {
    server.on(CHANGE, reply(null, 204))
    const { wrapper } = await fillPasswords()
    await click(wrapper, SAVE)
    expect(server.bodies(CHANGE)).toEqual([{ currentPassword: 'la-de-siempre', newPassword: 'una-clave-larga' }])
    expect(pageText()).toContain('Contraseña actualizada.')
    expect(field(wrapper, 'Contraseña actual').element.value).toBe('')
    expect(field(wrapper, 'Contraseña nueva').element.value).toBe('')
  })

  it.each([
    ['403', reply({ errors: { currentPassword: 'x' } }, 403), 'La contraseña actual no es correcta.'],
    ['422', reply({ errors: { newPassword: 'Aparece en filtraciones.' } }, 422), 'Aparece en filtraciones.'],
    ['500', reply(null, 500), 'No se pudo cambiar la contraseña.'],
    ['red caída', networkError(), 'No se pudo cambiar la contraseña.'],
  ])('%s: mensaje propio, sin perder lo escrito', async (_, r, message) => {
    server.on(CHANGE, r)
    const { wrapper } = await fillPasswords()
    await click(wrapper, SAVE)
    expect(pageText()).toContain(message)
    expect(field(wrapper, 'Contraseña nueva').element.value).toBe('una-clave-larga')
  })

  it('mientras guarda, bloquea el botón', async () => {
    const pending = server.hold(CHANGE)
    const { wrapper } = await fillPasswords()
    await click(wrapper, SAVE)
    expect(button(wrapper, 'Guardando…').attributes('disabled')).toBeDefined()
    pending.resolve(reply(null, 204))
    await flushPromises()
  })
})

describe('baja', () => {
  const DELETE = 'DELETE /api/users/usr1'
  const CONFIRM = 'Dar de baja mi cuenta'

  it.each(['', 'baja', 'BAJA '])('no se activa con "%s"', async (text) => {
    const { wrapper } = await setup()
    await fill(wrapper, 'Escribe BAJA para confirmar', text)
    await click(wrapper, CONFIRM)
    expect(button(wrapper, CONFIRM).attributes('disabled')).toBeDefined()
    expect(server.callsTo(DELETE)).toHaveLength(0)
  })

  it('borra la cuenta, cierra sesión y va a la portada', async () => {
    server.on(DELETE, reply(null, 204)).on('POST /logout', reply(null, 204))
    const { wrapper, router } = await setup()
    await fill(wrapper, 'Escribe BAJA para confirmar', 'BAJA')
    await click(wrapper, CONFIRM)
    expect(server.callsTo(DELETE)).toHaveLength(1)
    expect(useAuthStore().isAuthenticated).toBe(false)
    expect(router.currentRoute.value.name).toBe('search')
  })

  it('si falla, avisa y mantiene la sesión', async () => {
    server.on(DELETE, reply(null, 500))
    const { wrapper, router } = await setup()
    await fill(wrapper, 'Escribe BAJA para confirmar', 'BAJA')
    await click(wrapper, CONFIRM)
    expect(pageText()).toContain('No se pudo dar de baja la cuenta.')
    expect(useAuthStore().isAuthenticated).toBe(true)
    expect(router.currentRoute.value.name).toBe('settings')
  })

  it('mientras borra, bloquea el botón', async () => {
    const pending = server.hold(DELETE)
    const { wrapper } = await setup()
    await fill(wrapper, 'Escribe BAJA para confirmar', 'BAJA')
    await click(wrapper, CONFIRM)
    expect(button(wrapper, 'Dando de baja…').attributes('disabled')).toBeDefined()
    pending.resolve(reply(null, 500))
    await flushPromises()
  })
})

describe('si /api/me falla', () => {
  beforeEach(() => { server.on('GET /api/me', reply(null, 500)) })

  it('no actúa sobre un usuario desconocido', async () => {
    const { wrapper } = await setup()
    await fill(wrapper, 'Nombre de usuario', 'ana2')
    await click(wrapper, 'Guardar cambios')
    await fill(wrapper, 'Escribe BAJA para confirmar', 'BAJA')
    await click(wrapper, 'Dar de baja mi cuenta')
    expect(server.calls.map((c) => c.method)).toEqual(['GET'])
  })

  it('lo dice, bloquea los botones y deja reintentar', async () => {
    const { wrapper } = await setup()
    await fill(wrapper, 'Escribe BAJA para confirmar', 'BAJA')
    expect(pageText()).toContain('No se pudieron cargar los datos de tu cuenta.')
    expect(button(wrapper, 'Dar de baja mi cuenta').attributes('disabled')).toBeDefined()

    server.on('GET /api/me', reply(me))
    await click(wrapper, 'Reintentar')
    expect(pageText()).not.toContain('No se pudieron cargar')
    expect(field(wrapper, 'Nombre de usuario').element.value).toBe('ana')
    expect(button(wrapper, 'Dar de baja mi cuenta').attributes('disabled')).toBeUndefined()
  })
})
