import { test, expect } from '../support/fixtures'
import { ADMIN } from '../support/env'
import type { Professor, Resource } from '../support/api'
import { waitForMail } from '../support/mailpit'
import {
  action,
  choose,
  confirm,
  during,
  field,
  fillReview,
  navigate,
  open,
  openAs,
  outcome,
  pick,
  row,
} from '../support/ui'
import { letters, professorName } from '../support/unique'
import type { Page } from '@playwright/test'

const NEW = 'No está en la lista'
const send = (page: Page) => page.getByRole('button', { name: 'Enviar propuesta' }).click()
const done = (page: Page) => expect(page.getByRole('heading', { name: 'Propuesta enviada' })).toBeVisible()

test('grado, asignatura y docente nuevos: invisibles hasta que se aprueban, luego correo y públicos', async ({
  page,
  otherPage,
  make,
  request,
  guard,
}) => {
  test.slow()
  // Una ficha pendiente no tiene resumen.
  guard.allow(/404.*\/summary$/)
  const student = await make.student()
  const { university } = await make.campus()
  const [degree, subject, professor] = [`Grado en ${letters(10)}`, `Asignatura ${letters(10)}`, professorName()]

  await openAs(page, student, '/contribute')
  await expect(page.getByRole('main')).toContainText(university.name)
  await choose(field(page, 'Grado'), NEW)
  await field(page, 'Nombre del grado').fill(degree)
  await field(page, 'Nombre de la asignatura').fill(subject)
  await field(page, 'Curso').selectOption('3')
  await field(page, 'Docente').fill(professor)
  await pick(page, '¿Quién es?', /^(Es una persona nueva|Ninguna de estas)/)
  const created = await during(page, 'POST', /\/api\/professor_subjects$/, () => send(page))
  await done(page)
  await expect(page.getByRole('main')).toContainText('Hasta que la aprobemos solo la ves tú.')
  const link = (await created.json()) as Resource & { professor: string }

  // Para los demás no existe.
  const other = await make.student()
  const id = link.professor.split('/').pop()!
  for (const api of [make.anonymous, other.api]) {
    expect((await api.raw('GET', link.professor)).status()).toBe(404)
    expect((await api.raw('GET', link['@id'])).status()).toBe(404)
    expect(await api.list(`/api/professors/search?q=${encodeURIComponent(professor)}`)).toEqual([])
    const degrees = await api.list<{ name: string }>(`/api/degrees?university=${university.id}`)
    expect(degrees.map((d) => d.name)).not.toContain(degree)
  }
  // Su autor puede reseñar ya, y ve lo que espera.
  await page.getByRole('link', { name: 'Escribir la reseña' }).click()
  await fillReview(page, [8, 5, 5])
  await page.getByRole('button', { name: 'Publicar reseña' }).click()
  await expect(page.getByText('Se verá cuando aprobemos la propuesta.')).toBeVisible()
  await open(page, '/contribute')
  const pending = page.getByRole('region', { name: 'Pendientes de aprobar' })
  await expect(pending.getByRole('listitem')).toHaveCount(4)
  await expect(pending.getByRole('link', { name: `Reseñar a ${professor} en ${subject}` })).toBeVisible()

  // Se aprueban en el orden de la cola: de lo general a lo concreto.
  await openAs(otherPage, ADMIN, '/admin/moderation')
  for (const name of [`Grado: ${degree}`, `Asignatura: ${subject}`, `Docente: ${professor}`, `Vínculo: ${professor}`]) {
    await action(row(otherPage, new RegExp(`^${name}`)), 'Aprobar').click()
    await outcome(otherPage, 'Ya es público.')
    await expect(row(otherPage, new RegExp(`^${name}`))).toHaveCount(0)
  }
  await waitForMail(request, student.email, 'Ya está publicado lo que propusiste')

  await otherPage.context().clearCookies()
  await open(otherPage, `/professors/${id}`)
  await expect(otherPage.getByRole('heading', { level: 1, name: professor })).toBeVisible()
  await expect(otherPage.getByText(/Solo hay 1\s+reseña/)).toBeVisible()
  await page.reload()
  await expect(pending.getByRole('listitem')).toHaveCount(0)
})

test('rechazar un grado rechaza lo que espera dentro, avisa y desaparece para su autor', async ({
  page,
  make,
  request,
}) => {
  const student = await make.student()
  const degree = await make.degree(student.api)
  const subject = await make.subject(degree, student.api)
  await openAs(page, ADMIN, '/admin/moderation')
  await action(row(page, `Grado: ${degree.name}`), 'Rechazar').click()
  await confirm(page, 'Rechazar')
  await outcome(page, `Rechazado: ${degree.name}`)
  await expect(row(page, `Asignatura: ${subject.name}`)).toHaveCount(0)
  await waitForMail(request, student.email, 'No hemos publicado lo que propusiste')
  expect((await student.api.raw('GET', degree['@id'])).status()).toBe(404)
  expect(await student.api.list('/api/me/proposals')).toEqual([])
})

test('no se aprueba una asignatura antes que su grado', async ({ page, make, guard }) => {
  guard.allow(/409.*\/moderate/)
  const student = await make.student()
  const degree = await make.degree(student.api)
  const subject = await make.subject(degree, student.api)
  await openAs(page, ADMIN, '/admin/moderation')
  const item = row(page, `Asignatura: ${subject.name}`)
  await action(item, 'Aprobar').click()
  await expect(item.getByRole('alert')).toBeVisible()
  expect((await make.anonymous.raw('GET', subject['@id'])).status()).toBe(404)
})

test('un docente que ya está se elige de la lista en vez de duplicarlo', async ({ page, make }) => {
  const { professor, degree } = await make.course()
  const subject = await make.subject(degree)
  await openAs(page, await make.student(), '/contribute')
  await choose(field(page, 'Grado'), degree.name)
  await choose(field(page, 'Asignatura'), subject.name)
  await field(page, 'Docente').fill(professor.fullName)
  await pick(page, '¿Quién es?', new RegExp(professor.fullName))
  let duplicated = false
  page.on('request', (r) => (duplicated ||= r.method() === 'POST' && r.url().endsWith('/api/professors')))
  await send(page)
  await done(page)
  expect(duplicated).toBe(false)
  const links = await make.admin.list<{ subject: string }>(`/api/professor_subjects?professor=${professor.id}`)
  expect(links.map((l) => l.subject)).toContain(subject['@id'])
})

test('repetir un vínculo da el mismo error si existe, si espera o si se rechazó', async ({ make }) => {
  const [author, other] = await Promise.all([make.student(), make.student()])
  const { subject, professor } = await make.course()
  const second = await make.subject((await make.course()).degree)
  const third = await make.subject((await make.course()).degree)
  await make.link(professor, second, author.api)
  const { id } = await make.link(professor, third, author.api)
  await make.moderate('professor_subjects', id, 'reject')
  const answers = new Set<string>()
  for (const s of [subject, second, third]) {
    const body = { professor: professor['@id'], subject: s['@id'] }
    const res = await other.api.raw('POST', '/api/professor_subjects', body)
    expect(res.status()).toBe(409)
    answers.add(((await res.json()) as { detail: string }).detail)
  }
  expect([...answers]).toHaveLength(1)
})

test('un grado o una asignatura que ya están no se pueden proponer otra vez', async ({ make }) => {
  const { api } = await make.student()
  const { degree, subject, university } = await make.course()
  const again = await Promise.all([
    api.raw('POST', '/api/degrees', { name: degree.name, university: university['@id'] }),
    api.raw('POST', '/api/subjects', { name: subject.name, year: 2, degree: degree['@id'] }),
  ])
  expect(again.map((r) => r.status())).toEqual([409, 409])
})

test('valida antes de enviar', async ({ page, make }) => {
  const degree = await make.degree()
  await openAs(page, await make.student(), '/contribute')
  await send(page)
  await expect(page.getByText('Elige un grado o di que no está en la lista.')).toBeVisible()
  await expect(field(page, 'Grado')).toBeFocused()
  await choose(field(page, 'Grado'), degree.name)
  await choose(field(page, 'Asignatura'), NEW)
  await field(page, 'Docente').fill('Profe 123 <b>')
  await send(page)
  await expect(page.getByText('Escribe el nombre de la asignatura.')).toBeVisible()
  await expect(page.getByText('Escribe solo nombre y apellidos')).toBeVisible()
  expect(await make.admin.list(`/api/subjects?degree=${degree.id}`)).toEqual([])
})

test('la universidad se puede cambiar, y sus grados y asignaturas salen en la lista', async ({ page, make }) => {
  const elsewhere = await make.newCampus()
  const degree = await make.degree(make.admin, elsewhere.university)
  const subject = await make.subject(degree)
  const own = await make.degree()
  await openAs(page, await make.student(), '/contribute')
  await expect(field(page, 'Grado').locator('option', { hasText: own.name })).toHaveCount(1)
  await choose(field(page, 'Universidad'), elsewhere.university.name)
  await choose(field(page, 'Grado'), degree.name)
  await choose(field(page, 'Asignatura'), subject.name)
  await field(page, 'Docente').fill('Nadie Conocido')
  await pick(page, '¿Quién es?', /nueva/)
  await send(page)
  await done(page)
  // En otra universidad se puede proponer, pero no reseñar.
  await expect(page.getByRole('link', { name: 'Escribir la reseña' })).toHaveCount(0)
})

test('un visitante entra antes de proponer', async ({ page }) => {
  await open(page, '/browse')
  await page.getByRole('main').getByRole('link', { name: 'Propón que lo añadamos' }).click()
  await expect(page).toHaveURL('/login?redirect=/contribute')
})

test('una ficha pendiente la ve quien la propuso y nadie más puede reseñarla', async ({ page, make, guard }) => {
  guard.allow(/404/)
  const [author, other] = await Promise.all([make.student(), make.student()])
  const { subject } = await make.course()
  const professor: Professor = await make.professor(author.api)
  const link = await make.link(professor, subject, author.api)
  await openAs(page, author, `/professors/${professor.id}`)
  await expect(page.getByText('De momento solo la ves tú.')).toBeVisible()
  await expect(page.getByRole('link', { name: 'Reseñar' })).toHaveAttribute('href', `/resenar/${link.id}`)
  await openAs(page, other, `/professors/${professor.id}`)
  await expect(page.getByRole('heading', { name: 'Docente no disponible' })).toBeVisible()
  await navigate(page, `/resenar/${link.id}`)
  await expect(page.getByRole('heading', { name: 'No se puede reseñar' })).toBeVisible()
})

test('una vez aprobado, su autor ya no puede cambiarlo', async ({ make }) => {
  const student = await make.student()
  const degree = await make.degree(student.api)
  const rename = () => student.api.raw('PUT', degree['@id'], { name: `Grado en ${letters(10)}` })
  expect((await rename()).status()).toBe(200)
  await make.moderate('degrees', degree.id, 'approve')
  expect((await rename()).status()).toBe(403)
})
