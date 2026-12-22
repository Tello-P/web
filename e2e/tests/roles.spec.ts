import { test, expect } from '../support/fixtures'
import type { Api, Method } from '../support/api'
import { ADMIN } from '../support/env'
import { menu, navigate, open, openAs } from '../support/ui'

const NIL = '00000000-0000-7000-8000-000000000000'
const ADMIN_PAGES = [
  '/admin/moderation',
  '/admin/reports',
  '/admin/data-requests',
  '/admin/catalog',
  '/admin/people',
  `/admin/professors/${NIL}`,
]
const PRIVATE = ['/mis-resenas', '/contribute', '/settings', `/resenar/${NIL}`, `/mis-resenas/${NIL}/editar`]

for (const path of [...ADMIN_PAGES, ...PRIVATE]) {
  test(`un visitante en ${path} va a entrar y conserva el destino`, async ({ page }) => {
    await open(page, path)
    await expect(page).toHaveURL(`/login?redirect=${path}`)
    await expect(page.getByRole('heading', { level: 1, name: 'Entrar' })).toBeVisible()
  })
}

test('un estudiante no ve ni abre las páginas de administración', async ({ page, seed }) => {
  await openAs(page, seed.reader, '/')
  await menu(page)
  await expect(page.getByRole('navigation', { name: 'Administración' })).toHaveCount(0)
  for (const path of ADMIN_PAGES) {
    await navigate(page, path)
    await expect(page).toHaveURL('/403')
    await open(page, path)
    await expect(page).toHaveURL('/403')
    await expect(page.getByRole('heading', { name: 'Esta zona es del equipo de moderación' })).toBeVisible()
    await navigate(page, '/')
  }
})

test('un administrador llega a cada panel desde su menú', async ({ page }) => {
  await openAs(page, ADMIN, '/')
  for (const name of ['Moderación', 'Denuncias', 'Solicitudes de datos', 'Catálogo', 'Personas']) {
    await (await menu(page, 'Administración')).getByRole('link', { name, exact: true }).click()
    await expect(page.getByRole('heading', { level: 1, name })).toBeVisible()
  }
})

type Call = [Method, string, unknown?]

async function statuses(api: Api, calls: Call[]): Promise<Record<string, number>> {
  const result: Record<string, number> = {}
  for (const [method, path, body] of calls) result[`${method} ${path}`] = (await api.raw(method, path, body)).status()
  return result
}
const all = (calls: Call[], status: number) => Object.fromEntries(calls.map(([m, p]) => [`${m} ${p}`, status]))

test('la API responde 401 al visitante y 403 al estudiante en todo lo de administración', async ({ make, seed }) => {
  const { professor, university, degree, subject, link, reviews } = seed.course
  const [tag] = await make.anonymous.list<{ '@id': string }>('/api/review_tags')
  const calls: Call[] = [
    ['GET', '/api/admin/moderation'],
    ['GET', `/api/admin/reviews?professor=${professor.id}`],
    ['GET', `/api/admin/professor_subjects/${link.id}/reply`],
    ['PUT', `/api/admin/professor_subjects/${link.id}/reply`, { text: 'X' }],
    ['DELETE', `/api/admin/professor_subjects/${link.id}/reply`],
    ['GET', '/api/reports'],
    ['POST', `/api/reports/${NIL}/resolve`, { action: 'uphold' }],
    ['GET', '/api/data_requests'],
    ['POST', `/api/data_requests/${NIL}/resolve`, { action: 'resolve' }],
    ['GET', '/api/users'],
    ['GET', `/api/users/${seed.author.id}`],
    ['DELETE', `/api/users/${seed.author.id}`],
    ['POST', `/api/users/${seed.author.id}/ban`, { action: 'ban' }],
    ['GET', '/api/university_domains'],
    ['POST', '/api/university_domains', { domain: 'x.test', kind: 'student', university: university['@id'] }],
    ['POST', '/api/universities', { name: 'X', acronym: 'X' }],
    ['PUT', university['@id'], { name: 'X', acronym: 'X' }],
    ['DELETE', university['@id']],
    ['PUT', degree['@id'], { name: 'X' }],
    ['DELETE', degree['@id']],
    ['PUT', subject['@id'], { name: 'X', year: 1 }],
    ['DELETE', subject['@id']],
    ['PUT', professor['@id'], { fullName: 'X' }],
    ['DELETE', professor['@id']],
    ['POST', `/api/professors/${professor.id}/moderate`, { action: 'hide' }],
    ['POST', `/api/degrees/${degree.id}/moderate`, { action: 'reject' }],
    ['POST', `/api/subjects/${subject.id}/moderate`, { action: 'reject' }],
    ['POST', `/api/professor_subjects/${link.id}/moderate`, { action: 'reject' }],
    ['POST', `/api/reviews/${reviews[0].id}/moderate`, { action: 'hide' }],
    ['POST', '/api/review_tags', { name: 'X' }],
    ['PUT', tag['@id'], { name: 'X' }],
    ['DELETE', tag['@id']],
  ]
  expect(await statuses(make.anonymous, calls)).toEqual(all(calls, 401))
  expect(await statuses(seed.reader.api, calls)).toEqual(all(calls, 403))
  // Nada ha cambiado.
  expect((await make.summary(professor)).overall).toMatchObject({ reviewCount: 10 })
})

test('la API exige sesión para lo propio y para contribuir', async ({ make, seed }) => {
  const { professor, subject, degree, university, reviews } = seed.course
  const calls: Call[] = [
    ['GET', '/api/me'],
    ['GET', '/api/me/reviews'],
    ['GET', '/api/me/proposals'],
    ['POST', '/api/degrees', { name: 'X', university: university['@id'] }],
    ['POST', '/api/subjects', { name: 'X', year: 1, degree: degree['@id'] }],
    ['POST', '/api/professors', { fullName: 'X' }],
    ['POST', '/api/professor_subjects', { professor: professor['@id'], subject: subject['@id'] }],
    ['POST', '/api/reviews', {}],
    ['POST', `/api/reviews/${reviews[0].publicId}/like`],
    ['POST', '/password/change', { currentPassword: 'x', newPassword: 'x' }],
  ]
  expect(await statuses(make.anonymous, calls)).toEqual(all(calls, 401))
})

test('las propuestas y las reseñas propias son solo las de quien pregunta', async ({ seed }) => {
  expect(await seed.reader.api.list('/api/me/reviews')).toEqual([])
  expect(await seed.reader.api.list('/api/me/proposals')).toEqual([])
  const mine = await seed.author.api.list<{ id: string }>('/api/me/reviews')
  expect(mine.map((r) => r.id)).toContain(seed.course.reviews[0].id)
})
