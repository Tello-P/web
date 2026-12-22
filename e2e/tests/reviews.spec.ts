import { test, expect } from '../support/fixtures'
import { REVIEW_SCORES } from '../support/api'
import { STUDENT } from '../support/env'
import { choose, during, field, open, openAs, row } from '../support/ui'
import type { Page } from '@playwright/test'

const reviewForm = (page: Page) =>
  page.locator('form').filter({ has: page.getByRole('button', { name: 'Enviar reseña' }) })

/** Puntúa los tres bloques obligatorios (dificultad, carga, exámenes). */
async function score(page: Page, global: number, rest: [number, number, number]) {
  const form = reviewForm(page)
  await form.getByRole('slider').fill(String(global))
  for (const [i, n] of rest.entries())
    await form
      .getByRole('button', { name: String(n), exact: true })
      .nth(i)
      .click()
}

const submit = (page: Page) =>
  during(page, 'POST', /\/api\/reviews$/, () => page.getByRole('button', { name: 'Enviar reseña' }).click())

test.describe('Publicar', () => {
  test('la reseña aparece y actualiza la media', async ({ page, make }) => {
    const { professor, link } = await make.course()
    const [previous, author] = await Promise.all([make.student(), make.student()])
    await make.review(previous, link, { scoreGlobal: 4 })
    await openAs(page, author, `/professors/${professor.id}`)
    await expect(page.getByText('4.0', { exact: true })).toBeVisible()
    await expect(page.getByText('(1 reseñas)')).toBeVisible()

    const button = page.getByRole('button', { name: 'Enviar reseña' })
    await expect(button).toBeDisabled()
    await score(page, 9, [3, 4, 5])
    await page.getByRole('button', { name: 'Añadir más detalles (opcional)' }).click()
    const answer = (question: string, reply: string) =>
      row(page, question).getByRole('button', { name: reply, exact: true }).click()
    await answer('¿Explica bien / claro?', 'Sí')
    await answer('¿Exámenes sorpresa?', 'No')
    await answer('¿Pasa lista?', 'Sí')
    await page.getByRole('button', { name: 'raramente' }).click()

    const res = await submit(page)
    expect(res.status()).toBe(201)
    expect(await res.json()).toMatchObject({
      scoreGlobal: 9,
      scoreDifficulty: 3,
      scoreWorkload: 4,
      scoreExamDifficulty: 5,
      explainsWell: true,
      unexpectedExams: false,
      takesAttendance: true,
      attendanceFrequency: 'raramente',
    })

    // (4 + 9) / 2
    await expect(page.getByText('6.5', { exact: true })).toBeVisible()
    await expect(page.getByText('(2 reseñas)')).toBeVisible()
    await expect(page.getByText('Pasa lista (raramente)')).toBeVisible()
    await expect(page.getByText(author.username, { exact: true })).toBeVisible()
  })

  test('no muestra respuestas que el autor no dio', async ({ page, make }) => {
    const { professor, link } = await make.course()
    await make.review(await make.student(), link)
    await open(page, `/professors/${professor.id}`)
    await expect(page.getByText('8.0', { exact: true })).toBeVisible()
    await expect(page.getByText(/Fama de|Los fallos restan|Pasa lista/)).toHaveCount(0)
  })

  test('una segunda reseña de la misma asignatura muestra el aviso de espera', async ({ page, make, guard }) => {
    guard.allow(/409.*\/api\/reviews$/)
    const { professor, link } = await make.course()
    const author = await make.student()
    await make.review(author, link)
    await openAs(page, author, `/professors/${professor.id}`)
    await score(page, 1, [1, 1, 1])
    expect((await submit(page)).status()).toBe(409)
    await expect(page.getByText(/Ya reseñaste a este profesor en esta asignatura.*30 día/)).toBeVisible()
    expect(await make.getProfessor(professor.id)).toMatchObject({ reviewCount: 1, globalRatingCache: 8 })
  })

  test('la API exige sesión y puntuaciones entre 1 y 10', async ({ make }) => {
    const { link } = await make.course()
    const student = await make.student()
    const body = { professorSubject: link, ...REVIEW_SCORES }
    expect((await make.anonymous.raw('POST', '/api/reviews', body)).status()).toBe(401)
    for (const wrong of [{ scoreGlobal: 11 }, { scoreGlobal: 0 }, { scoreDifficulty: null }]) {
      expect((await student.api.raw('POST', '/api/reviews', { ...body, ...wrong })).status()).toBe(422)
    }
  })

  test('la fecha pública no lleva hora', async ({ make, seed }) => {
    const [review] = (await make.reviewsOf(seed.course.professor)) as unknown as { date: string }[]
    expect(review.date).toMatch(/^\d{4}-\d{2}-\d{2}$/)
  })
})

test.describe('Editar y borrar', () => {
  test('solo el autor, y la media se ajusta', async ({ make }) => {
    const { professor, link } = await make.course()
    const [author, other] = await Promise.all([make.student(), make.student()])
    const review = await make.review(author, link)
    const path = `/api/reviews/${review.id}`
    const body = { professorSubject: link, ...REVIEW_SCORES, scoreGlobal: 3 }

    expect((await other.api.raw('PUT', path, body)).status()).toBe(403)
    expect((await other.api.raw('DELETE', path)).status()).toBe(403)

    await author.api.json('PUT', path, body)
    expect(await make.getProfessor(professor.id)).toMatchObject({ reviewCount: 1, globalRatingCache: 3 })

    await author.api.json('DELETE', path)
    expect(await make.getProfessor(professor.id)).toMatchObject({ reviewCount: 0, globalRatingCache: 0 })
    expect(await make.reviewsOf(professor)).toEqual([])
  })

  test('tras borrar la suya puede volver a reseñar', async ({ page, make }) => {
    const { professor, link } = await make.course()
    const author = await make.student()
    const review = await make.review(author, link)
    await author.api.json('DELETE', `/api/reviews/${review.id}`)
    await openAs(page, author, `/professors/${professor.id}`)
    await score(page, 6, [2, 3, 4])
    expect((await submit(page)).status()).toBe(201)
    await expect(page.getByText('(1 reseñas)')).toBeVisible()
    expect(await make.getProfessor(professor.id)).toMatchObject({ reviewCount: 1, globalRatingCache: 6 })
  })
})

test('"Útil" se marca, persiste y se desmarca', async ({ page, make }) => {
  const { professor, link } = await make.course()
  const [author, reader] = await Promise.all([make.student(), make.student()])
  await make.review(author, link)
  await openAs(page, reader, `/professors/${professor.id}`)
  const like = page.getByRole('button', { name: /^Útil/ })
  await expect(like).toHaveText(/^\s*Útil\s*$/)

  expect(await (await during(page, 'POST', /\/like$/, () => like.click())).json()).toMatchObject({ liked: true })
  await expect(like).toContainText('(1)')
  await page.reload()
  await expect(like).toContainText('(1)')

  expect(await (await during(page, 'POST', /\/like$/, () => like.click())).json()).toMatchObject({ liked: false })
  await expect(like).toHaveText(/^\s*Útil\s*$/)
  expect((await make.reviewsOf(professor))[0].likeCount).toBe(0)
})

test.describe('Denunciar', () => {
  interface Report {
    professor: string | null
    subject: string | null
    targetUser: string | null
    status: string
    reason: string
    reasonOtherText: string | null
  }
  const send = (page: Page) =>
    during(page, 'POST', /\/api\/reports$/, () => page.getByRole('button', { name: 'Enviar reporte' }).click())

  test('profesor, con motivo libre obligatorio y sin duplicados', async ({ page, make, guard }) => {
    guard.allow(/409.*\/api\/reports$/)
    const { professor } = await make.course()
    await openAs(page, await make.student(), `/professors/${professor.id}`)
    await page.getByRole('button', { name: 'Reportar', exact: true }).click()
    await expect(page.getByRole('heading', { name: `Reportar: ${professor.fullName}` })).toBeVisible()
    await choose(field(page, 'Motivo'), 'Otro')
    await expect(page.getByRole('button', { name: 'Enviar reporte' })).toBeDisabled()
    await field(page, 'Explica el motivo').fill('Motivo E2E')
    const res = await send(page)
    expect(res.status()).toBe(201)
    await expect(page.getByText('Reporte enviado.')).toBeVisible()
    await page.getByRole('button', { name: 'Cerrar' }).click()

    const report = await make.admin.json<Report>('GET', `/api/reports/${((await res.json()) as { id: string }).id}`)
    expect(report).toMatchObject({
      professor: professor['@id'],
      status: 'pending',
      reason: 'otro',
      reasonOtherText: 'Motivo E2E',
    })
    // Denunciar no retira nada por sí solo.
    expect((await make.anonymous.raw('GET', `/api/professors/${professor.id}`)).status()).toBe(200)

    await page.getByRole('button', { name: 'Reportar', exact: true }).click()
    expect((await send(page)).status()).toBe(409)
    await expect(page.getByText('Ya tienes una denuncia pendiente sobre este contenido.')).toBeVisible()
  })

  test('usuario y asignatura desde una reseña', async ({ page, make }) => {
    const { professor, subject, link } = await make.course()
    const [author, reporter] = await Promise.all([make.student(), make.student()])
    await make.review(author, link)
    await openAs(page, reporter, `/professors/${professor.id}`)

    // Botones "!" sin nombre accesible útil: el primero es el del autor.
    await page.getByRole('button', { name: '!' }).first().click()
    await expect(page.getByRole('heading', { name: `Reportar: ${author.username}` })).toBeVisible()
    const byUser = await send(page)
    expect(byUser.status()).toBe(201)
    await page.getByRole('button', { name: 'Cerrar' }).click()

    await page.getByTitle('Reportar asignatura').click()
    await expect(page.getByRole('heading', { name: `Reportar: ${subject.name}` })).toBeVisible()
    const bySubject = await send(page)
    expect(bySubject.status()).toBe(201)

    const get = async (r: typeof byUser) =>
      make.admin.json<Report>('GET', `/api/reports/${((await r.json()) as { id: string }).id}`)
    expect((await get(byUser)).targetUser).toBe(`/api/users/${author.id}`)
    expect((await get(bySubject)).subject).toBe(subject['@id'])
  })
})

test('una cuenta suspendida deja de contar y no puede entrar; al levantarla vuelve', async ({ page, make, guard }) => {
  guard.allow(/401.*\/login/)
  const { professor, link } = await make.course()
  const author = await make.student()
  await make.review(author, link)
  await make.admin.json('POST', `/api/users/${author.id}/ban`, { action: 'ban' })
  expect(await make.reviewsOf(professor)).toEqual([])
  expect(await make.getProfessor(professor.id)).toMatchObject({ reviewCount: 0 })

  await open(page, '/login')
  await field(page, 'Email institucional').fill(author.email)
  await field(page, 'Contraseña').fill(author.password)
  const res = await during(page, 'POST', /\/login$/, () =>
    page.getByRole('main').getByRole('button', { name: 'Entrar' }).click(),
  )
  expect(res.status()).toBe(401)

  await make.admin.json('POST', `/api/users/${author.id}/ban`, { action: 'unban' })
  expect(await make.reviewsOf(professor)).toHaveLength(1)
  expect(await make.getProfessor(professor.id)).toMatchObject({ reviewCount: 1, globalRatingCache: 8 })
})

test('comentarios: se publican, un admin los oculta y solo los borra su autor', async ({ make }) => {
  // El frontend no tiene pantalla de comentarios: se cubre la API.
  const { link } = await make.course()
  const [author, other] = await Promise.all([make.student(), make.student()])
  const review = await make.review(author, link)
  const comment = await other.api.json<{ '@id': string }>('POST', '/api/review_comments', {
    review: `/api/reviews/${review.id}`,
    content: 'Comentario E2E',
  })
  const path = comment['@id']
  expect((await author.api.raw('DELETE', path)).status()).toBe(403)
  expect((await author.api.raw('POST', `${path}/moderate`, { action: 'hide' })).status()).toBe(403)
  await make.admin.json('POST', `${path}/moderate`, { action: 'hide' })
  await other.api.json('DELETE', path)
  expect((await make.anonymous.raw('GET', path)).status()).toBe(404)
})

test('la cuenta de fixtures ve el formulario en el profesor de ejemplo', async ({ page, make }) => {
  const [professor] = await make.anonymous.list<{ id: string; fullName: string }>(
    `/api/professors/search?name=${encodeURIComponent('María José Pérez-García')}`,
  )
  await openAs(page, STUDENT, `/professors/${professor.id}`)
  await expect(reviewForm(page).locator('option').first()).toHaveText(/Estructuras de Datos/)
})
