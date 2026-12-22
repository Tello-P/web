import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { collection, reply } from './support/server'
import { server } from './support/context'
import { makeToken } from './support/session'
import { button, click, link, page, pageText } from './support/mount'

// La aplicación entera, con main.ts, el router real y la URL del navegador.
async function start(path = '/') {
  vi.resetModules()
  window.history.replaceState(null, '', path)
  document.body.innerHTML = '<div id="app"></div>'
  const { http } = await import('../src/api/http')
  server.install(http)
  const { default: router } = await import('../src/router')
  await import('../src/main')
  await flushPromises()
  return router
}

// Las vistas se cargan con import(): no basta con vaciar microtareas.
async function rendered() {
  await vi.waitFor(() => expect(document.querySelector('main h1')).not.toBeNull())
  await flushPromises()
}

async function boot(path = '/') {
  const router = await start(path)
  await rendered()
  return router
}

const nav = () => page().findAll('nav a, nav button').map((e) => e.text())

describe('arranque', () => {
  it('espera a restaurar la sesión antes de pintar nada', async () => {
    const refresh = server.hold('POST /token/refresh')
    await start()
    expect(pageText()).toBe('Cargando…')

    refresh.resolve(reply({ token: makeToken() }))
    await rendered()
    expect(pageText()).not.toContain('Cargando…')
    expect(nav()).toContain('Salir')
  })

  it('restaura la sesión una sola vez aunque se navegue', async () => {
    server.on('POST /token/refresh', reply({ token: makeToken() })).on('GET /api/universities', reply(collection([])))
    const router = await boot()
    await router.push('/browse')
    await router.push('/')
    expect(server.callsTo('POST /token/refresh')).toHaveLength(1)
  })
})

describe('navegación', () => {
  it('anónimo: explorar, registro y entrada', async () => {
    server.on('POST /token/refresh', reply(null, 401)).on('POST /logout', reply(null, 204))
    await boot()
    expect(nav()).toEqual(['Explorar', 'Crear cuenta', 'Entrar'])
  })

  it('usuario: contribuir, cuenta y salir, sin administración', async () => {
    server.on('POST /token/refresh', reply({ token: makeToken() }))
    await boot()
    expect(nav()).toEqual(['Explorar', 'Contribuir', 'ana@udp.test', 'Salir'])
  })

  it('admin: además, las cuatro secciones de administración', async () => {
    server.on('POST /token/refresh', reply({ token: makeToken(['ROLE_USER', 'ROLE_ADMIN'], 'admin') }))
    await boot()
    expect(nav()).toEqual(['Explorar', 'Contribuir', 'Catálogo', 'Moderación', 'Denuncias', 'RGPD', 'admin', 'Salir'])
    expect(link(page(), 'RGPD').attributes('href')).toBe('/admin/data-requests')
  })

  it('salir cierra la sesión y vuelve al menú anónimo', async () => {
    server.on('POST /token/refresh', reply({ token: makeToken() })).on('POST /logout', reply(null, 204))
    await boot()
    await click(page(), 'Salir')
    expect(server.callsTo('POST /logout')).toHaveLength(1)
    expect(nav()).toEqual(['Explorar', 'Crear cuenta', 'Entrar'])
  })
})

describe('rutas y sesión', () => {
  beforeEach(() => {
    server
      .on('POST /token/refresh', reply({ token: makeToken() }))
      .on('POST /logout', reply(null, 204))
      .on('GET /api/me', reply({ '@id': '/api/users/1', id: '1', username: 'ana' }))
      .on('GET /api/universities', reply(collection([])))
  })

  it('arranca y muestra la portada', async () => {
    const router = await boot('/')
    expect(router.currentRoute.value.name).toBe('search')
    expect(pageText()).toContain('Descubre cómo son tus profes')
  })

  it('sin sesión, una ruta privada lleva a login', async () => {
    server.on('POST /token/refresh', reply(null, 401))
    const router = await boot('/settings')
    expect(router.currentRoute.value.fullPath).toBe('/login?redirect=/settings')
    expect(page().find('h1').text()).toBe('Entrar')
  })

  it('recargar en una ruta privada con cookie válida no pide login', async () => {
    const router = await boot('/settings')
    expect(router.currentRoute.value.name).toBe('settings')
  })

  it('recargar en administración con sesión de usuario es un acceso denegado', async () => {
    const router = await boot('/admin/reports')
    expect(router.currentRoute.value.name).toBe('forbidden')
  })

  it('salir desde una ruta privada la abandona sin esperar a la API', async () => {
    server.on('POST /logout', () => new Promise(() => {}))
    const router = await boot('/settings')
    await button(page(), 'Salir').trigger('click')
    await flushPromises()
    await vi.waitFor(() => expect(pageText()).toContain('Descubre cómo son tus profes'))
    expect(router.currentRoute.value.name).toBe('search')
  })

  it('salir desde una ruta pública no mueve de sitio', async () => {
    const router = await boot('/browse')
    await click(page(), 'Salir')
    expect(router.currentRoute.value.name).toBe('browse')
  })
})
