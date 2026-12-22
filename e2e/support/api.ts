import { expect, type APIRequestContext, type APIResponse } from '@playwright/test'
import { ADMIN, API_URL, EMAIL_DOMAIN, PASSWORD } from './env'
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
  reviewCount: number
  globalRatingCache: number
}
export type Review = Resource & {
  username: string
  userId: string
  scoreGlobal: number
  likeCount: number
  tags: { id: string; name: string }[]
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
  username: string
  id: string
  api: Api
}

export interface Course {
  professor: Professor
  subject: Named
  degree: Named
  university: Named
  /** IRI de la pareja profesor-asignatura. */
  link: string
}

export const REVIEW_SCORES = { scoreGlobal: 8, scoreDifficulty: 5, scoreWorkload: 6, scoreExamDifficulty: 7 }

// Universidades de AppFixtures sin grados propios.
const SPARE_UNIVERSITIES = 'UCM UAM UPM UB UPC US UV UGR USAL UNIZAR UPV UM UMA UA UC3M'.split(' ')

/** Fábrica de datos únicos por test. */
export class Factory {
  readonly anonymous: Api
  readonly admin: Api

  constructor(readonly request: APIRequestContext) {
    this.anonymous = new Api(request)
    this.admin = new Api(request, ADMIN)
  }

  newCredentials() {
    const username = `e2e-${uid()}`
    return { username, email: `${username}@${EMAIL_DOMAIN}`, password: PASSWORD }
  }

  /** Alta sin verificar. */
  async registerUnverified() {
    const user = this.newCredentials()
    await this.anonymous.json('POST', '/register', {
      email: user.email,
      username: user.username,
      plainPassword: user.password,
    })
    return user
  }

  async student(): Promise<Student> {
    const user = await this.registerUnverified()
    const path = await waitForLink(this.request, user.email, 'verify-email')
    await this.anonymous.json('POST', '/verify-email', { token: new URLSearchParams(path.split('?')[1]).get('token') })
    const api = new Api(this.request, { email: user.email, password: user.password })
    const { id } = await api.json<{ id: string }>('GET', '/api/me')
    return { ...user, id, api }
  }

  /**
   * Universidad de fixtures al azar: repartir los grados de prueba evita que
   * el desplegable de una sola crezca con cada pasada.
   */
  async anyUniversity(): Promise<Named> {
    const spares = (await this.anonymous.list<Named & { acronym: string }>('/api/universities')).filter((u) =>
      SPARE_UNIVERSITIES.includes(u.acronym),
    )
    expect(spares.length, 'universidades de AppFixtures').toBeGreaterThan(0)
    return spares[Math.floor(Math.random() * spares.length)]
  }

  async degree(university?: Named): Promise<{ university: Named; degree: Named }> {
    const parent = university ?? (await this.anyUniversity())
    const degree = await this.admin.json<Named>('POST', '/api/degrees', {
      name: `Grado ${letters(10)}`,
      university: parent['@id'],
    })
    return { university: parent, degree }
  }

  async subject(degree: Named): Promise<Named> {
    return this.admin.json<Named>('POST', '/api/subjects', {
      name: `Asignatura ${letters(10)}`,
      year: 2,
      degree: degree['@id'],
    })
  }

  /** Publicado si lo crea el admin; pendiente si lo crea un estudiante. */
  async professor(by: Api = this.admin, fullName = professorName()): Promise<Professor> {
    return by.json<Professor>('POST', '/api/professors', { fullName })
  }

  async link(professor: Resource, subject: Resource, by: Api = this.admin): Promise<string> {
    const created = await by.json<Resource>('POST', '/api/professor_subjects', {
      professor: professor['@id'],
      subject: subject['@id'],
    })
    return created['@id']
  }

  /** Profesor publicado con una asignatura propia. */
  async course(fullName?: string): Promise<Course> {
    const { university, degree } = await this.degree()
    const subject = await this.subject(degree)
    const professor = await this.professor(this.admin, fullName)
    return { university, degree, subject, professor, link: await this.link(professor, subject) }
  }

  async review(author: Student, link: string, overrides: Record<string, unknown> = {}): Promise<Review> {
    return author.api.json<Review>('POST', '/api/reviews', { professorSubject: link, ...REVIEW_SCORES, ...overrides })
  }

  async tag(): Promise<Named> {
    return this.admin.json<Named>('POST', '/api/review_tags', { name: `Etiqueta ${letters(10)}` })
  }

  async getProfessor(id: string): Promise<Professor> {
    return this.admin.json<Professor>('GET', `/api/professors/${id}`)
  }

  async reviewsOf(professor: Resource): Promise<Review[]> {
    return this.anonymous.list<Review>(`/api/reviews?professor=${professor.id}`)
  }

  async dataRequest(professor: Resource | null, type = 'supresion') {
    return this.anonymous.json<Resource & { requesterName: string; status: string }>('POST', '/api/data_requests', {
      type,
      requesterName: `Solicitante ${letters(8)}`,
      requesterEmail: `${uid()}@${EMAIL_DOMAIN}`,
      message: 'Solicitud creada por la suite E2E',
      professor: professor?.['@id'] ?? null,
      honeypot: '',
    })
  }
}
