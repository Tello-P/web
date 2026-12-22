import { test, expect } from '../support/fixtures'
import type { Api, Method } from '../support/api'
import { navigate, open, openAs } from '../support/ui'

const ADMIN_PAGES = ['/admin/catalog', '/admin/moderation', '/admin/reports', '/admin/data-requests']

for (const path of [...ADMIN_PAGES, '/contribute', '/settings']) {
  test(`un visitante en ${path} va al login y conserva el destino`, async ({ page }) => {
    await open(page, path)
    await expect(page).toHaveURL(`/login?redirect=${path}`)
    await expect(page.getByRole('heading', { name: 'Entrar' })).toBeVisible()
  })
}

test('un estudiante no ve ni abre las páginas de administración', async ({ page, make }) => {
  await openAs(page, await make.student(), '/')
  for (const name of ['Catálogo', 'Moderación', 'Denuncias', 'RGPD']) {
    await expect(page.getByRole('link', { name })).toHaveCount(0)
  }
  for (const path of ADMIN_PAGES) {
    await navigate(page, path)
    await expect(page).toHaveURL('/403')
    await expect(page.getByRole('heading', { name: 'Acceso denegado' })).toBeVisible()
    await navigate(page, '/')
  }
})

const NIL = '00000000-0000-7000-8000-000000000000'
type Call = [Method, string, unknown?]

const adminOnly = (
  id: Record<'professor' | 'university' | 'degree' | 'subject' | 'review' | 'user', string>,
): Call[] => [
  ['GET', '/api/admin/moderation'],
  ['GET', '/api/reports'],
  ['GET', '/api/data_requests'],
  ['GET', '/api/users'],
  ['POST', '/api/universities', { name: 'X', acronym: 'X', emailDomain: 'x.test' }],
  ['PUT', `/api/universities/${id.university}`, { name: 'X' }],
  ['DELETE', `/api/universities/${id.university}`],
  ['PUT', `/api/professors/${id.professor}`, { fullName: 'X' }],
  ['DELETE', `/api/professors/${id.professor}`],
  ['POST', `/api/professors/${id.professor}/moderate`, { action: 'hide' }],
  ['PUT', `/api/degrees/${id.degree}`, { name: 'X' }],
  ['DELETE', `/api/degrees/${id.degree}`],
  ['PUT', `/api/subjects/${id.subject}`, { name: 'X', year: 1 }],
  ['DELETE', `/api/subjects/${id.subject}`],
  ['POST', `/api/reviews/${id.review}/moderate`, { action: 'hide' }],
  ['POST', `/api/users/${id.user}/ban`, { action: 'ban' }],
  ['POST', `/api/reports/${NIL}/resolve`, { action: 'uphold' }],
  ['POST', `/api/data_requests/${NIL}/resolve`, { action: 'resolve' }],
  ['POST', '/api/review_tags', { name: 'X' }],
  // Propiedad: solo su dueño, tampoco otro estudiante.
  ['PATCH', `/api/users/${id.user}`, { username: 'ajeno' }],
  ['DELETE', `/api/users/${id.user}`],
]

async function statuses(api: Api, calls: Call[]): Promise<Record<string, number>> {
  const result: Record<string, number> = {}
  for (const [method, path, body] of calls) result[`${method} ${path}`] = (await api.raw(method, path, body)).status()
  return result
}

test('la API responde 401 al visitante y 403 al estudiante en todo lo de administración', async ({ make, seed }) => {
  const calls = adminOnly({
    professor: seed.course.professor.id,
    university: seed.course.university.id,
    degree: seed.course.degree.id,
    subject: seed.course.subject.id,
    review: seed.review.id,
    user: seed.author.id,
  })
  const all = (status: number) => Object.fromEntries(calls.map(([m, p]) => [`${m} ${p}`, status]))
  expect(await statuses(make.anonymous, calls)).toEqual(all(401))
  expect(await statuses(seed.reader.api, calls)).toEqual(all(403))
  // Nada ha cambiado.
  expect((await make.getProfessor(seed.course.professor.id)).status).toBe('published')
})

test('la API exige sesión para contribuir', async ({ make, seed }) => {
  const calls: Call[] = [
    ['GET', '/api/me'],
    ['GET', `/api/users/${seed.author.id}`],
    ['POST', '/api/degrees', { name: 'X', university: seed.course.university['@id'] }],
    ['POST', '/api/subjects', { name: 'X', year: 1, degree: seed.course.degree['@id'] }],
    ['POST', '/api/professors', { fullName: 'X' }],
    [
      'POST',
      '/api/professor_subjects',
      { professor: seed.course.professor['@id'], subject: seed.course.subject['@id'] },
    ],
    ['POST', `/api/reviews/${seed.review.id}/like`],
    ['POST', '/api/review_comments', { review: `/api/reviews/${seed.review.id}`, content: 'X' }],
    ['POST', '/api/reports', { reason: 'spam', professor: seed.course.professor['@id'] }],
    ['POST', '/password/change', { currentPassword: 'x', newPassword: 'x' }],
  ]
  expect(await statuses(make.anonymous, calls)).toEqual(Object.fromEntries(calls.map(([m, p]) => [`${m} ${p}`, 401])))
})

test('un estudiante no puede publicarse un profesor enviando el estado', async ({ make }) => {
  const student = await make.student()
  const created = await student.api.json<{ status: string }>('POST', '/api/professors', {
    fullName: 'Intento Publicado',
    status: 'published',
    needsReview: false,
    globalRatingCache: 10,
  })
  expect(created).toMatchObject({ status: 'pending', globalRatingCache: 0 })
})
