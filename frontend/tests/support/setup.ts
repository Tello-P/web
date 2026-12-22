import { afterEach, beforeEach, expect, vi } from 'vitest'
import { config, enableAutoUnmount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { http } from '../../src/api/http'
import { resetContext, server, uncaught } from './context'

// jsdom no trae ResizeObserver, scrollIntoView, scrollTo ni matchMedia. Por defecto, pantalla ancha.
globalThis.ResizeObserver = class { observe() {} unobserve() {} disconnect() {} }
Element.prototype.scrollIntoView = () => {}
window.scrollTo = () => {}
window.matchMedia = ((query: string) => ({ matches: true, media: query })) as typeof window.matchMedia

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
afterEach(() => {
  vi.useRealTimers()
  document.body.innerHTML = ''
  sessionStorage.clear()
  expect(server.unexpected, 'peticiones sin respuesta preparada').toEqual([])
  expect(uncaught, 'errores sin capturar en componentes').toEqual([])
  expect(warnings, 'avisos de Vue').toEqual([])
})

enableAutoUnmount(afterEach)

// Se registra el último para correr antes del desmontaje.
afterEach(() => {
  const orphans = [...document.querySelectorAll('label')].filter((l) => !l.control).map((l) => l.textContent)
  expect(orphans, 'etiquetas sin control asociado').toEqual([])
})
