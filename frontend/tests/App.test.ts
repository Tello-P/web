import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { getActivePinia, type Pinia } from 'pinia'
import App from '../src/App.vue'
import { useAuthStore } from '../src/stores/auth'
import { collection, reply } from './support/server'
import { server } from './support/context'
import { makeToken } from './support/session'
import { button, click, link, page, pageText, stubRouter } from './support/mount'

function mountApp(path = '/') {
  const router = stubRouter()
  router.push(path)
  return mount(App, { attachTo: document.body, global: { plugins: [getActivePinia() as Pinia, router] } })
}

const nav = () => page().findAll('nav a, nav button').map((e) => e.text())

describe('arranque', () => {
  it('espera a restaurar la sesión antes de pintar nada', async () => {
    const refresh = server.hold('POST /token/refresh')
    mountApp()
    await flushPromises()
    expect(pageText()).toBe('Cargando…')

    refresh.resolve(reply({ token: makeToken() }))
    await flushPromises()
    expect(pageText()).not.toContain('Cargando…')
    expect(useAuthStore().isAuthenticated).toBe(true)
  })
})

describe('navegación', () => {
  it('anónimo: explorar, registro y entrada', async () => {
    server.on('POST /token/refresh', reply(null, 401)).on('POST /logout', reply(null, 204))
    mountApp()
    await flushPromises()
    expect(nav()).toEqual(['Explorar', 'Crear cuenta', 'Entrar'])
  })

  it('usuario: contribuir, cuenta y salir, sin administración', async () => {
    server.on('POST /token/refresh', reply({ token: makeToken() }))
    mountApp()
    await flushPromises()
    expect(nav()).toEqual(['Explorar', 'Contribuir', 'ana@udp.test', 'Salir'])
  })

  it('admin: además, las cuatro secciones de administración', async () => {
    server.on('POST /token/refresh', reply({ token: makeToken(['ROLE_USER', 'ROLE_ADMIN'], 'admin') }))
    mountApp()
    await flushPromises()
    expect(nav()).toEqual(['Explorar', 'Contribuir', 'Catálogo', 'Moderación', 'Denuncias', 'RGPD', 'admin', 'Salir'])
    expect(link(page(), 'RGPD').attributes('href')).toBe('/admin/data-requests')
  })

  it('salir cierra la sesión y vuelve al menú anónimo', async () => {
    server.on('POST /token/refresh', reply({ token: makeToken() })).on('POST /logout', reply(null, 204))
    mountApp()
    await flushPromises()
    await click(page(), 'Salir')
    expect(server.callsTo('POST /logout')).toHaveLength(1)
    expect(nav()).toEqual(['Explorar', 'Crear cuenta', 'Entrar'])
  })
})

// La aplicación entera, con main.ts, el router real y la URL del navegador.
describe('aplicación completa', () => {
  async function boot(path: string) {
    vi.resetModules()
    window.history.replaceState(null, '', path)
    document.body.innerHTML = '<div id="app"></div>'
    const { http } = await import('../src/api/http')
    server.install(http)
    const { default: router } = await import('../src/router')
    await import('../src/main')
    // Las vistas se cargan con import(): no basta con vaciar microtareas.
    await vi.waitFor(() => expect(document.querySelector('main h1')).not.toBeNull())
    await flushPromises()
    return router
  }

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

  // BUG router/index.ts + App.vue: el guard decide antes de que termine
  // tryRestoreSession(), así que F5 en una ruta privada acaba en /login con la
  // sesión ya restaurada.
  it.fails('recargar en una ruta privada con cookie válida no pide login', async () => {
    const router = await boot('/settings')
    expect(router.currentRoute.value.name).toBe('settings')
  })

  // BUG App.vue: "Salir" no navega; la vista privada sigue en pantalla.
  it.fails('salir desde una ruta privada la abandona', async () => {
    const router = await boot('/')
    await router.push('/settings')
    await vi.waitFor(() => expect(pageText()).toContain('Configuración de cuenta'))
    await flushPromises()
    await button(page(), 'Salir').trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.name).not.toBe('settings')
  })
})
