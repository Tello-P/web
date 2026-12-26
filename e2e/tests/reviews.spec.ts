import { test, expect } from '../support/fixtures'
import { currentYear, reviewBody, type Named } from '../support/api'
import { academicYear, during, field, fillReview, menu, open, openAs, pick, scale } from '../support/ui'
import type { Page } from '@playwright/test'

const publish = (page: Page) =>
  during(page, 'POST', /\/api\/reviews$/, () => page.getByRole('button', { name: 'Publicar reseña' }).click())
const title = (page: Page, name: string) => page.getByRole('heading', { level: 1, name, exact: true })
const drafts = (page: Page) => page.evaluate(() => Object.keys(sessionStorage).filter((k) => k.includes('borrador')))
const tags = (page: Page) => page.getByRole('group', { name: 'Etiquetas que la describen' })

test.describe('Publicar', () => {
  test('desde la ficha, con todo lo opcional; se suma a las que había', async ({ page, make }) => {
    const { professor, subject, link } = await make.course()
    await make.fill(link, [4, 4, 4, 4])
    await openAs(page, await make.student(), `/professors/${professor.id}`)
    await page.getByRole('link', { name: 'Escribir una reseña' }).click()
    await expect(page.getByText(`${subject.name}, con ${professor.fullName}`)).toBeVisible()

    await fillReview(page, [9, 3, 4])
    await pick(page, '¿Explica bien?', 'Sí')
    await pick(page, '¿Atiende bien las dudas?', 'No')
    await pick(page, '¿Hay parciales?', 'Sí')
    await page.getByRole('button', { name: 'Quitar respuesta: ¿Hay parciales?' }).click()
    await pick(page, '¿Hace falta ir a clase?', 'Cuenta para la nota')
    await tags(page).getByRole('checkbox', { name: 'Enfoque práctico' }).check()

    const preview = page.getByRole('complementary', { name: 'Así se verá' })
    await expect(preview).toContainText(/explica bien|explicaciones claras/)
    await expect(preview).toContainText('cuenta para la nota')
    await expect(preview).not.toContainText('parciales')

    const res = await publish(page)
    expect(res.status()).toBe(201)
    expect(await res.json()).toMatchObject({
      scoreGlobal: 9,
      scoreDifficulty: 3,
      scoreWorkload: 4,
      academicYear: currentYear(),
      explainsWell: true,
      accessible: false,
      attendance: 'counts',
      tags: [expect.objectContaining({ name: 'Enfoque práctico' })],
    })
    await expect(title(page, 'Ya está tu punto')).toBeVisible()
    await expect(page.getByText(/sois 5\s+estudiantes/)).toBeVisible()
    await page.getByRole('link', { name: 'Volver a la ficha' }).click()
    // (4 × 4 + 9) / 5
    await expect(page.getByRole('figure').first()).toContainText(/5,0\s*\/\s*10/)
    await expect(page.getByText('Tu reseña', { exact: true })).toBeVisible()
  })

  test('la primera reseña ya cuenta', async ({ page, make }) => {
    const { link } = await make.course()
    await openAs(page, await make.student(), `/resenar/${link.id}`)
    await fillReview(page, [7, 5, 5])
    await publish(page)
    await expect(page.getByText('Eres la primera persona que reseña')).toBeVisible()
  })

  test('sin lo obligatorio no se envía y señala cada fallo', async ({ page, make }) => {
    const { professor, link } = await make.course()
    await openAs(page, await make.student(), `/resenar/${link.id}`)
    await page.getByRole('button', { name: 'Publicar reseña' }).click()
    for (const text of [
      'Elige una nota del 1 al 10.',
      'Elige una nota de dificultad.',
      'Elige una nota de carga de trabajo.',
      'Elige el curso en el que la hiciste.',
      'Solo puedes reseñar asignaturas que has cursado con este docente.',
    ]) {
      await expect(page.getByText(text)).toBeVisible()
    }
    await expect(page.getByRole('radiogroup', { name: 'Valoración global' }).getByRole('radio').first()).toBeFocused()
    await scale(page, 'Valoración global', 7)
    await expect(page.getByText('Elige una nota del 1 al 10.')).toHaveCount(0)
    expect((await make.summary(professor)).subjects[0].reviewCount).toBe(0)
  })

  test('«los fallos restan» solo se pregunta si el examen es tipo test', async ({ page, make }) => {
    const { link } = await make.course()
    await openAs(page, await make.student(), `/resenar/${link.id}`)
    const penalty = page.getByRole('radiogroup', { name: '¿Los fallos del test restan?' })
    await expect(penalty).toHaveCount(0)
    await pick(page, '¿El examen es tipo test?', 'Sí')
    await pick(page, '¿Los fallos del test restan?', 'Sí')
    await pick(page, '¿El examen es tipo test?', 'No')
    await expect(penalty).toHaveCount(0)
    await fillReview(page, [5, 5, 5])
    const res = await publish(page)
    expect(res.status()).toBe(201)
    expect(((await res.json()) as { wrongAnswerPenalty?: boolean }).wrongAnswerPenalty ?? null).toBeNull()
  })

  test('hasta cinco etiquetas', async ({ page, make }) => {
    const { link } = await make.course()
    await openAs(page, await make.student(), `/resenar/${link.id}`)
    const boxes = tags(page).getByRole('checkbox')
    for (let i = 0; i < 5; i++) await boxes.nth(i).check()
    await expect(boxes.nth(5)).toBeDisabled()
    await expect(tags(page)).toContainText('Has elegido 5, el máximo.')
    await boxes.nth(0).uncheck()
    await expect(boxes.nth(5)).toBeEnabled()
  })

  test('un visitante entra y vuelve al formulario', async ({ page, make }) => {
    const { professor, link } = await make.course()
    const user = await make.student()
    await open(page, `/professors/${professor.id}`)
    await page.getByRole('link', { name: 'Escribir una reseña' }).click()
    await expect(page).toHaveURL(`/login?redirect=/resenar/${link.id}`)
    await field(page, 'Correo de la universidad').fill(user.email)
    await field(page, 'Contraseña').fill(user.password)
    await page.getByRole('main').getByRole('button', { name: 'Entrar' }).click()
    await expect(page).toHaveURL(`/resenar/${link.id}`)
    await expect(title(page, 'Tu reseña')).toBeVisible()
  })

  test('solo en la propia universidad', async ({ page, make }) => {
    const other = await make.newCampus()
    const { link, professor } = await make.course(undefined, other)
    const user = await make.student()
    await openAs(page, user, `/resenar/${link.id}`)
    await expect(page.getByText('Solo se puede reseñar en la propia universidad')).toBeVisible()
    await expect(page.getByRole('main')).toContainText((await make.campus()).university.name)
    await expect(page.getByRole('button', { name: 'Publicar reseña' })).toHaveCount(0)
    expect((await user.api.raw('POST', '/api/reviews', reviewBody(link))).status()).toBe(403)
    expect((await make.summary(professor)).subjects[0].reviewCount).toBe(0)
  })

  test('quien ya la reseñó pasa a editarla, y la API responde 409', async ({ page, make }) => {
    const { professor, link } = await make.course()
    const user = await make.student()
    const review = await make.review(user, link)
    await openAs(page, user, '/')
    await page.goto(`/resenar/${link.id}`)
    await expect(page).toHaveURL(`/mis-resenas/${review.id}/editar`)
    const again = await user.api.raw('POST', '/api/reviews', reviewBody(link))
    expect(again.status()).toBe(409)
    expect(await again.json()).toMatchObject({ reviewId: review.id })
    expect((await make.summary(professor)).subjects[0].reviewCount).toBe(1)
  })

  test('si aparece mientras se escribe, ofrece editar la que ya existe', async ({ page, make, guard }) => {
    guard.allow(/409.*\/api\/reviews$/)
    const { link } = await make.course()
    const user = await make.student()
    await openAs(page, user, `/resenar/${link.id}`)
    await fillReview(page, [5, 5, 5])
    const { id } = await make.review(user, link)
    expect((await publish(page)).status()).toBe(409)
    await expect(page.getByRole('alert')).toContainText('No se ha publicado')
    await page.getByRole('link', { name: 'Editar la que ya tienes' }).click()
    await expect(page).toHaveURL(`/mis-resenas/${id}/editar`)
  })

  test('dos envíos a la vez no crean dos reseñas', async ({ make }) => {
    const { professor, link } = await make.course()
    const user = await make.student()
    await user.api.json('GET', '/api/me')
    const codes = await Promise.all(
      [1, 2].map(async () => (await user.api.raw('POST', '/api/reviews', reviewBody(link))).status()),
    )
    expect(codes.sort()).toEqual([201, 409])
    expect((await make.summary(professor)).subjects[0].reviewCount).toBe(1)
  })

  test('la API exige sesión, declaración, rangos y un curso reciente', async ({ make }) => {
    const { professor, link } = await make.course()
    const { api } = await make.student()
    expect((await make.anonymous.raw('POST', '/api/reviews', reviewBody(link))).status()).toBe(401)
    const list = (await make.anonymous.list<Named>('/api/review_tags')).map((t) => t['@id'])
    const wrong: Record<string, unknown>[] = [
      { scoreGlobal: 11 },
      { scoreDifficulty: 0 },
      { scoreWorkload: null },
      { attested: false },
      { attested: null },
      { academicYear: currentYear() + 1 },
      { academicYear: currentYear() - 6 },
      { wrongAnswerPenalty: true },
      { attendance: 'texto libre' },
      { tags: list.slice(0, 6) },
      { tags: [list[0], list[0]] },
      { tags: ['Texto libre'] },
      { tags: ['/api/review_tags/00000000-0000-7000-8000-000000000000'] },
    ]
    for (const extra of wrong) {
      const res = await api.raw('POST', '/api/reviews', reviewBody(link, extra))
      expect(res.status(), JSON.stringify(extra)).toBe(422)
    }
    expect((await make.summary(professor)).subjects[0].reviewCount).toBe(0)
  })

  test('el estado y el texto añadidos a mano no tienen efecto', async ({ make }) => {
    const { link } = await make.course()
    const user = await make.student()
    const body = { ...reviewBody(link), status: 'hidden', comment: 'Texto libre', likeCount: 99 }
    const res = await user.api.raw('POST', '/api/reviews', body)
    if (res.ok()) expect(await res.json()).toMatchObject({ status: 'published' })
    expect(await res.text()).not.toContain('Texto libre')
  })
})

test.describe('Borrador', () => {
  test('se recupera al recargar y se borra al publicar', async ({ page, make }) => {
    const { link } = await make.course()
    await openAs(page, await make.student(), `/resenar/${link.id}`)
    await scale(page, 'Valoración global', 7)
    await pick(page, '¿Explica bien?', 'Sí')
    await page.reload()
    await expect(page.getByText('Hemos recuperado lo que dejaste a medias')).toBeVisible()
    await expect(
      page.getByRole('radiogroup', { name: 'Valoración global' }).getByRole('radio', { name: '7' }),
    ).toBeChecked()
    await expect(
      page.getByRole('radiogroup', { name: '¿Explica bien?' }).getByRole('radio', { name: 'Sí' }),
    ).toBeChecked()

    await fillReview(page, [7, 5, 5])
    await publish(page)
    await expect(title(page, 'Ya está tu punto')).toBeVisible()
    expect(await drafts(page)).toEqual([])
  })

  test('se puede empezar de cero', async ({ page, make }) => {
    const { link } = await make.course()
    await openAs(page, await make.student(), `/resenar/${link.id}`)
    await scale(page, 'Dificultad', 2)
    await page.reload()
    await page.getByRole('button', { name: 'Empezar de cero' }).click()
    await expect(
      page.getByRole('radiogroup', { name: 'Dificultad' }).getByRole('radio', { checked: true }),
    ).toHaveCount(0)
    await page.reload()
    await expect(title(page, 'Tu reseña')).toBeVisible()
    await expect(page.getByRole('button', { name: 'Publicar reseña' })).toBeVisible()
    await expect(page.getByText('Hemos recuperado')).toHaveCount(0)
  })

  test('al salir no queda rastro para la siguiente cuenta', async ({ page, make }) => {
    const { link } = await make.course()
    await openAs(page, await make.student(), `/resenar/${link.id}`)
    await scale(page, 'Valoración global', 3)
    await expect.poll(() => drafts(page)).toHaveLength(1)
    await (await menu(page)).getByRole('button', { name: 'Salir' }).click()
    await expect(page).toHaveURL('/')
    expect(await drafts(page)).toEqual([])
  })
})

test.describe('Mis reseñas', () => {
  test('editar cambia la nota pública', async ({ page, make }) => {
    const { professor, subject, link } = await make.course()
    await make.fill(link, [10, 10, 10, 10])
    const user = await make.student()
    await make.review(user, link, { scoreGlobal: 10, explainsWell: true })
    await openAs(page, user, '/mis-resenas')
    await page.getByRole('link', { name: `Editar la reseña de ${subject.name}` }).click()
    await expect(
      page.getByRole('radiogroup', { name: '¿Explica bien?' }).getByRole('radio', { name: 'Sí' }),
    ).toBeChecked()
    await scale(page, 'Valoración global', 5)
    await pick(page, '¿Explica bien?', 'No')
    const res = await during(page, 'PUT', /\/api\/reviews\//, () =>
      page.getByRole('button', { name: 'Guardar cambios' }).click(),
    )
    expect(res.status()).toBe(200)
    await expect(title(page, 'Reseña guardada')).toBeVisible()
    const [summary] = (await make.summary(professor)).subjects
    expect(summary).toMatchObject({ reviewCount: 5, scores: { global: { average: 9 } } })
    expect((await make.getProfessor(professor.id)).rating).toMatchObject({ average: 9, reviewCount: 5 })
  })

  test('borrar pide confirmación, resta de la nota y permite escribir otra', async ({ page, make }) => {
    const { professor, subject, link } = await make.course()
    const user = await make.student()
    await make.review(user, link)
    await openAs(page, user, '/mis-resenas')
    const button = page.getByRole('button', { name: `Borrar la reseña de ${subject.name}` })
    await button.click()
    await page.getByRole('button', { name: 'Conservarla' }).click()
    await expect(page.getByRole('dialog')).toHaveCount(0)
    await button.click()
    const res = await during(page, 'DELETE', /\/api\/reviews\//, () =>
      page.getByRole('dialog').getByRole('button', { name: 'Borrar reseña' }).click(),
    )
    expect(res.status()).toBe(204)
    await expect(page.getByText(`Tu reseña de ${subject.name} está borrada`)).toBeVisible()
    expect((await make.summary(professor)).subjects[0].reviewCount).toBe(0)

    await open(page, `/resenar/${link.id}`)
    await fillReview(page, [6, 6, 6])
    expect((await publish(page)).status()).toBe(201)
  })

  test('una retirada por moderación se avisa, y borrarla no permite escribir otra', async ({ page, make }) => {
    const { link } = await make.course()
    const user = await make.student()
    const review = await make.review(user, link)
    await make.moderate('reviews', review.id, 'hide')
    await openAs(page, user, '/mis-resenas')
    await expect(page.getByText('Retirada por moderación')).toBeVisible()
    await user.api.json('DELETE', `/api/reviews/${review.id}`)
    expect((await user.api.raw('POST', '/api/reviews', reviewBody(link))).status()).toBe(409)
  })

  test('editar desde la ficha lleva a la propia', async ({ page, make, seed }) => {
    const { professor, link } = seed.course
    await openAs(page, seed.author, `/professors/${professor.id}?asignatura=${link.id}`)
    await page.getByRole('main').getByRole('button', { name: 'Editar', exact: true }).click()
    await expect(page).toHaveURL(`/mis-resenas/${seed.course.reviews[0].id}/editar`)
    expect((await make.reviewers())[0].id).toBe(seed.author.id)
  })

  test('nadie edita ni borra la de otro, ni siquiera un admin la edita', async ({ page, make, guard }) => {
    const { link } = await make.course()
    const [author, other] = await Promise.all([make.student(), make.student()])
    const { id } = await make.review(author, link)
    const path = `/api/reviews/${id}`
    for (const api of [other.api, make.admin]) {
      expect((await api.raw('PUT', path, reviewBody(link, { scoreGlobal: 1 }))).status()).toBe(403)
    }
    expect((await other.api.raw('DELETE', path)).status()).toBe(403)
    expect((await make.anonymous.raw('DELETE', path)).status()).toBe(401)
    guard.allow(/404/)
    await openAs(page, other, `/mis-resenas/${id}/editar`)
    await expect(title(page, 'No se puede reseñar')).toBeVisible()
  })
})

test('«Útil» se marca, persiste y se desmarca', async ({ page, make }) => {
  const { professor } = await make.published()
  await openAs(page, await make.student(), `/professors/${professor.id}`)
  const useful = page.getByRole('button', { name: /^Útil/ }).first()
  await expect(useful).toHaveAttribute('aria-pressed', 'false')
  const toggle = () => during(page, 'POST', /\/like$/, () => useful.click())
  expect(await (await toggle()).json()).toMatchObject({ liked: true })
  await expect(useful).toHaveText(/^\s*Útil\s*1\s*$/)
  await page.reload()
  // La más útil sale la primera.
  await expect(useful).toHaveAttribute('aria-pressed', 'true')
  expect(await (await toggle()).json()).toMatchObject({ liked: false })
  await expect(useful).toHaveText(/^\s*Útil\s*$/)
  expect((await make.reviewsOf(professor)).every((r) => r.likeCount === 0)).toBe(true)
})

test('un visitante que pulsa «Útil» entra y vuelve a la ficha', async ({ page, seed }) => {
  const path = `/professors/${seed.course.professor.id}`
  await open(page, path)
  await page.getByRole('button', { name: /^Útil/ }).first().click()
  await expect(page).toHaveURL(`/login?redirect=${path}`)
})

test('los cursos que se ofrecen son el actual y los cinco anteriores', async ({ page, make }) => {
  const { link } = await make.course()
  await openAs(page, await make.student(), `/resenar/${link.id}`)
  const group = page.getByRole('radiogroup', { name: '¿Qué curso la hiciste?' })
  await expect(group.getByRole('radio')).toHaveCount(6)
  for (let i = 0; i < 6; i++) {
    await expect(group.getByRole('radio', { name: academicYear(currentYear() - i) })).toHaveCount(1)
  }
})

test('si se retira la asignatura o el docente, la reseña sale como eliminada, con el motivo y sin editar', async ({
  page,
  make,
}) => {
  const user = await make.student()
  const [bySubject, byProfessor] = [await make.course(), await make.course()]
  const review = await make.review(user, bySubject.link)
  await make.review(user, byProfessor.link)
  await make.moderate('subjects', bySubject.subject.id, 'reject')
  await make.moderate('professors', byProfessor.professor.id, 'hide')

  await openAs(page, user, '/mis-resenas')
  await expect(page.getByText('Hemos retirado la asignatura del catálogo.')).toBeVisible()
  await expect(page.getByText('Hemos retirado la ficha de este docente.')).toBeVisible()
  await expect(page.getByText('Eliminada', { exact: true })).toHaveCount(2)
  await expect(page.getByRole('link', { name: /^Editar la reseña/ })).toHaveCount(0)
  // Tampoco entrando por la dirección.
  await open(page, `/mis-resenas/${review.id}/editar`)
  await expect(page).toHaveURL('/mis-resenas')
  await page.getByRole('button', { name: `Borrar la reseña de ${bySubject.subject.name}` }).click()
  await page.getByRole('button', { name: 'Borrar reseña' }).click()
  await expect(page.getByText('Eliminada', { exact: true })).toHaveCount(1)
})
