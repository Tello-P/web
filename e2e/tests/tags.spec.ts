import { test, expect } from '../support/fixtures'
import { REVIEW_SCORES, type Named } from '../support/api'
import { ADMIN } from '../support/env'
import { during, field, open, openAs } from '../support/ui'
import { letters } from '../support/unique'
import type { Page } from '@playwright/test'

// Etiquetas de AppFixtures, en orden alfabético.
const FIXTURES = [
  'Clases participativas',
  'Criterios de evaluación claros',
  'Ejemplos aplicados',
  'Enfoque práctico',
  'Enfoque teórico',
  'Evaluación continua',
]

const picker = (page: Page) => page.getByRole('group', { name: /^Etiquetas/ })
/** El checkbox real está oculto; se pulsa la pastilla. */
const pill = (page: Page, name: string) => picker(page).locator('label').filter({ hasText: name })
const box = (page: Page, name: string) => picker(page).getByRole('checkbox', { name, exact: true })
const iriOf = (id: string) => `/api/review_tags/${id}`

test.describe('En la reseña', () => {
  test('se eligen al publicar y salen en la reseña', async ({ page, make }) => {
    const { professor } = await make.course()
    await openAs(page, await make.student(), `/professors/${professor.id}`)
    for (const name of [FIXTURES[0], FIXTURES[2], FIXTURES[3]]) await pill(page, name).click()
    await pill(page, FIXTURES[2]).click()
    await expect(picker(page)).toContainText('Seleccionadas: 2 de 5')

    const form = page.locator('form').filter({ has: picker(page) })
    for (let i = 0; i < 3; i++) await form.getByRole('button', { name: '5', exact: true }).nth(i).click()
    const res = await during(page, 'POST', /\/api\/reviews$/, () =>
      form.getByRole('button', { name: 'Enviar reseña' }).click(),
    )
    expect(res.status()).toBe(201)
    await expect(page.getByRole('list', { name: 'Etiquetas' }).getByRole('listitem')).toHaveText([
      FIXTURES[0],
      FIXTURES[3],
    ])
    // El formulario queda limpio para otra asignatura.
    await expect(picker(page)).toContainText('Seleccionadas: 0 de 5')
    const [review] = await make.reviewsOf(professor)
    expect(review.tags.map((t) => t.name)).toEqual([FIXTURES[0], FIXTURES[3]])
  })

  test('no deja marcar más de cinco', async ({ page, make }) => {
    const { professor } = await make.course()
    await openAs(page, await make.student(), `/professors/${professor.id}`)
    for (const name of FIXTURES.slice(0, 5)) await pill(page, name).click()
    await expect(box(page, FIXTURES[5])).toBeDisabled()
    await pill(page, FIXTURES[0]).click()
    await expect(box(page, FIXTURES[5])).toBeEnabled()
  })

  test('se pueden marcar con el teclado', async ({ page, seed }) => {
    await openAs(page, seed.reader, `/professors/${seed.course.professor.id}`)
    await box(page, FIXTURES[0]).focus()
    await page.keyboard.press('Space')
    await expect(box(page, FIXTURES[0])).toBeChecked()
  })

  test('un visitante las ve y no puede elegirlas', async ({ page, make }) => {
    const { professor, link } = await make.course()
    const [tag] = await make.anonymous.list<Named>('/api/review_tags')
    await make.review(await make.student(), link, { tags: [tag['@id']] })
    await open(page, `/professors/${professor.id}`)
    await expect(page.getByRole('list', { name: 'Etiquetas' })).toHaveText(tag.name)
    await expect(picker(page)).toHaveCount(0)
  })

  test('la API rechaza más de cinco, repetidas, inexistentes o texto libre', async ({ make }) => {
    const { professor, link } = await make.course()
    const student = await make.student()
    const tags = (await make.anonymous.list<Named>('/api/review_tags')).map((t) => t['@id'])
    const wrong = [
      tags.slice(0, 6),
      [tags[0], tags[0]],
      [iriOf('00000000-0000-7000-8000-000000000000')],
      ['Texto libre'],
    ]
    for (const value of wrong) {
      const res = await student.api.raw('POST', '/api/reviews', {
        professorSubject: link,
        ...REVIEW_SCORES,
        tags: value,
      })
      expect(res.status(), JSON.stringify(value)).toBe(422)
    }
    expect(await make.getProfessor(professor.id)).toMatchObject({ reviewCount: 0 })
  })
})

test.describe('Catálogo', () => {
  const rowOf = (page: Page, name: string) =>
    page.locator('tr').filter({ has: page.getByRole('cell', { name, exact: true }) })

  async function openTab(page: Page) {
    await openAs(page, ADMIN, '/admin/catalog')
    await page.getByRole('button', { name: 'Etiquetas', exact: true }).click()
  }

  test('crear, renombrar y borrar una sin usar', async ({ page, make }) => {
    const name = `Etiqueta ${letters(10)}`
    await openTab(page)
    await field(page, 'Nombre').fill(name)
    await page.getByRole('button', { name: 'Añadir', exact: true }).click()
    await expect(rowOf(page, name)).toContainText('Activa')
    await expect(field(page, 'Nombre')).toHaveValue('')

    await rowOf(page, name).getByRole('button', { name: 'Editar' }).click()
    await field(page, 'Nombre de la etiqueta').fill(`${name} bis`)
    await page.getByRole('button', { name: 'Guardar' }).click()
    await expect(rowOf(page, `${name} bis`)).toBeVisible()

    page.once('dialog', (d) => d.accept())
    await rowOf(page, `${name} bis`).getByRole('button', { name: 'Eliminar' }).click()
    await expect(rowOf(page, `${name} bis`)).toHaveCount(0)
    const names = (await make.admin.list<Named>('/api/review_tags')).map((t) => t.name)
    expect(names).not.toContain(`${name} bis`)
  })

  test('no admite dos con el mismo nombre', async ({ page, guard }) => {
    guard.allow(/4(09|22).*\/api\/review_tags/)
    await openTab(page)
    await field(page, 'Nombre').fill(FIXTURES[0])
    await page.getByRole('button', { name: 'Añadir', exact: true }).click()
    await expect(page.getByRole('alert')).toBeVisible()
    await expect(rowOf(page, FIXTURES[0])).toHaveCount(1)
  })

  test('una en uso no se borra; retirada deja de ofrecerse y sigue en su reseña', async ({ page, make, guard }) => {
    guard.allow(/409.*\/api\/review_tags\//)
    const { professor, link } = await make.course()
    const [tag, author] = await Promise.all([make.tag(), make.student()])
    const review = await make.review(author, link, { tags: [tag['@id']] })
    try {
      await openTab(page)
      page.once('dialog', (d) => d.accept())
      await rowOf(page, tag.name).getByRole('button', { name: 'Eliminar' }).click()
      await expect(page.getByRole('alert')).toContainText('Retírala en lugar de eliminarla.')
      await rowOf(page, tag.name).getByRole('button', { name: 'Retirar' }).click()
      await expect(rowOf(page, tag.name)).toContainText('Retirada')

      // El admin recibe también las retiradas: el formulario no debe ofrecerlas.
      await openAs(page, ADMIN, `/professors/${professor.id}`)
      await expect(page.getByRole('list', { name: 'Etiquetas' })).toHaveText(tag.name)
      await expect(box(page, FIXTURES[0])).toBeAttached()
      await expect(box(page, tag.name)).toHaveCount(0)
      const offered = await make.anonymous.list<Named>('/api/review_tags')
      expect(offered.map((t) => t.id)).not.toContain(tag.id)

      // Quien ya la llevaba la conserva al editar; nadie más puede añadirla.
      const body = { professorSubject: link, ...REVIEW_SCORES, tags: [tag['@id']] }
      await author.api.json('PUT', `/api/reviews/${review.id}`, body)
      const other = await make.student()
      expect((await other.api.raw('POST', '/api/reviews', body)).status()).toBe(422)
    } finally {
      await author.api.json('DELETE', `/api/reviews/${review.id}`)
      await make.admin.raw('PUT', tag['@id'], { name: tag.name, active: false })
      await make.admin.raw('DELETE', tag['@id'])
    }
  })
})
