import { test, expect } from '../support/fixtures'
import { ADMIN } from '../support/env'
import type { Resource } from '../support/api'
import { waitForMail } from '../support/mailpit'
import { action, confirm, during, field, open, openAs, outcome, pick, REPORTED, row } from '../support/ui'
import { uid } from '../support/unique'
import type { Page } from '@playwright/test'

const dialog = (page: Page) => page.getByRole('dialog')
const send = (page: Page) =>
  during(page, 'POST', /\/api\/reports$/, () => dialog(page).getByRole('button', { name: 'Enviar aviso' }).click())
const received = (page: Page) =>
  expect(page.getByRole('dialog', { name: 'Recibido, lo estamos revisando' })).toBeVisible()
const notices = (page: Page) => page.getByText(REPORTED)

test.describe('Sin cuenta', () => {
  test('avisar de una ficha: aviso público al momento y sin él tras desestimar, también si insisten', async ({
    page,
    otherPage,
    make,
  }) => {
    const { professor } = await make.published()
    const path = `/professors/${professor.id}`
    await open(page, path)
    await expect(notices(page)).toHaveCount(0)
    await page.getByRole('button', { name: 'Avísanos' }).click()
    await pick(dialog(page), '¿Dónde está el error?', 'En el nombre o la ficha')
    await pick(dialog(page), 'Motivo', 'Un dato está mal')
    expect((await send(page)).status()).toBe(201)
    await received(page)
    await page.getByRole('button', { name: 'Volver a la ficha' }).click()
    await expect(notices(page)).toHaveCount(1)
    // No oculta nada ni cambia la nota.
    await expect(page.getByRole('figure').first()).toContainText(/8,0\s*\/\s*10/)

    await openAs(otherPage, ADMIN, '/admin/moderation')
    const item = row(otherPage, `Docente: ${professor.fullName}`)
    await action(item, 'Desestimar').click()
    await outcome(otherPage, 'Denuncia desestimada.')
    await expect(item).toHaveCount(0)
    await page.reload()
    await expect(page.getByRole('figure').first()).toBeVisible()
    await expect(notices(page)).toHaveCount(0)

    // La siguiente entra en la cola, pero no reactiva el aviso.
    await make.report({ professor: professor['@id'] })
    expect((await make.queued(professor.id))?.reported).toBe(true)
    expect((await make.summary(professor)).reported).toBe(false)
    await page.reload()
    await expect(page.getByRole('figure').first()).toBeVisible()
    await expect(notices(page)).toHaveCount(0)
  })

  test('«Ya lo he corregido»: se cambia el dato, desaparece el aviso y escribe a quien avisó', async ({
    page,
    otherPage,
    make,
    request,
  }) => {
    const { professor, subject } = await make.published()
    const contact = `aviso-${uid()}@correo.test`
    await open(page, `/professors/${professor.id}`)
    await page.getByRole('button', { name: 'Avísanos' }).click()
    await pick(dialog(page), '¿Dónde está el error?', `En la asignatura ${subject.name}`)
    await pick(dialog(page), 'Motivo', 'Un dato está mal')
    await field(page, 'Qué has visto', dialog(page)).fill('El nombre lleva tilde')
    await field(page, 'Tu correo', dialog(page)).fill(contact)
    await send(page)
    await received(page)
    await waitForMail(request, contact, 'Hemos recibido tu denuncia')
    expect((await make.summary(professor)).subjects[0].reported).toBe(true)

    await openAs(otherPage, ADMIN, '/admin/moderation')
    const item = row(otherPage, `Asignatura: ${subject.name}`)
    await expect(item).toContainText('El nombre lleva tilde')
    await action(item, 'Corregir datos').click()
    await field(otherPage, 'Nombre', item).fill(`${subject.name} corregida`)
    await item.getByRole('button', { name: 'Guardar' }).click()
    await outcome(otherPage, 'Guardado:')
    const fixed = row(otherPage, `Asignatura: ${subject.name} corregida`)
    await action(fixed, 'Ya lo he corregido').click()
    await outcome(otherPage, 'el dato ya está bien')
    await expect(fixed).toHaveCount(0)

    await waitForMail(request, contact, 'Hemos revisado tu denuncia')
    await page.reload()
    await expect(page.getByRole('heading', { name: `${subject.name} corregida` })).toBeVisible()
    await expect(notices(page)).toHaveCount(0)
  })

  test('denunciar una reseña: dar la razón la oculta y la ficha vuelve a esperar', async ({
    page,
    otherPage,
    make,
  }) => {
    const { professor } = await make.published()
    await open(page, `/professors/${professor.id}`)
    await page.getByRole('button', { name: 'Denunciar' }).first().click()
    await pick(dialog(page), 'Motivo', 'Otro motivo')
    await dialog(page).getByRole('button', { name: 'Enviar aviso' }).click()
    await expect(dialog(page)).toContainText('Cuéntanos qué has visto para poder revisarlo.')
    const reason = `Motivo ${uid()}`
    await field(page, 'Qué has visto', dialog(page)).fill(reason)
    await send(page)
    await received(page)
    await page.reload()
    await expect(notices(page)).toHaveCount(1)
    // Lo que escribió es privado.
    await expect(page.getByText(reason)).toHaveCount(0)

    await openAs(otherPage, ADMIN, '/admin/moderation')
    const item = otherPage.getByRole('main').locator('li[data-row]').filter({ hasText: reason })
    await action(item, 'Dar la razón').click()
    await outcome(otherPage, 'La reseña está oculta y ya no cuenta')
    await page.reload()
    await expect(page.getByText(/Solo hay 4\s+reseñas/)).toBeVisible()
    expect(await make.reviewsOf(professor)).toHaveLength(4)
  })

  test('un contenido ilegal exige explicación y correo', async ({ page, make, seed }) => {
    await open(page, `/professors/${seed.course.professor.id}`)
    await page.getByRole('button', { name: 'Avísanos' }).click()
    await pick(dialog(page), '¿Dónde está el error?', 'En el nombre o la ficha')
    await pick(dialog(page), 'Motivo', 'Creo que es ilegal')
    await dialog(page).getByRole('button', { name: 'Enviar aviso' }).click()
    await expect(dialog(page)).toContainText('Escribe un correo: tenemos que poder contestarte.')
    const professor = seed.course.professor['@id']
    for (const extra of [{}, { reasonOtherText: 'x' }, { contactEmail: 'a@b.test' }]) {
      const res = await make.anonymous.raw('POST', '/api/reports', {
        professor,
        reason: 'illegal',
        honeypot: '',
        ...extra,
      })
      expect(res.status(), JSON.stringify(extra)).toBe(422)
    }
  })

  test('el campo trampa descarta sin decirlo', async ({ make }) => {
    const professor = await make.professor()
    const { id } = await make.report({ professor: professor['@id'] }, { honeypot: 'relleno' })
    expect((await make.admin.raw('GET', `/api/reports/${id}`)).status()).toBe(404)
    expect((await make.summary(professor)).reported).toBe(false)
  })

  test('se denuncia una sola cosa, y solo si es pública', async ({ make }) => {
    const student = await make.student()
    const pending = await make.professor(student.api)
    const { professor, subject } = await make.course()
    const post = async (body: object) =>
      (await make.anonymous.raw('POST', '/api/reports', { reason: 'wrong_data', honeypot: '', ...body })).status()
    expect(await post({ professor: pending['@id'] })).toBe(404)
    expect(await post({ professor: professor['@id'], subject: subject['@id'] })).toBe(422)
    expect(await post({})).toBe(422)
  })
})

test('con cuenta no se denuncia dos veces lo mismo mientras siga pendiente', async ({ page, make, guard }) => {
  guard.allow(/409.*\/api\/reports$/)
  const { professor } = await make.course()
  await openAs(page, await make.student(), `/professors/${professor.id}`)
  for (const status of [201, 409]) {
    await page.getByRole('button', { name: 'Avísanos' }).click()
    await pick(dialog(page), '¿Dónde está el error?', 'En el nombre o la ficha')
    await pick(dialog(page), 'Motivo', 'Es inapropiado')
    expect((await send(page)).status()).toBe(status)
    if (status === 201) await page.getByRole('button', { name: 'Volver a la ficha' }).click()
  }
  await expect(dialog(page).getByRole('alert')).toContainText('Ya tienes una denuncia pendiente')
})

test('muchas denuncias no retiran nada solas ni dicen cuántas hay', async ({ page, make }) => {
  const { professor } = await make.published()
  for (let i = 0; i < 6; i++) await make.report({ professor: professor['@id'] }, { reason: 'inappropriate' })
  await open(page, `/professors/${professor.id}`)
  await expect(page.getByRole('figure').first()).toContainText(/8,0/)
  await expect(notices(page)).toHaveCount(1)
  expect(await make.summary(professor)).toMatchObject({ reported: true, overall: { reviewCount: 5 } })
})

test('dar la razón sobre un docente pide confirmación y oculta la ficha', async ({ page, make }) => {
  const { professor } = await make.published()
  const { id } = await make.report({ professor: professor['@id'] })
  await openAs(page, ADMIN, '/admin/moderation')
  await action(row(page, `Docente: ${professor.fullName}`), 'Dar la razón').click()
  await confirm(page, 'Dar la razón')
  await outcome(page, 'La ficha del docente está oculta.')
  expect((await make.anonymous.raw('GET', professor['@id'])).status()).toBe(404)
  // Estado final.
  expect((await make.admin.raw('POST', `/api/reports/${id}/resolve`, { action: 'dismiss' })).status()).toBe(409)
})

test('el panel de denuncias: decidir con nota interna y verla en el historial', async ({ page, make }) => {
  const professor = await make.professor()
  const text = `Detalle ${uid()}`
  const report: Resource = await make.report(
    { professor: professor['@id'] },
    { reason: 'other', reasonOtherText: text },
  )
  await openAs(page, ADMIN, '/admin/reports')
  const item = page
    .getByRole('region', { name: /^Pendientes/ })
    .locator('li[data-row]')
    .filter({ hasText: text })
  await item.getByRole('button', { name: /^Añadir nota interna/ }).click()
  await field(page, 'Nota interna', item).fill('Revisado con la guía docente')
  await action(item, 'Desestimar').click()
  await outcome(page, 'Denuncia desestimada.')
  await expect(item).toHaveCount(0)
  const past = page
    .getByRole('region', { name: /^Historial/ })
    .getByRole('listitem')
    .filter({ hasText: text })
  await expect(past).toContainText('Desestimada')
  await expect(past).toContainText('Nota interna: Revisado con la guía docente')
  expect(await make.admin.json('GET', report['@id'])).toMatchObject({ status: 'dismissed' })
})
