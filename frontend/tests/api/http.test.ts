import { beforeEach, describe, expect, it, vi } from 'vitest'
import type { AxiosError } from 'axios'
import { getAll, http, registerAuthHooks } from '../../src/api/http'
import { collection, networkError, reply } from '../support/server'
import { server } from '../support/context'

let token: string | null
const onRefresh = vi.fn<() => Promise<string>>()
const onAuthFailure = vi.fn()

beforeEach(() => {
  token = 'viejo'
  onRefresh.mockReset().mockImplementation(async () => (token = 'nuevo'))
  onAuthFailure.mockReset()
  registerAuthHooks({ getAccessToken: () => token, onRefresh, onAuthFailure })
})

const authorizations = () => server.calls.map((c) => c.headers.Authorization)
const rejection = (p: Promise<unknown>) => p.then(
  () => { throw new Error('debía fallar') },
  (e: AxiosError) => e,
)

describe('petición', () => {
  it('usa la base configurada, cookies y JSON-LD', async () => {
    server.on('POST /api/x', reply({}))
    await http.post('/api/x', { a: 1 })

    const { config, headers, body } = server.calls[0]
    expect(config.baseURL).toBe('http://api.test')
    expect(config.withCredentials).toBe(true)
    expect(headers.Accept).toBe('application/ld+json')
    expect(headers['Content-Type']).toBe('application/ld+json')
    expect(body).toEqual({ a: 1 })
  })

  it('añade el token como Bearer', async () => {
    server.on('GET /api/x', reply({}))
    await http.get('/api/x')
    expect(authorizations()).toEqual(['Bearer viejo'])
  })

  it('sin sesión no manda Authorization', async () => {
    token = null
    server.on('GET /api/x', reply({}))
    await http.get('/api/x')
    expect(server.calls[0].headers).not.toHaveProperty('Authorization')
  })

  it('lee el token en cada petición', async () => {
    server.on('GET /api/x', reply({}))
    await http.get('/api/x')
    token = 'otro'
    await http.get('/api/x')
    expect(authorizations()).toEqual(['Bearer viejo', 'Bearer otro'])
  })
})

describe('401', () => {
  it('refresca y repite la petición con el token nuevo', async () => {
    server.sequence('GET /api/x', reply(null, 401), reply({ ok: true }))
    const { data } = await http.get('/api/x')

    expect(data).toEqual({ ok: true })
    expect(onRefresh).toHaveBeenCalledOnce()
    expect(authorizations()).toEqual(['Bearer viejo', 'Bearer nuevo'])
    expect(onAuthFailure).not.toHaveBeenCalled()
  })

  it('la repetición conserva método, parámetros, cuerpo y cabeceras', async () => {
    server.sequence('PATCH /api/x', reply(null, 401), reply({}))
    await http.patch('/api/x', { nombre: 'ñ' }, {
      params: { p: 1 }, headers: { 'Content-Type': 'application/merge-patch+json' },
    })

    const [first, second] = server.calls
    expect(second.body).toEqual({ nombre: 'ñ' })
    expect(second.config.data).toBe(first.config.data)
    expect(second.params).toEqual({ p: 1 })
    expect(second.headers['Content-Type']).toBe('application/merge-patch+json')
  })

  it('las peticiones paralelas comparten un único refresco', async () => {
    let finish!: (t: string) => void
    onRefresh.mockImplementation(() => new Promise((r) => { finish = (t) => { token = t; r(t) } }))
    for (const u of ['a', 'b', 'c']) server.sequence(`GET /api/${u}`, reply(null, 401), reply(u))

    const all = Promise.all(['a', 'b', 'c'].map((u) => http.get(`/api/${u}`)))
    await vi.waitFor(() => expect(onRefresh).toHaveBeenCalled())
    finish('nuevo')

    expect((await all).map((r) => r.data)).toEqual(['a', 'b', 'c'])
    expect(onRefresh).toHaveBeenCalledOnce()
    expect(authorizations().slice(3)).toEqual(Array(3).fill('Bearer nuevo'))
  })

  it('un 401 posterior vuelve a refrescar: la promesa no queda guardada', async () => {
    server.sequence('GET /api/x', reply(null, 401), reply(1), reply(null, 401), reply(2))
    await http.get('/api/x')
    await http.get('/api/x')
    expect(onRefresh).toHaveBeenCalledTimes(2)
  })

  it('también se puede refrescar tras un refresco fallido', async () => {
    onRefresh.mockRejectedValueOnce(new Error('caducado'))
    server.sequence('GET /api/x', reply(null, 401), reply(null, 401), reply('ok'))
    await expect(http.get('/api/x')).rejects.toThrow('caducado')
    await expect(http.get('/api/x')).resolves.toMatchObject({ data: 'ok' })
  })

  it('solo reintenta una vez', async () => {
    server.on('GET /api/x', reply(null, 401))
    const error = await rejection(http.get('/api/x'))

    expect(error.response?.status).toBe(401)
    expect(server.calls).toHaveLength(2)
    expect(onRefresh).toHaveBeenCalledOnce()
  })

  it('no refresca por un 401 del propio refresco', async () => {
    server.on('POST /token/refresh', reply(null, 401))
    const error = await rejection(http.post('/token/refresh'))

    expect(error.response?.status).toBe(401)
    expect(server.calls).toHaveLength(1)
    expect(onRefresh).not.toHaveBeenCalled()
    expect(onAuthFailure).not.toHaveBeenCalled()
  })

  it('si el refresco falla avisa y propaga el error', async () => {
    const cause = new Error('refresh caducado')
    onRefresh.mockRejectedValue(cause)
    server.on('GET /api/x', reply(null, 401))

    await expect(http.get('/api/x')).rejects.toBe(cause)
    expect(onAuthFailure).toHaveBeenCalledOnce()
    expect(server.calls).toHaveLength(1)
  })

  it('un refresco fallido rechaza todas las peticiones paralelas', async () => {
    onRefresh.mockRejectedValue(new Error('refresh caducado'))
    server.on('GET /api/a', reply(null, 401)).on('GET /api/b', reply(null, 401))

    const results = await Promise.allSettled([http.get('/api/a'), http.get('/api/b')])
    expect(results.map((r) => r.status)).toEqual(['rejected', 'rejected'])
    expect(onRefresh).toHaveBeenCalledOnce()
  })

  it('un fallo de la petición repetida no cierra la sesión', async () => {
    server.sequence('GET /api/x', reply(null, 401), reply(null, 500))
    const error = await rejection(http.get('/api/x'))
    expect(error.response?.status).toBe(500)
    expect(onAuthFailure).not.toHaveBeenCalled()
  })

  it.each(['/login', '/logout'])('un 401 de %s no lanza un refresco', async (route) => {
    server.on(`POST ${route}`, reply(null, 401))
    await rejection(http.post(route, {}))
    expect(onRefresh).not.toHaveBeenCalled()
  })
})

describe('otros errores', () => {
  it.each([400, 403, 404, 409, 422, 429, 500])('un %i se propaga sin refrescar', async (status) => {
    server.on('GET /api/x', reply({ detail: 'motivo' }, status))
    const error = await rejection(http.get('/api/x'))

    expect(error.response).toMatchObject({ status, data: { detail: 'motivo' } })
    expect(server.calls).toHaveLength(1)
    expect(onRefresh).not.toHaveBeenCalled()
  })

  it('un fallo de red se propaga sin refrescar', async () => {
    server.on('GET /api/x', networkError())
    const error = await rejection(http.get('/api/x'))
    expect(error.response).toBeUndefined()
    expect(onRefresh).not.toHaveBeenCalled()
  })
})

describe('getAll', () => {
  const page = (member: number[], next?: string) =>
    reply({ ...collection(member), view: { '@id': '/api/x?page=1', '@type': 'PartialCollectionView', ...(next && { next }) } })

  it('sin paginar, una petición con sus filtros', async () => {
    server.on('GET /api/x', reply(collection([1, 2])))
    await expect(getAll('/api/x', { grado: 'd1' })).resolves.toEqual([1, 2])
    expect(server.calls.map((c) => c.params)).toEqual([{ grado: 'd1' }])
  })

  it('sigue los enlaces tal cual, sin repetir los filtros', async () => {
    server
      .on('GET /api/x', page([1, 2], '/api/x?grado=d1&page=2'))
      .on('GET /api/x?grado=d1&page=2', page([3], '/api/x?grado=d1&page=3'))
      .on('GET /api/x?grado=d1&page=3', page([4]))
    await expect(getAll('/api/x', { grado: 'd1' })).resolves.toEqual([1, 2, 3, 4])
    expect(server.calls.map((c) => c.params)).toEqual([{ grado: 'd1' }, {}, {}])
  })

  it('si falla una página no da la lista por completa', async () => {
    server.on('GET /api/x', page([1], '/api/x?page=2')).on('GET /api/x?page=2', reply(null, 500))
    const error = await rejection(getAll('/api/x'))
    expect(error.response?.status).toBe(500)
  })

  it('un enlace en bucle se corta y deja constancia', async () => {
    const warn = vi.spyOn(console, 'warn').mockImplementation(() => {})
    server.on('GET /api/x', page([1], '/api/x'))
    await expect(getAll('/api/x')).resolves.toHaveLength(100)
    expect(warn).toHaveBeenCalledOnce()
    warn.mockRestore()
  })
})

it('sin store registrado, un 401 falla sin bucles', async () => {
  vi.resetModules()
  const fresh = await import('../../src/api/http')
  server.install(fresh.http)
  server.on('GET /api/x', reply(null, 401))

  await expect(fresh.http.get('/api/x')).rejects.toThrow('Auth no inicializado')
  expect(server.calls).toHaveLength(1)
  expect(server.calls[0].headers).not.toHaveProperty('Authorization')
})
