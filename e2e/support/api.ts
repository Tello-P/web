import { expect, type APIRequestContext, type APIResponse } from '@playwright/test'
import { ADMIN, API_URL, PASSWORD } from './env'
import { waitForLink } from './mailpit'
import { letters, professorName, uid } from './unique'

export interface Credentials {
  email: string
  password: string
}

export interface Resource {
  '@id': string
  id: string
}
export type Named = Resource & { name: string }
export type Professor = Resource & {
  fullName: string
  status: string
  /** Nota pública: solo con alguna asignatura que llegue a 5. */
  rating?: { average: number; reviewCount: number }
}
/** La reseña como la ven su autor y los administradores. */
export type OwnReview = Resource & { publicId: string; status: string; scoreGlobal: number; updatedAt: string }
export interface PublicReview {
  publicId: string
  scoreGlobal: number
  likeCount: number
  reported: boolean
  tags: { id: string; name: string }[]
}
export interface SubjectSummary {
  professorSubject: string
  reviewCount: number
  published: boolean
  reported: boolean
  scores: { global: { average: number; distribution: number[] } } | null
  reply: { text: string; date: string } | null
}
export interface Summary {
  minReviews: number
  reported: boolean
  overall: { reviewCount: number; scores: NonNullable<SubjectSummary['scores']> } | null
  subjects: SubjectSummary[]
}
export interface QueueItem {
  type: string
  id: string
  reported: boolean
  reports: { id: string; reason: string; text?: string }[]
}

export type Method = 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE'

/** Cliente HTTP de la API: anónimo o con una cuenta. */
export class Api {
  private token: string | null = null

  constructor(
    readonly request: APIRequestContext,
    readonly credentials: Credentials | null = null,
  ) {}

  /** Respuesta en crudo, sin comprobar el estado. */
  async raw(method: Method, path: string, data?: unknown): Promise<APIResponse> {
    if (this.credentials && !this.token) await this.login()
    let res = await this.send(method, path, data)
    // El JWT dura 15 minutos y un worker puede vivir más.
    if (res.status() === 401 && this.credentials) {
      await this.login()
      res = await this.send(method, path, data)
    }
    return res
  }

  /** Con el token que ya tiene, sin volver a entrar si caduca. */
  withoutRetry(method: Method, path: string, data?: unknown): Promise<APIResponse> {
    return this.send(method, path, data)
  }

  async json<T>(method: Method, path: string, data?: unknown): Promise<T> {
    const res = await this.raw(method, path, data)
    expect(res.ok(), `${method} ${path} → ${res.status()} ${res.ok() ? '' : await res.text()}`).toBe(true)
    return res.status() === 204 ? (undefined as T) : ((await res.json()) as T)
  }

  /** Colección completa: la API pagina de 30 en 30. */
  async list<T>(path: string): Promise<T[]> {
    const items: T[] = []
    for (let next: string | undefined = path; next; ) {
      const page: { member: T[]; view?: { next?: string } } = await this.json('GET', next)
      items.push(...page.member)
      next = page.view?.next
    }
    return items
  }

  private async login(): Promise<void> {
    const res = await this.request.post(`${API_URL}/login`, { data: this.credentials })
    expect(res.status(), `login de ${this.credentials!.email}`).toBe(200)
    this.token = ((await res.json()) as { token: string }).token
  }

  private send(method: Method, path: string, data?: unknown): Promise<APIResponse> {
    return this.request.fetch(API_URL + path, {
      method,
      data: data === undefined ? undefined : JSON.stringify(data),
      headers: {
        Accept: 'application/ld+json',
        'Content-Type': method === 'PATCH' ? 'application/merge-patch+json' : 'application/ld+json',
        ...(this.token ? { Authorization: `Bearer ${this.token}` } : {}),
      },
    })
  }
}

export interface Student extends Credentials {
  id: string
  api: Api
}

/** Universidad propia de cada worker, con sus tres tipos de dominio. */
export interface Campus {
  university: Named & { acronym: string }
  domain: string
  alumni: string
  staff: string
}

export interface Course {
  professor: Professor
  subject: Named
  degree: Named
  university: Campus['university']
  /** Vínculo docente-asignatura, del que cuelgan las reseñas. */
  link: Resource
}

/** Con menos se avisa. Igual que ProfessorSubject::FEW_REVIEWS. */
export const MIN_REVIEWS = 5
export const SCORES = { scoreGlobal: 8, scoreDifficulty: 5, scoreWorkload: 6 }

/** Año en que empezó el curso actual (en septiembre). */
export function currentYear(): number {
  const now = new Date()
  return now.getMonth() >= 8 ? now.getFullYear() : now.getFullYear() - 1
}

const capital = (word: string) => word[0].toUpperCase() + word.slice(1)

/** Fábrica de datos únicos. */
export class Factory {
  readonly anonymous: Api
  readonly admin: Api
  private ownCampus?: Promise<Campus>
  private ownReviewers?: Promise<Student[]>

  constructor(readonly request: APIRequestContext) {
    this.anonymous = new Api(request)
    this.admin = new Api(request, ADMIN)
  }

  campus(): Promise<Campus> {
    return (this.ownCampus ??= this.newCampus())
  }

  async newCampus(): Promise<Campus> {
    const word = letters(8)
    const university = await this.admin.json<Campus['university']>('POST', '/api/universities', {
      name: `Universidad ${capital(word)}`,
      acronym: word.toUpperCase(),
    })
    const domain = async (name: string, kind: string) => {
      await this.admin.json('POST', '/api/university_domains', { domain: name, kind, university: university['@id'] })
      return name
    }
    return {
      university,
      domain: await domain(`${word}.test`, 'student'),
      alumni: await domain(`alumni.${word}.test`, 'alumni'),
      staff: await domain(`docentes.${word}.test`, 'staff'),
    }
  }

  async newCredentials(domain?: string): Promise<Credentials> {
    return { email: `e2e-${uid()}@${domain ?? (await this.campus()).domain}`, password: PASSWORD }
  }

  /** Alta sin verificar. */
  async registerUnverified(domain?: string): Promise<Credentials> {
    const user = await this.newCredentials(domain)
    await this.anonymous.json('POST', '/register', { email: user.email, plainPassword: user.password })
    return user
  }

  async student(domain?: string): Promise<Student> {
    const user = await this.registerUnverified(domain)
    const path = await waitForLink(this.request, user.email, 'verify-email')
    await this.anonymous.json('POST', '/verify-email', { token: new URLSearchParams(path.split('?')[1]).get('token') })
    const api = new Api(this.request, user)
    const { id } = await api.json<{ id: string }>('GET', '/api/me')
    return { ...user, id, api }
  }

  /** Las mismas cinco cuentas para llenar cualquier asignatura. */
  reviewers(): Promise<Student[]> {
    return (this.ownReviewers ??= Promise.all(Array.from({ length: MIN_REVIEWS }, () => this.student())))
  }

  async degree(by: Api = this.admin, university?: Resource): Promise<Named> {
    const parent = university ?? (await this.campus()).university
    return by.json<Named>('POST', '/api/degrees', {
      name: `Grado en ${capital(letters(10))}`,
      university: parent['@id'],
    })
  }

  async subject(degree: Resource, by: Api = this.admin): Promise<Named> {
    return by.json<Named>('POST', '/api/subjects', { name: capital(letters(12)), year: 2, degree: degree['@id'] })
  }

  /** Publicado si lo crea el admin; pendiente si lo crea un estudiante. */
  async professor(by: Api = this.admin, fullName = professorName()): Promise<Professor> {
    return by.json<Professor>('POST', '/api/professors', { fullName })
  }

  async link(professor: Resource, subject: Resource, by: Api = this.admin): Promise<Resource> {
    return by.json<Resource>('POST', '/api/professor_subjects', {
      professor: professor['@id'],
      subject: subject['@id'],
    })
  }

  /** Docente publicado con una asignatura propia y sin reseñas. */
  async course(fullName?: string, campus?: Campus): Promise<Course> {
    const { university } = campus ?? (await this.campus())
    const degree = await this.degree(this.admin, university)
    const [subject, professor] = await Promise.all([this.subject(degree), this.professor(this.admin, fullName)])
    return { university, degree, subject, professor, link: await this.link(professor, subject) }
  }

  async review(author: Student, link: Resource, overrides: Record<string, unknown> = {}): Promise<OwnReview> {
    return author.api.json<OwnReview>('POST', '/api/reviews', reviewBody(link, overrides))
  }

  /** Una reseña por nota, cada una de una cuenta distinta. */
  async fill(link: Resource, scores: number[], overrides: Record<string, unknown> = {}): Promise<OwnReview[]> {
    const authors = await this.reviewers()
    expect(scores.length).toBeLessThanOrEqual(authors.length)
    // De una en una: la nota del listado se suma en PHP y dos a la vez la descuadran (docs, sección 9).
    const reviews: OwnReview[] = []
    for (const [i, scoreGlobal] of scores.entries()) {
      reviews.push(await this.review(authors[i], link, { ...overrides, scoreGlobal }))
    }
    return reviews
  }

  /** Curso con las cinco reseñas que hacen falta para que se publique: media 8,0. */
  async published(fullName?: string): Promise<Course & { reviews: OwnReview[] }> {
    const course = await this.course(fullName)
    return { ...course, reviews: await this.fill(course.link, [7, 8, 9, 8, 8]) }
  }

  async getProfessor(id: string): Promise<Professor> {
    return this.admin.json<Professor>('GET', `/api/professors/${id}`)
  }

  async summary(professor: Resource): Promise<Summary> {
    return this.anonymous.json<Summary>('GET', `/api/professors/${professor.id}/summary`)
  }

  async reviewsOf(professor: Resource, api: Api = this.anonymous): Promise<PublicReview[]> {
    return api.list<PublicReview>(`/api/reviews?professor=${professor.id}`)
  }

  async report(target: Record<string, string>, extra: Record<string, unknown> = {}, by: Api = this.anonymous) {
    return by.json<Resource>('POST', '/api/reports', { reason: 'wrong_data', honeypot: '', ...target, ...extra })
  }

  /** Lo que hay en la cola de moderación sobre ese contenido. */
  async queued(id: string): Promise<QueueItem | undefined> {
    return (await this.admin.list<QueueItem>('/api/admin/moderation')).find((i) => i.id === id && i.type !== 'spike')
  }

  async moderate(kind: string, id: string, action: string): Promise<void> {
    await this.admin.json('POST', `/api/${kind}/${id}/moderate`, { action })
  }

  async dataRequest(type: string, professor: Resource | null) {
    const requesterEmail = `docente-${uid()}@correo.test`
    const requesterName = `Solicitante ${capital(letters(10))}`
    const { id } = await this.anonymous.json<Resource>('POST', '/api/data_requests', {
      subject: 'professor',
      type,
      requesterName,
      requesterEmail,
      message: 'Solicitud de la suite E2E',
      ...(professor ? { professor: professor['@id'] } : { about: 'Universidad de Pruebas' }),
      honeypot: '',
    })
    const token = (await waitForLink(this.request, requesterEmail, 'confirmar-solicitud')).split('token=')[1]
    await this.anonymous.json('POST', '/api/data_requests/confirm', { token })
    return { id, requesterEmail, requesterName }
  }
}

export const reviewBody = (link: Resource, overrides: Record<string, unknown> = {}) => ({
  professorSubject: link['@id'],
  ...SCORES,
  academicYear: currentYear(),
  attested: true,
  ...overrides,
})
