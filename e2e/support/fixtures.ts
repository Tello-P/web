import { test as base, expect, request as requestFactory, type BrowserContext, type Page } from '@playwright/test'
import { Factory, type Course, type Review, type Student } from './api'

export interface Seed {
  course: Course
  review: Review
  author: Student
  /** Otra cuenta, sin reseñas. */
  reader: Student
}

/** Errores de consola y excepciones: hacen fallar cualquier test que no los declare. */
export class ErrorGuard {
  private readonly errors: string[] = []
  private readonly allowed: RegExp[] = [
    // Un visitante no tiene cookie de refresco: el 401 del arranque es normal.
    /status of 401 .*\/token\/refresh$/,
    // Peticiones en curso canceladas al recargar o navegar (Firefox y WebKit).
    /excepción: Request aborted$/,
    /due to access control checks/,
  ]

  watch(context: BrowserContext): void {
    context.on('page', (page) => {
      page.on('pageerror', (e) => this.errors.push(`excepción: ${e.message}`))
      page.on('console', (m) => {
        if (m.type() === 'error') this.errors.push(`${m.text()} ${m.location().url}`.trim())
      })
    })
  }

  /** Declara un error que el propio test provoca, p. ej. /409.*\/api\/reviews/. */
  allow(...patterns: RegExp[]): void {
    this.allowed.push(...patterns)
  }

  unexpected(): string[] {
    return this.errors.filter((e) => !this.allowed.some((p) => p.test(e)))
  }
}

async function fixMinimumScale(context: BrowserContext): Promise<void> {
  await context.addInitScript(() => {
    document.addEventListener('DOMContentLoaded', () => {
      const meta = document.querySelector<HTMLMetaElement>('meta[name=viewport]')
      if (meta && !meta.content.includes('minimum-scale')) meta.content += ', minimum-scale=1'
    })
  })
}

interface TestFixtures {
  guard: ErrorGuard
  make: Factory
  /** Segunda ventana, en otro contexto, para el administrador. */
  adminPage: Page
}
interface WorkerFixtures {
  workerMake: Factory
  seed: Seed
}

export const test = base.extend<TestFixtures, WorkerFixtures>({
  workerMake: [
    async ({}, use) => {
      const request = await requestFactory.newContext()
      await use(new Factory(request))
      await request.dispose()
    },
    { scope: 'worker' },
  ],

  make: async ({ workerMake }, use) => {
    await use(workerMake)
  },

  /** Datos de solo lectura compartidos por los barridos de páginas. */
  seed: [
    async ({ workerMake: make }, use) => {
      const [author, reader, course] = await Promise.all([make.student(), make.student(), make.course()])
      const review = await make.review(author, course.link, {
        explainsWell: true,
        examIsTest: false,
        repeatsOldExams: true,
        wrongAnswerPenalty: true,
        wrongAnswerPenaltyAmount: '1/3',
        extraPoints: true,
        reputationHard: true,
        takesAttendance: true,
        attendanceFrequency: 'a veces',
        allowsLateSubmissions: false,
      })
      // Que los paneles de administración no salgan vacíos: todos los estados.
      const [, rejected] = await Promise.all([
        make.professor(author.api),
        make.professor(author.api),
        make.dataRequest(course.professor),
        reader.api.json('POST', '/api/reports', { reason: 'spam', review: `/api/reviews/${review.id}` }),
      ])
      await make.admin.json('POST', `/api/professors/${rejected.id}/moderate`, { action: 'reject' })
      await use({ author, reader, course, review })
    },
    { scope: 'worker', timeout: 60_000 },
  ],

  // Si el contenido desborda (ver responsive.spec.ts), Chromium móvil aleja la
  // página y Playwright calcula mal dónde pulsar. Fijar la escala mínima lo
  // evita sin tocar el diseño; quitar cuando ninguna página desborde.
  page: async ({ page, isMobile }, use) => {
    if (isMobile) await fixMinimumScale(page.context())
    await use(page)
  },

  adminPage: async ({ browser, isMobile, guard }, use) => {
    const context = await browser.newContext()
    guard.watch(context)
    if (isMobile) await fixMinimumScale(context)
    await use(await context.newPage())
    await context.close()
  },

  guard: [
    async ({ context }, use) => {
      const guard = new ErrorGuard()
      guard.watch(context)
      await use(guard)
      expect(guard.unexpected(), 'errores de consola o excepciones sin capturar').toEqual([])
    },
    { auto: true },
  ],
})

export { expect }
