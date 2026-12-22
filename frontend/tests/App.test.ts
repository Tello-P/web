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

const nav = (name = 'Principal') => page().findAll(`header nav[aria-label="${name}"] a, header nav[aria-label="${name}"] button`).map((e) => e.text())

const STUDENT = ['Explorar', 'Mis reseñas', 'Proponer', 'Mi cuenta', 'Salir']
const NO_SESSION = reply(null, 401)

beforeEach(() => { server.on('GET /api/universities', reply(collection([]))).on('POST /logout', reply(null, 204)) })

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
    expect(nav()).toEqual(['Explorar', 'Soy docente', 'Entrar', 'Crear cuenta'])
  })

  it('estudiante: sus reseñas, proponer, cuenta y salir, sin administración', async () => {
    server.on('POST /token/refresh', reply({ token: makeToken() }))
    await boot()
    expect(nav()).toEqual(STUDENT)
    expect(nav('Administración')).toEqual([])
    // El correo es la llave de la cuenta: no se enseña.
    expect(pageText()).not.toContain('ana@udp.test')
  })

  it('admin: además, las secciones de administración', async () => {
    server.on('POST /token/refresh', reply({ token: makeToken(['ROLE_USER', 'ROLE_ADMIN'], 'admin') }))
    await boot()
    expect(nav()).toEqual(STUDENT)
    expect(nav('Administración')).toEqual(['Moderación', 'Denuncias', 'Solicitudes de datos', 'Catálogo', 'Personas'])
    expect(link(page(), 'Solicitudes de datos').attributes('href')).toBe('/admin/data-requests')
  })

  it('salir cierra la sesión y vuelve al menú anónimo', async () => {
    server.on('POST /token/refresh', reply({ token: makeToken() })).on('POST /logout', reply(null, 204))
    await boot()
    await click(page(), 'Salir')
    expect(server.callsTo('POST /logout')).toHaveLength(1)
    expect(nav()).toEqual(['Explorar', 'Soy docente', 'Entrar', 'Crear cuenta'])
  })
})

describe('rutas y sesión', () => {
  beforeEach(() => {
    server
      .on('POST /token/refresh', reply({ token: makeToken() }))
      .on('POST /logout', reply(null, 204))
      .on('GET /api/me', reply({ id: '1', roles: ['ROLE_USER'] }))
      .on('GET /api/universities', reply(collection([])))
  })

  it('arranca y muestra la portada', async () => {
    const router = await boot('/')
    expect(router.currentRoute.value.name).toBe('home')
    expect(pageText()).toContain('Cómo da clase quien te va a dar clase')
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
    await vi.waitFor(() => expect(pageText()).toContain('Cómo da clase quien te va a dar clase'))
    expect(router.currentRoute.value.name).toBe('home')
  })

  it('salir desde una ruta pública no mueve de sitio', async () => {
    const router = await boot('/browse')
    await click(page(), 'Salir')
    expect(router.currentRoute.value.name).toBe('browse')
  })
})

describe('al cambiar de página', () => {
  beforeEach(() => { server.on('POST /token/refresh', NO_SESSION) })

  it('el foco va al título de la nueva', async () => {
    const router = await boot('/')
    await router.push('/normas')
    await flushPromises()
    expect(document.activeElement).toBe(page().find('main h1').element)
    expect(document.activeElement?.textContent).toBe('Normas')
  })

  it('cambiar solo los filtros no mueve el foco', async () => {
    const router = await boot('/buscar')
    const input = page().find<HTMLInputElement>('main [role=combobox]').element
    input.focus()
    await router.push('/buscar?q=')
    await flushPromises()
    expect(document.activeElement).toBe(input)
  })

  it('atrás devuelve a la posición en la que se estaba; un enlace nuevo, arriba', async () => {
    const router = await start('/')
    await rendered()
    const scroll = router.options.scrollBehavior!
    const [home, rules] = [router.resolve('/'), router.resolve('/normas')] as unknown as Parameters<typeof scroll>[0][]
    const from = home as unknown as Parameters<typeof scroll>[1]
    vi.spyOn(document.documentElement, 'scrollHeight', 'get').mockReturnValue(5000)
    expect(await scroll(rules, from, { left: 0, top: 900 })).toEqual({ left: 0, top: 900 })
    expect(await scroll(rules, from, null)).toEqual({ top: 0 })
    expect(await scroll({ ...rules, hash: '#solicitud' }, from, null)).toEqual({ el: '#solicitud' })
    expect(await scroll(home, from, null)).toBe(false)
  })
})

describe('avisos', () => {
  beforeEach(() => { server.on('POST /token/refresh', NO_SESSION) })

  it('sin conexión se dice, y se retira al volver', async () => {
    await boot('/')
    window.dispatchEvent(new Event('offline'))
    await flushPromises()
    expect(pageText()).toContain('No tienes conexión.')
    window.dispatchEvent(new Event('online'))
    await flushPromises()
    expect(pageText()).not.toContain('No tienes conexión.')
  })

  it('si se ha desplegado otra versión, ofrece actualizar', async () => {
    await boot('/')
    window.dispatchEvent(new Event('vite:preloadError'))
    await flushPromises()
    expect(pageText()).toContain('Hay una versión nueva de la web.')
    expect(button(page(), 'Actualizar').exists()).toBe(true)
  })
})
