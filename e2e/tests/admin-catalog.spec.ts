import { test, expect } from '../support/fixtures'
import { ADMIN } from '../support/env'
import type { Named } from '../support/api'
import { choose, during, field, openAs, row } from '../support/ui'
import { letters, professorName, uid } from '../support/unique'
import type { Page } from '@playwright/test'

const tab = (page: Page, name: string) => page.getByRole('button', { name, exact: true }).click()
const card = (page: Page, heading: string) =>
  page
    .locator('div')
    .filter({ has: page.locator('> h2').filter({ hasText: heading }) })
    .last()
/** Panel del listado: el que tiene la tabla. */
const list = (page: Page) =>
  page
    .locator('div')
    .filter({ has: page.locator('> table') })
    .last()
/** La fila en edición es la única con el botón Cancelar (Guardar cambia de texto al guardar). */
const editing = (page: Page) => page.locator('tr').filter({ has: page.getByRole('button', { name: 'Cancelar' }) })

async function save(page: Page) {
  await editing(page).getByRole('button', { name: 'Guardar' }).click()
  await expect(editing(page)).toHaveCount(0)
}

test('universidad: crear, editar y borrar', async ({ page, make }) => {
  const id = uid()
  const name = `Universidad ${letters(10)}`
  await openAs(page, ADMIN, '/admin/catalog')
  const form = card(page, 'Nueva universidad')
  await field(page, 'Nombre', form).fill(name)
  await field(page, 'Acrónimo', form).fill('E2E')
  await field(page, 'Dominio email', form).fill(`${id}.e2e.test`)
  await form.getByRole('button', { name: 'Añadir universidad' }).click()
  await row(page, name).getByRole('button', { name: 'Editar' }).click()
  await editing(page).getByPlaceholder('Nombre').fill(`${name} bis`)
  await save(page)
  await expect(page.getByRole('cell', { name: `${name} bis` })).toBeVisible()

  const saved = (await make.anonymous.list<Named>('/api/universities')).find((u) => u.name === `${name} bis`)
  expect(saved).toMatchObject({ acronym: 'E2E' })
  // El dominio solo lo ve el admin: público permitiría enumerar qué correos se admiten.
  expect(saved).not.toHaveProperty('emailDomain')
  expect(await make.admin.json('GET', saved!['@id'])).toMatchObject({ emailDomain: `${id}.e2e.test` })

  page.once('dialog', (d) => d.accept())
  await row(page, `${name} bis`).getByRole('button', { name: 'Eliminar' }).click()
  await expect(page.getByRole('cell', { name: `${name} bis` })).toHaveCount(0)
  expect((await make.anonymous.raw('GET', saved!['@id'])).status()).toBe(404)
})

test('universidad: cambiar solo el nombre no obliga a reescribir el dominio', async ({ page, make }) => {
  const university = await make.admin.json<Named>('POST', '/api/universities', {
    name: `Universidad ${letters(10)}`,
    acronym: 'E2E',
    emailDomain: `${uid()}.e2e.test`,
  })
  try {
    await openAs(page, ADMIN, '/admin/catalog')
    await row(page, university.name).getByRole('button', { name: 'Editar' }).click()
    await editing(page).getByPlaceholder('Nombre').fill(`${university.name} bis`)
    const res = await during(page, 'PUT', /\/api\/universities\//, () =>
      editing(page).getByRole('button', { name: 'Guardar' }).click(),
    )
    expect(res.status()).toBe(200)
  } finally {
    await make.admin.json('DELETE', university['@id'])
  }
})

test('no se borra un elemento del que cuelga otro', async ({ page, make, guard }) => {
  guard.allow(/409.*\/api\/degrees\//)
  const { university, degree } = await make.degree()
  await make.subject(degree)
  await openAs(page, ADMIN, '/admin/catalog')
  await tab(page, 'Grados')
  await choose(field(page, 'Filtrar por universidad'), university.name)
  const messages: string[] = []
  page.on('dialog', async (d) => {
    messages.push(d.type())
    await d.accept()
  })
  await row(page, degree.name).getByRole('button', { name: 'Eliminar' }).click()
  // Confirmación y, después, el aviso de que no se pudo.
  await expect.poll(() => messages).toEqual(['confirm', 'alert'])
  await expect(page.getByRole('cell', { name: degree.name })).toBeVisible()
  expect((await make.anonymous.raw('GET', degree['@id'])).status()).toBe(200)
})

test('grado: crear, editar y borrar', async ({ page, make }) => {
  const university = await make.anyUniversity()
  const name = `Grado ${letters(10)}`
  await openAs(page, ADMIN, '/admin/catalog')
  await tab(page, 'Grados')
  await choose(field(page, 'Filtrar por universidad'), university.name)
  const form = card(page, 'Nuevo grado')
  await choose(field(page, 'Universidad', form), university.name)
  await field(page, 'Nombre del grado', form).fill(name)
  await form.getByRole('button', { name: 'Añadir grado' }).click()
  await row(page, name).getByRole('button', { name: 'Editar' }).click()
  await editing(page).getByRole('textbox').fill(`${name} bis`)
  await save(page)
  await expect(page.getByRole('cell', { name: `${name} bis` })).toBeVisible()
  page.once('dialog', (d) => d.accept())
  await row(page, `${name} bis`).getByRole('button', { name: 'Eliminar' }).click()
  await expect(page.getByRole('cell', { name: `${name} bis` })).toHaveCount(0)
  const degrees = await make.anonymous.list<Named>(`/api/degrees?university=${university.id}`)
  expect(degrees.some((d) => d.name.startsWith(name))).toBe(false)
})

test('asignatura: crear, editar y borrar', async ({ page, make }) => {
  const { university, degree } = await make.degree()
  const name = `Asignatura ${letters(10)}`
  await openAs(page, ADMIN, '/admin/catalog')
  await tab(page, 'Asignaturas')
  await choose(field(page, 'Filtrar por universidad', list(page)), university.name)
  await choose(field(page, 'Filtrar por grado', list(page)), degree.name)
  await expect(page.getByText('Sin asignaturas para este grado.')).toBeVisible()
  const form = card(page, 'Nueva asignatura')
  await choose(field(page, 'Grado', form), degree.name)
  await field(page, 'Nombre', form).fill(name)
  await field(page, 'Año', form).fill('4')
  await form.getByRole('button', { name: 'Añadir asignatura' }).click()
  await expect(row(page, name)).toContainText('4º')
  await row(page, name).getByRole('button', { name: 'Editar' }).click()
  await editing(page).getByPlaceholder('Nombre').fill(`${name} bis`)
  await editing(page).getByPlaceholder('Año').fill('1')
  await save(page)
  await expect(row(page, `${name} bis`)).toContainText('1º')
  page.once('dialog', (d) => d.accept())
  await row(page, `${name} bis`).getByRole('button', { name: 'Eliminar' }).click()
  await expect(page.getByText('Sin asignaturas para este grado.')).toBeVisible()
  expect(await make.anonymous.list(`/api/subjects?degree=${degree.id}`)).toEqual([])
})

test('profesor: el que crea un admin nace publicado', async ({ page, make }) => {
  const name = professorName()
  await openAs(page, ADMIN, '/admin/catalog')
  await tab(page, 'Profesores')
  const input = field(page, 'Nombre completo')
  await input.fill(name)
  await page.getByRole('button', { name: 'Añadir', exact: true }).click()
  await expect(input).toHaveValue('')
  const [found] = await make.anonymous.list<{ fullName: string; status: string }>(
    `/api/professors/search?name=${encodeURIComponent(name)}`,
  )
  expect(found).toMatchObject({ fullName: name, status: 'published' })
})

test('profesor: buscar, editar y borrar', async ({ page, make }) => {
  const professor = await make.professor()
  await openAs(page, ADMIN, '/admin/catalog')
  await tab(page, 'Profesores')
  await page.getByPlaceholder('Buscar por nombre…').fill(professor.fullName.toUpperCase())
  await expect(row(page, professor.fullName)).toContainText('published')
  await row(page, professor.fullName).getByRole('button', { name: 'Editar' }).click()
  await editing(page).getByRole('textbox').fill(`${professor.fullName} Bis`)
  await save(page)
  await expect(page.getByRole('cell', { name: `${professor.fullName} Bis` })).toBeVisible()
  expect((await make.getProfessor(professor.id)).fullName).toBe(`${professor.fullName} Bis`)
  page.once('dialog', (d) => d.accept())
  await row(page, `${professor.fullName} Bis`).getByRole('button', { name: 'Eliminar' }).click()
  await expect(page.getByRole('cell', { name: `${professor.fullName} Bis` })).toHaveCount(0)
  expect((await make.admin.raw('GET', `/api/professors/${professor.id}`)).status()).toBe(404)
})
