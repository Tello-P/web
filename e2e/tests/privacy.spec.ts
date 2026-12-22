import { test, expect } from '../support/fixtures'
import type { Seed } from '../support/fixtures'
import type { Api } from '../support/api'
import { API_URL } from '../support/env'
import { open, openAs } from '../support/ui'
import type { Page } from '@playwright/test'

const EMAIL = /[\w.+-]+@[\w-]+(\.[\w-]+)+/g
const ISO_DATE = /\d{4}-\d{2}-\d{2}/g
/** Todo lo que una reseña puede decir en público. */
const PUBLIC_KEYS = [
  '@type', '@id', 'publicId', 'professorSubject', 'subject', 'scoreGlobal', 'scoreDifficulty', 'scoreWorkload',
  'academicYear', 'attendance', 'examIsTest', 'wrongAnswerPenalty', 'hasPartialExams', 'allowsMaterialInExam',
  'sharesSampleExams', 'examMatchesClass', 'explainsWell', 'accessible', 'gradesQuickly',
  'hasRecordedClassesOrOnlineMaterial', 'tags', 'likeCount', 'reported', 'likedByMe', 'mine',
] // prettier-ignore

/** Guarda el cuerpo de cada respuesta de la API que recibe la página. */
function record(page: Page) {
  const bodies: Promise<{ url: string; text: string }>[] = []
  page.on('response', (r) => {
    if (r.url().startsWith(API_URL) && r.request().method() !== 'OPTIONS')
      bodies.push(
        r.text().then(
          (text) => ({ url: r.url(), text }),
          () => ({ url: r.url(), text: '' }),
        ),
      )
  })
  return () => Promise.all(bodies)
}

/** Lo que identificaría a quien escribe o diría cuándo lo hizo. */
async function secrets({ course, second, reported }: Seed, reviewers: { id: string; email: string }[]) {
  expect(second.link.id).toBeTruthy()
  const internal = [...course.reviews, ...reported.reviews].map((r) => r.id)
  return [...internal, ...reviewers.flatMap((u) => [u.id, u.email])]
}

for (const role of ['visitante', 'otro estudiante'] as const) {
  test(`navegando como ${role} no llega autor, fecha ni id interno, ni por la red`, async ({ page, seed, make }) => {
    const { professor, university, degree, subject } = seed.course
    const hidden = await secrets(seed, await make.reviewers())
    const received = record(page)
    const pages = [
      '/',
      `/buscar?q=${encodeURIComponent(professor.fullName)}`,
      `/browse?universidad=${university.id}&grado=${degree.id}&asignatura=${subject.id}`,
      `/professors/${professor.id}`,
      `/professors/${professor.id}?asignatura=conjunto`,
      `/professors/${seed.reported.professor.id}`,
    ]
    let html = ''
    for (const path of pages) {
      if (role === 'visitante') await open(page, path)
      else await openAs(page, seed.reader, path)
      await page.waitForLoadState('networkidle')
      html += await page.content()
    }

    const bodies = (await received()).filter((b) => !/\/(login|token\/refresh|api\/me)$/.test(b.url))
    expect(bodies.filter((b) => b.url.includes('/api/reviews?')).length).toBeGreaterThan(2)
    for (const { url, text } of bodies) {
      for (const secret of hidden) expect(text, url).not.toContain(secret)
      expect(text.match(EMAIL), url).toBeNull()
      // La única fecha pública es el día de una respuesta del docente.
      expect(text.replace(/"reply":\{[^}]*\}/g, '').match(ISO_DATE), url).toBeNull()
    }
    for (const secret of hidden) expect(html).not.toContain(secret)
    expect(html.match(EMAIL)).toBeNull()
  })
}

test('una reseña pública solo tiene campos conocidos y su id no lleva la hora', async ({ make, seed }) => {
  for (const api of [make.anonymous, seed.reader.api]) {
    const list = await make.reviewsOf(seed.course.professor, api)
    expect(list).not.toHaveLength(0)
    for (const review of list) {
      expect(Object.keys(review).filter((k) => !PUBLIC_KEYS.includes(k))).toEqual([])
      // UUID v4; el v7 interno empieza por el instante de creación.
      expect(review.publicId).toMatch(/^[0-9a-f]{8}-[0-9a-f]{4}-4/)
      const one = await api.json<object>('GET', `/api/reviews/${review.publicId}`)
      expect(Object.keys(one).filter((k) => !PUBLIC_KEYS.includes(k) && k !== '@context')).toEqual([])
    }
  }
  // Con el id interno no se llega a nada.
  expect((await make.anonymous.raw('GET', `/api/reviews/${seed.course.reviews[0].id}`)).status()).toBe(404)
})

test('sin decir de quién, no se listan reseñas', async ({ make }) => {
  expect((await make.anonymous.raw('GET', '/api/reviews')).status()).toBe(400)
})

for (const role of ['anonymous', 'student', 'admin'] as const) {
  test(`ninguna lectura de la API contiene el correo de una cuenta (${role})`, async ({ make, seed }) => {
    const { professor, link } = seed.course
    const api: Api = { anonymous: make.anonymous, student: seed.reader.api, admin: make.admin }[role]
    const paths = [
      '/api/universities',
      `/api/degrees?university=${seed.course.university.id}`,
      `/api/subjects?degree=${seed.course.degree.id}`,
      '/api/professors',
      `/api/professors/${professor.id}`,
      `/api/professors/${professor.id}/summary`,
      `/api/professors/search?q=${encodeURIComponent(professor.fullName)}`,
      `/api/professor_subjects?professor=${professor.id}`,
      `/api/reviews?professor=${professor.id}`,
      `/api/reviews?professorSubject=${link.id}`,
      '/api/review_tags',
    ]
    if (role !== 'anonymous') paths.push('/api/me', '/api/me/reviews', '/api/me/proposals')
    // Las solicitudes de datos sí llevan el correo de quien escribe, solo para el admin.
    if (role === 'admin') {
      paths.push('/api/users', '/api/reports', '/api/admin/moderation', `/api/admin/reviews?professor=${professor.id}`)
      paths.push(`/api/users/${seed.author.id}`)
    }
    const leaks: string[] = []
    for (const path of paths) {
      const res = await api.raw('GET', path)
      expect(res.status(), path).toBe(200)
      leaks.push(...((await res.text()).match(EMAIL) ?? []).map((email) => `${path}: ${email}`))
    }
    expect(leaks).toEqual([])
  })
}

test('el correo de contacto de una denuncia no sale ni para el admin', async ({ make }) => {
  const professor = await make.professor()
  const contactEmail = 'quien-denuncia@correo.test'
  const report = await make.report({ professor: professor['@id'] }, { contactEmail })
  expect(JSON.stringify(report)).not.toContain(contactEmail)
  expect(JSON.stringify(await make.admin.json('GET', report['@id']))).not.toContain(contactEmail)
  expect(JSON.stringify(await make.queued(professor.id))).not.toContain(contactEmail)
})
