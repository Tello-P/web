import { test as base, expect, request as requestFactory, type BrowserContext, type Page } from '@playwright/test'
import { Factory, type Course, type OwnReview, type Resource, type Student } from './api'

export interface Seed {
  /** Docente con dos asignaturas publicadas, una sin llegar a 5 y una respuesta. */
  course: Course & { reviews: OwnReview[] }
  second: { subject: Resource & { name: string }; link: Resource }
  short: { subject: Resource & { name: string }; link: Resource }
  /** Docente con la ficha, una asignatura y una reseña denunciadas. */
  reported: Course & { reviews: OwnReview[] }
  /** Cuenta sin reseñas ni propuestas. */
  reader: Student
  /** Cuenta con reseñas y con una propuesta pendiente. */
  author: Student
  pending: Course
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

interface TestFixtures {
  guard: ErrorGuard
  make: Factory
  /** Segunda ventana, en otro contexto. */
  otherPage: Page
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

  /** Datos de solo lectura para los barridos de páginas: todos los estados. */
  seed: [
    async ({ workerMake: make }, use) => {
      const [reader, [author]] = await Promise.all([make.student(), make.reviewers()])
      const course = await make.published()
      const extra = async () => {
        const subject = await make.subject(course.degree)
        return { subject, link: await make.link(course.professor, subject) }
      }
      const [second, short] = [await extra(), await extra()]
      const answers = {
        explainsWell: true,
        accessible: false,
        examIsTest: true,
        wrongAnswerPenalty: true,
        attendance: 'essential',
        tags: (await make.anonymous.list<Resource>('/api/review_tags')).slice(0, 3).map((t) => t['@id']),
      }
      await make.fill(second.link, [3, 10, 6, 7, 1], answers)
      await make.fill(short.link, [5, 6])
      await make.admin.json('PUT', `/api/admin/professor_subjects/${course.link.id}/reply`, {
        text: 'Gracias por las reseñas.\nEste curso cambio las prácticas.',
      })

      const reported = await make.published()
      await make.report({ professor: reported.professor['@id'] })
      await make.report({ subject: reported.subject['@id'] })
      await make.report({ review: reported.reviews[0].publicId }, { reason: 'other', reasonOtherText: 'Texto privado' })

      const degree = await make.degree(author.api)
      const subject = await make.subject(degree, author.api)
      const professor = await make.professor(author.api)
      const link = await make.link(professor, subject, author.api)
      const pending = { professor, subject, degree, link, university: course.university }
      await make.dataRequest('replica', course.professor)

      await use({ course, second, short, reported, reader, author, pending })
    },
    { scope: 'worker', timeout: 90_000 },
  ],

  otherPage: async ({ browser, guard }, use) => {
    const context = await browser.newContext()
    guard.watch(context)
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
