import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import SettingsView from '../../../src/views/user/SettingsView.vue'
import { useAuthStore } from '../../../src/stores/auth'
import { networkError, reply } from '../../support/server'
import { server } from '../../support/context'
import { button, click, fill, mountView, page, pageText } from '../../support/mount'

const me = { id: 'usr1', university: { id: 'u1', name: 'Universidad de Prueba', acronym: 'UDP' }, roles: ['ROLE_USER'] }
beforeEach(() => { server.on('GET /api/me', reply(me)) })
const open = () => mountView(SettingsView, { path: '/settings', session: 'user' })
const send = (name: string) => button(page(), name).trigger('submit').then(flushPromises)

it('dice de qué universidad es la cuenta, sin enseñar el correo', async () => {
  await open()
  expect(pageText()).toContain('Tu cuenta es de Universidad de Prueba.')
  expect(pageText()).not.toContain('@')
})

it('si no cargan los datos, se reintenta', async () => {
  server.on('GET /api/me', networkError())
  await open()
  server.on('GET /api/me', reply(me))
  await click(page(), 'Volver a intentarlo')
  expect(pageText()).toContain('Universidad de Prueba')
})

describe('contraseña', () => {
  const change = async () => { await fill(page(), 'Contraseña actual', 'vieja'); await fill(page(), 'Contraseña nueva', 'una frase larga'); await send('Cambiar contraseña') }
  it.each([
    [reply(null, 204), 'Contraseña cambiada.'], [reply({ errors: { currentPassword: 'La contraseña actual no es correcta.' } }, 403), 'La contraseña actual no es correcta.'],
    [networkError(), 'No se ha podido cambiar.'],
  ])('respuesta %#', async (answer, text) => {
    server.on('POST /password/change', answer)
    await open()
    await change()
    expect(server.bodies('POST /password/change')).toEqual([{ currentPassword: 'vieja', newPassword: 'una frase larga' }])
    expect(pageText()).toContain(text)
  })
})

describe('baja', () => {
  it('exige escribir BAJA', async () => {
    await open()
    await send('Dar de baja mi cuenta')
    expect(pageText()).toContain('Escribe BAJA para confirmarlo.')
    expect(server.callsTo('DELETE /api/users/usr1')).toHaveLength(0)
  })
  it('cierra la sesión, borra los borradores y vuelve a la portada; si falla, sigue dentro', async () => {
    sessionStorage.setItem('docentrate:borrador:usr1:ps1', '{}')
    server.on('POST /logout', reply(null, 204)).on('DELETE /api/users/usr1', networkError())
    const { router } = await open()
    await fill(page(), 'Escribe BAJA para confirmar', ' baja ')
    await send('Dar de baja mi cuenta')
    expect(pageText()).toContain('No se ha podido dar de baja.')
    expect(useAuthStore().isAuthenticated).toBe(true)
    server.on('DELETE /api/users/usr1', reply(null, 204))
    await send('Dar de baja mi cuenta')
    expect(router.currentRoute.value.name).toBe('home')
    expect(useAuthStore().isAuthenticated).toBe(false)
    expect(sessionStorage.getItem('docentrate:borrador:usr1:ps1')).toBeNull()
  })
})

describe('mis datos', () => {
  it('los descarga con la contraseña', async () => {
    const make = vi.fn(() => 'blob:x')
    vi.stubGlobal('URL', Object.assign(URL, { createObjectURL: make, revokeObjectURL: vi.fn() }))
    const saved = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => {})
    server.sequence('POST /api/me/export', reply({ errors: { password: 'La contraseña no es correcta.' } }, 403), reply({ cuenta: { id: 'usr1' } }))
    await open()
    await fill(page(), 'Tu contraseña', 'mal')
    await send('Descargar mis datos')
    expect(pageText()).toContain('La contraseña no es correcta.')
    expect(saved).not.toHaveBeenCalled()
    await fill(page(), 'Tu contraseña', 'bien')
    await send('Descargar mis datos')
    expect(saved).toHaveBeenCalledOnce()
    expect(pageText()).toContain('Descargado.')
    saved.mockRestore()
  })

  it('otra petición va unida a la cuenta', async () => {
    server.sequence('POST /api/data_requests', networkError(), reply({}, 201))
    await open()
    await send('Enviar petición')
    expect(pageText()).toContain('Elige qué necesitas.')
    await page().find('input[value=oposicion]').setValue()
    await fill(page(), 'Explícanoslo', ' No quiero avisos ')
    await send('Enviar petición')
    expect(pageText()).toContain('No se ha podido enviar.')
    await send('Enviar petición')
    expect(server.bodies('POST /api/data_requests')[1]).toEqual({ subject: 'account', type: 'oposicion', requesterName: '', requesterEmail: '', message: 'No quiero avisos', honeypot: '' })
    expect(pageText()).toContain('Recibida.')
  })
})
