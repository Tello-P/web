import { test, expect } from '../support/fixtures'
import { choose, field, openAs, row, during } from '../support/ui'
import { letters, professorName } from '../support/unique'
import { ADMIN } from '../support/env'
import type { Factory } from '../support/api'
import type { Page } from '@playwright/test'

const tab = (page: Page, name: string) => page.getByRole('button', { name, exact: true }).click()

test('un estudiante añade un grado', async ({ page, make }) => {
  const university = await make.anyUniversity()
  const name = `Grado ${letters(10)}`
  await openAs(page, await make.student(), '/contribute')
  await tab(page, 'Nuevo grado')
  await choose(field(page, 'Universidad'), university.name)
  await field(page, 'Nombre del grado').fill(name)
  await page.getByRole('button', { name: 'Añadir grado' }).click()
  await expect(page.getByText(`Grado "${name}" añadido correctamente.`)).toBeVisible()
  const degrees = await make.anonymous.list<{ name: string }>(`/api/degrees?university=${university.id}`)
  expect(degrees.map((d) => d.name)).toContain(name)
})

test('un estudiante añade una asignatura', async ({ page, make }) => {
  const { university, degree } = await make.degree()
  const name = `Asignatura ${letters(10)}`
  await openAs(page, await make.student(), '/contribute')
  await tab(page, 'Nueva asignatura')
  await choose(field(page, 'Universidad'), university.name)
  await choose(field(page, 'Grado'), degree.name)
  await field(page, 'Nombre de la asignatura').fill(name)
  await field(page, 'Año del grado').fill('3')
  await page.getByRole('button', { name: 'Añadir asignatura' }).click()
  await expect(page.getByText(`Asignatura "${name}" añadida correctamente.`)).toBeVisible()
  const subjects = await make.anonymous.list<{ name: string; year: number }>(`/api/subjects?degree=${degree.id}`)
  expect(subjects).toEqual([expect.objectContaining({ name, year: 3 })])
})

test('un profesor nuevo queda pendiente y solo es público cuando lo aprueba el admin', async ({
  page,
  adminPage,
  make,
}) => {
  const { university, degree } = await make.degree()
  const subject = await make.subject(degree)
  const name = professorName()

  await openAs(page, await make.student(), '/contribute')
  await field(page, 'Nombre del profesor').fill(name)
  await page.getByRole('button', { name: `+ Crear "${name}" como nuevo profesor` }).click()
  await choose(field(page, 'Universidad'), university.name)
  await choose(field(page, 'Grado'), degree.name)
  await choose(field(page, 'Asignatura'), subject.name)
  const created = await during(page, 'POST', /\/api\/professors$/, () =>
    page.getByRole('button', { name: 'Crear y añadir a asignatura' }).click(),
  )
  await expect(page.getByText('Será revisado por un moderador.')).toBeVisible()

  const { id, status } = (await created.json()) as { id: string; status: string }
  expect(status).toBe('pending')
  expect((await make.anonymous.raw('GET', `/api/professors/${id}`)).status()).toBe(404)

  await openAs(adminPage, ADMIN, '/admin/moderation')
  await row(adminPage, name).getByRole('button', { name: 'Aprobar' }).click()
  await expect(adminPage.getByText(name)).toHaveCount(0)

  const visible = await make.anonymous.raw('GET', `/api/professors/${id}`)
  expect(await visible.json()).toMatchObject({ fullName: name, status: 'published' })
})

test('avisa de que ese profesor ya está pendiente y no deja duplicarlo', async ({ page, make }) => {
  const [author, other] = await Promise.all([make.student(), make.student()])
  const pending = await make.professor(author.api)
  await openAs(page, other, '/contribute')
  await field(page, 'Nombre del profesor').fill(pending.fullName)
  await expect(page.getByText(pending.fullName, { exact: true })).toBeVisible()
  await expect(page.getByText('Pendiente de revisión').first()).toBeVisible()
  await expect(page.getByRole('button', { name: /^\+ Crear/ })).toHaveCount(0)
})

test('rechaza un nombre de profesor con caracteres no válidos', async ({ page, make, guard }) => {
  guard.allow(/422.*\/api\/professors$/)
  const { university, degree } = await make.degree()
  const subject = await make.subject(degree)
  await openAs(page, await make.student(), '/contribute')
  await field(page, 'Nombre del profesor').fill('<b>Profe 123</b>')
  await page.getByRole('button', { name: /^\+ Crear/ }).click()
  await choose(field(page, 'Universidad'), university.name)
  await choose(field(page, 'Grado'), degree.name)
  await choose(field(page, 'Asignatura'), subject.name)
  const res = await during(page, 'POST', /\/api\/professors$/, () =>
    page.getByRole('button', { name: 'Crear y añadir a asignatura' }).click(),
  )
  expect(res.status()).toBe(422)
  await expect(page.getByText('Será revisado por un moderador.')).toHaveCount(0)
})

test('vincula un profesor existente empezando por la asignatura', async ({ page, make, guard }) => {
  guard.allow(/409.*\/api\/professor_subjects/)
  const { university, degree } = await make.degree()
  const subject = await make.subject(degree)
  const professor = await make.professor()
  await openAs(page, await make.student(), '/contribute')
  await tab(page, 'Asignatura → Profesor')

  const link = async () => {
    await choose(field(page, 'Asignatura'), subject.name)
    await field(page, 'Profesor a vincular').fill(professor.fullName)
    await page.getByRole('button', { name: new RegExp(`^${professor.fullName}`) }).click()
    await page.getByRole('button', { name: 'Vincular', exact: true }).click()
  }
  await choose(field(page, 'Universidad'), university.name)
  await choose(field(page, 'Grado'), degree.name)
  await link()
  await expect(page.getByText(`"${professor.fullName}" vinculado a "${subject.name}".`)).toBeVisible()

  // La misma pareja no se puede crear dos veces.
  await link()
  await expect(page.getByText('Puede que ya exista esa combinación.')).toBeVisible()
  const links = await make.anonymous.list(`/api/professor_subjects?professor=${professor.id}`)
  expect(links).toHaveLength(1)
})

test.describe('Añadir asignatura desde la ficha', () => {
  async function addSubject(page: Page, university: RegExp, degree: string, subject: string) {
    await page.getByRole('button', { name: 'Añadir asignatura a este profesor' }).click()
    const panel = page.locator('section').filter({ has: page.getByRole('heading', { name: /^Añadir asignatura a/ }) })
    // Aquí las universidades se listan por su acrónimo.
    await choose(field(page, 'Universidad', panel), university)
    await choose(field(page, 'Grado', panel), degree)
    await choose(field(page, 'Asignatura', panel), subject)
    await panel.getByRole('button', { name: 'Añadir asignatura', exact: true }).click()
    await expect(page.getByText(`"${subject}" añadida correctamente.`)).toBeVisible()
  }

  async function setup(make: Factory) {
    const course = await make.course()
    const { acronym } = await make.anonymous.json<{ acronym: string }>('GET', course.university['@id'])
    return { ...course, acronym, other: await make.subject(course.degree) }
  }

  test('queda disponible para reseñar', async ({ page, make }) => {
    const { professor, degree, acronym, other } = await setup(make)
    await openAs(page, await make.student(), `/professors/${professor.id}`)
    await addSubject(page, new RegExp(`^\\s*${acronym}\\s*$`), degree.name, other.name)
    const links = await make.anonymous.list<{ subject: string }>(`/api/professor_subjects?professor=${professor.id}`)
    expect(links.map((l) => l.subject)).toContain(other['@id'])
  })

  test('se puede reseñar sin recargar', async ({ page, make }) => {
    const { professor, degree, acronym, other } = await setup(make)
    await openAs(page, await make.student(), `/professors/${professor.id}`)
    await addSubject(page, new RegExp(`^\\s*${acronym}\\s*$`), degree.name, other.name)
    const form = page.locator('form').filter({ has: page.getByRole('button', { name: 'Enviar reseña' }) })
    await form.locator('select').selectOption({ label: other.name })
    for (let i = 0; i < 3; i++) await form.getByRole('button', { name: '5', exact: true }).nth(i).click()
    const res = await during(page, 'POST', /\/api\/reviews$/, () =>
      form.getByRole('button', { name: 'Enviar reseña' }).click(),
    )
    expect(res.status()).toBe(201)
  })
})
