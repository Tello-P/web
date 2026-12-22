import { FakeServer } from './server'

// Estado por test; lo reinicia setup.ts.
export let server = new FakeServer()

/** Errores que un componente dejó escapar (en producción: consola y silencio). */
export const uncaught: unknown[] = []

export function resetContext(): void {
  server = new FakeServer()
  uncaught.length = 0
}
