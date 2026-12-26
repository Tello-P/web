import { test, expect } from '../support/fixtures'
import { choose, field, open, openAs } from '../support/ui'
import type { Page } from '@playwright/test'

const tab = (page: Page, name: string) => page.getByRole('tab', { name })
const reviews = (page: Page) =>
  page.getByRole('listitem').filter({ has: page.getByRole('heading', { name: /^Curso/ }) })

test('la media sale desde la primera reseña, con aviso hasta que hay cinco', async ({ page, make }) => {
  const { professor, link } = await make.course()
  await open(page, `/professors/${professor.id}`)
  await expect(page.getByRole('heading', { name: 'Aún no hay reseñas' })).toBeVisible()
  await expect(page.getByRole('figure')).toHaveCount(0)
  // Una sola forma de reseñar.
  await expect(page.getByRole('link', { name: /reseña/i }).filter({ hasNotText: 'Mis' })).toHaveCount(1)

  await make.fill(link, [2])
  await page.reload()
  await expect(page.getByText(/Solo hay 1\s+reseña/)).toBeVisible()
  await expect(page.getByRole('figure').first()).toContainText(/2,0\s*\/\s*10/)
  await expect(reviews(page)).toHaveCount(1)

  const authors = await make.reviewers()
  for (const [i, scoreGlobal] of [9, 9, 10, 10].entries()) await make.review(authors[i + 1], link, { scoreGlobal })
  await page.reload()
  // (2 + 9 + 9 + 10 + 10) / 5
  await expect(page.getByRole('figure').first()).toContainText(/8,0\s*\/\s*10/)
  await expect(page.getByRole('figure').first()).toContainText(/5\s+estudiantes verificados/)
  await expect(page.getByText(/Solo hay/)).toHaveCount(0)
  await expect(reviews(page)).toHaveCount(5)
  expect((await make.summary(professor)).subjects[0].scores?.global).toEqual({
    average: 8,
    distribution: [0, 1, 0, 0, 0, 0, 0, 0, 2, 2],
  })
})

test('una reseña retirada responde igual que una inventada', async ({ make }) => {
  const { link } = await make.course()
  const [review] = await make.fill(link, [5])
  await make.moderate('reviews', review.id, 'hide')
  const reader = await make.student()
  for (const id of [review.publicId, '7e57ab1e-0000-4000-8000-000000000000']) {
    expect((await make.anonymous.raw('GET', `/api/reviews/${id}`)).status()).toBe(404)
    expect((await reader.api.raw('POST', `/api/reviews/${id}/like`)).status()).toBe(404)
    const report = { review: id, reason: 'wrong_data', honeypot: '' }
    expect((await make.anonymous.raw('POST', '/api/reports', report)).status()).toBe(404)
  }
})

test('«En conjunto» suma todas las asignaturas', async ({ page, seed, make }) => {
  const { professor, subject } = seed.course
  await open(page, `/professors/${professor.id}`)
  await expect(tab(page, seed.short.subject.name)).toContainText(/2\s+reseñas/)
  await tab(page, 'En conjunto').click()
  await expect(page).toHaveURL(/asignatura=conjunto/)
  const panel = page.getByRole('tabpanel', { name: 'En conjunto' })
  await expect(panel).toContainText(/12\s+reseñas de estudiantes verificados/)
  // (40 + 27 + 11) / 12
  await expect(panel.getByRole('figure').first()).toContainText(/6,5\s*\/\s*10/)

  const summary = await make.summary(professor)
  expect(summary.overall).toMatchObject({ reviewCount: 12 })
  expect(summary.subjects.find((s) => s.professorSubject === seed.short.link['@id'])).toMatchObject({
    reviewCount: 2,
    published: true,
  })
  await expect(field(page, 'Asignatura', panel).locator('option')).toHaveCount(4)
  await choose(field(page, 'Asignatura', panel), subject.name)
  await expect(panel.getByText('Has visto las 5')).toBeVisible()
})

test('cada asignatura tiene su pestaña y su dirección', async ({ page, seed }) => {
  await open(page, `/professors/${seed.course.professor.id}?asignatura=${seed.second.link.id}`)
  await expect(tab(page, seed.second.subject.name)).toHaveAttribute('aria-selected', 'true')
  const panel = page.getByRole('tabpanel', { name: seed.second.subject.name })
  await expect(panel.getByRole('figure').first()).toContainText(/5,4\s*\/\s*10/)
  await tab(page, seed.course.subject.name).click()
  await expect(page).toHaveURL(new RegExp(seed.course.link.id))
  await page.reload()
  await expect(tab(page, seed.course.subject.name)).toHaveAttribute('aria-selected', 'true')
})

test('el resumen cuenta respuestas, asistencia y etiquetas', async ({ page, seed }) => {
  await open(page, `/professors/${seed.course.professor.id}?asignatura=${seed.second.link.id}`)
  const panel = page.getByRole('tabpanel', { name: seed.second.subject.name })
  await expect(panel).toContainText(/5\s+de\s+5\s+dicen que explica bien/)
  await expect(panel).toContainText(/0\s+de\s+5\s+dicen que atiende bien las dudas/)
  await expect(panel).toContainText(/Hay clases grabadas o material en línea: nadie ha contestado/)
  await expect(panel.getByRole('listitem').filter({ hasText: /^Clases participativas\s*5$/ })).toBeVisible()
  // En móvil los demás grupos se abren al tocarlos.
  const attendance = panel.getByRole('button', { name: 'Ir a clase' })
  if (await attendance.isVisible()) await attendance.click()
  await expect(panel).toContainText(/5\s+de\s+5: imprescindible/)
})

test('más de una página de reseñas, sin repetir ninguna', async ({ page, make }) => {
  test.slow()
  const { professor, link } = await make.course()
  await make.fill(link, [1, 2, 3, 4, 5])
  const more = await Promise.all(Array.from({ length: 7 }, () => make.student()))
  for (const student of more) await make.review(student, link)
  await open(page, `/professors/${professor.id}`)
  await expect(reviews(page)).not.toHaveCount(0)
  const button = page.getByRole('button', { name: /^Ver \d+ más$/ })
  // En pantalla ancha salen de diez en diez; en móvil, primero cinco.
  while (await button.isVisible()) {
    const shown = await reviews(page).count()
    await button.click()
    await expect.poll(() => reviews(page).count()).toBeGreaterThan(shown)
  }
  await expect(reviews(page)).toHaveCount(12)
  await expect(page.getByText('Has visto las 12')).toBeVisible()
  const all = await make.reviewsOf(professor)
  expect(new Set(all.map((r) => r.publicId)).size).toBe(12)
})

test('se ordena por utilidad y por curso', async ({ page, make }) => {
  const { professor, link } = await make.course()
  const created = await make.fill(link, [1, 2, 3, 4])
  const authors = await make.reviewers()
  await make.review(authors[4], link, { scoreGlobal: 10, academicYear: new Date().getFullYear() - 3 })
  await authors[4].api.json('POST', `/api/reviews/${created[2].publicId}/like`)

  await open(page, `/professors/${professor.id}`)
  await expect(reviews(page)).toHaveCount(5)
  await expect(reviews(page).first()).toContainText(/Útil\s*1/)
  const oldest = `Curso ${new Date().getFullYear() - 3}`
  await choose(field(page, 'Ordenar por'), 'Curso más reciente')
  await expect(reviews(page).last()).toContainText(oldest)
  expect((await make.reviewsOf(professor))[0].publicId).toBe(created[2].publicId)
})

test('quien ha escrito la reconoce y nadie más', async ({ page, otherPage, seed }) => {
  await openAs(page, seed.author, `/professors/${seed.course.professor.id}`)
  await expect(page.getByText('Tu reseña', { exact: true })).toHaveCount(1)
  await openAs(otherPage, seed.reader, `/professors/${seed.course.professor.id}`)
  await expect(reviews(otherPage)).toHaveCount(5)
  await expect(otherPage.getByText('Tu reseña', { exact: true })).toHaveCount(0)
})
