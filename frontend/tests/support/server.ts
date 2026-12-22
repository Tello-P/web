import { AxiosError, type AxiosInstance, type AxiosResponse, type InternalAxiosRequestConfig } from 'axios'

// API falsa montada como adaptador de axios: los interceptores, la
// serialización y la composición de la URL son los de producción.

export interface Call {
  method: string
  url: string
  params: Record<string, unknown>
  body: unknown
  headers: Record<string, unknown>
  config: InternalAxiosRequestConfig
}

export interface Reply {
  status: number
  data?: unknown
}

type Handler = (call: Call) => Reply | Promise<Reply>

const NETWORK_ERROR = -1

export const reply = (data?: unknown, status = 200): Reply => ({ status, data })
export const networkError = (): Reply => ({ status: NETWORK_ERROR })

export function collection<T>(member: T[]) {
  return { '@context': '/api/contexts/X', '@id': '/api/x', '@type': 'Collection', totalItems: member.length, member }
}

export function deferred() {
  let resolve!: (r: Reply) => void
  const promise = new Promise<Reply>((r) => { resolve = r })
  return { promise, resolve }
}

export class FakeServer {
  readonly calls: Call[] = []
  readonly unexpected: string[] = []
  private handlers = new Map<string, Handler>()

  install(instance: AxiosInstance): void {
    instance.defaults.adapter = (config) => this.handle(config)
  }

  /** El último registro para una misma ruta sustituye al anterior. */
  on(route: string, handler: Handler | Reply): this {
    this.handlers.set(route, typeof handler === 'function' ? handler : () => handler)
    return this
  }

  /** Responde con cada elemento en orden y repite el último. */
  sequence(route: string, ...replies: Reply[]): this {
    let i = 0
    return this.on(route, () => replies[Math.min(i++, replies.length - 1)])
  }

  /** Deja la petición en el aire hasta llamar a resolve(). */
  hold(route: string) {
    const d = deferred()
    this.on(route, () => d.promise)
    return d
  }

  callsTo(route: string): Call[] {
    return this.calls.filter((c) => `${c.method} ${c.url}` === route)
  }

  bodies(route: string): unknown[] {
    return this.callsTo(route).map((c) => c.body)
  }

  private async handle(config: InternalAxiosRequestConfig): Promise<AxiosResponse> {
    const call: Call = {
      method: (config.method ?? 'get').toUpperCase(),
      url: config.url ?? '',
      params: { ...config.params },
      body: typeof config.data === 'string' ? JSON.parse(config.data) : config.data,
      headers: config.headers.toJSON(),
      config,
    }
    this.calls.push(call)
    // Un bucle de reintentos fallaría por bloqueo del worker, no por aserción.
    if (this.calls.length > 200) throw new Error('Demasiadas peticiones: ¿bucle?')

    const route = `${call.method} ${call.url}`
    const handler = this.handlers.get(route)
    if (!handler) {
      this.unexpected.push(route)
      throw new AxiosError(`Petición no prevista: ${route}`, 'ERR_UNEXPECTED', config)
    }

    const { status, data } = await handler(call)
    if (status === NETWORK_ERROR) throw new AxiosError('Network Error', AxiosError.ERR_NETWORK, config)

    // Copia: un JSON real nunca comparte referencias entre respuestas.
    const response: AxiosResponse = {
      status, data: structuredClone(data), statusText: '', headers: {}, config,
    }
    if (status >= 200 && status < 300) return response
    throw new AxiosError(`Request failed with status code ${status}`, undefined, config, undefined, response)
  }
}
