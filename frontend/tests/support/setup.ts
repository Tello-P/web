import { afterEach, beforeEach, expect, vi } from 'vitest'
import { config, enableAutoUnmount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { http } from '../../src/api/http'
import { resetContext, server, uncaught } from './context'

const warnings: string[] = []

config.global.config.errorHandler = (e) => { uncaught.push(e) }
config.global.config.warnHandler = (msg) => { warnings.push(msg) }

beforeEach(() => {
  resetContext()
  warnings.length = 0
  server.install(http)
  setActivePinia(createPinia())
})

// Se registra antes que el desmontaje: los afterEach corren en orden inverso.
afterEach(({ task }) => {
  vi.useRealTimers()
  document.body.innerHTML = ''
  // Un it.fails ya falla por su propia aserción; no hay nada más que exigir.
  if (task.fails) return
  expect(server.unexpected, 'peticiones sin respuesta preparada').toEqual([])
  expect(uncaught, 'errores sin capturar en componentes').toEqual([])
  expect(warnings, 'avisos de Vue').toEqual([])
})

enableAutoUnmount(afterEach)
