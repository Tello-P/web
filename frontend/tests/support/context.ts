import { FakeServer } from './server'

// Estado por test; lo reinicia setup.ts.
export let server = new FakeServer()

/** Errores que un componente dejó escapar (en producción: consola y silencio). */
export const uncaught: unknown[] = []

export function resetContext(): void {
  server = new FakeServer()
  uncaught.length = 0
}

/** Consume los errores escapados cuando el test los espera. */
export function takeUncaught(): unknown[] {
  return uncaught.splice(0)
}

/**
 * Recoge los rechazos que no pasan por Vue (setTimeout, promesas sueltas) y
 * que Vitest contaría como error de toda la ejecución.
 */
export async function trapRejections(run: () => Promise<unknown>): Promise<unknown[]> {
  const trapped: unknown[] = []
  const previous = process.listeners('unhandledRejection')
  process.removeAllListeners('unhandledRejection')
  process.on('unhandledRejection', (e) => { trapped.push(e) })
  try {
    await run()
    await new Promise((r) => setImmediate(r))
  } finally {
    process.removeAllListeners('unhandledRejection')
    previous.forEach((l) => process.on('unhandledRejection', l))
  }
  return trapped
}
