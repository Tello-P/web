import { test, expect } from '../support/fixtures'
import type { Api } from '../support/api'
import { open } from '../support/ui'

const EMAIL = /[\w.+-]+@[\w-]+(\.[\w-]+)+/g

/** Endpoints de lectura con datos de personas. */
function readable(ids: { professor: string; review: string; user: string }, role: 'anonymous' | 'student' | 'admin') {
  const paths = [
    '/api/universities',
    '/api/degrees',
    '/api/subjects',
    '/api/professors',
    `/api/professors/${ids.professor}`,
    '/api/professors/search?name=docente',
    `/api/professor_subjects?professor=${ids.professor}`,
    '/api/reviews?itemsPerPage=100',
    `/api/reviews?professor=${ids.professor}`,
    `/api/reviews/${ids.review}`,
    '/api/review_comments',
    '/api/review_tags',
  ]
  if (role !== 'anonymous') paths.push('/api/me', `/api/users/${ids.user}`)
  // Las solicitudes RGPD sí llevan el correo del solicitante, solo para el admin.
  if (role === 'admin') paths.push('/api/users', '/api/reports', '/api/admin/moderation')
  return paths
}

for (const role of ['anonymous', 'student', 'admin'] as const) {
  test(`ninguna respuesta de lectura contiene correos (${role})`, async ({ make, seed }) => {
    const { review, author, reader, course } = seed
    await reader.api.json('POST', '/api/review_comments', { review: `/api/reviews/${review.id}`, content: 'Hola' })
    const api: Api = { anonymous: make.anonymous, student: reader.api, admin: make.admin }[role]
    const leaks: string[] = []
    for (const path of readable({ professor: course.professor.id, review: review.id, user: author.id }, role)) {
      const res = await api.raw('GET', path)
      expect(res.status(), path).toBe(200)
      leaks.push(...((await res.text()).match(EMAIL) ?? []).map((email) => `${path}: ${email}`))
    }
    expect(leaks).toEqual([])
  })
}

test('las respuestas de escritura no devuelven correos ni contraseñas', async ({ make }) => {
  const user = make.newCredentials()
  const res = await make.anonymous.raw('POST', '/register', {
    email: user.email,
    username: user.username,
    plainPassword: user.password,
  })
  expect(await res.json()).toEqual({ username: user.username })
})

test('el HTML de la ficha no contiene el correo del autor', async ({ page, seed }) => {
  await open(page, `/professors/${seed.course.professor.id}`)
  await expect(page.getByText(seed.author.username)).toBeVisible()
  expect(await page.content()).not.toContain(seed.author.email)
})
