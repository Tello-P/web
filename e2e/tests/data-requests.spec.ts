import { test, expect } from '../support/fixtures'
import { ADMIN, EMAIL_DOMAIN } from '../support/env'
import { choose, during, field, open, openAs, row } from '../support/ui'
import { letters, uid } from '../support/unique'
import type { Resource } from '../support/api'

test.describe('Formulario de derechos', () => {
  test('un visitante lo envía desde la ficha y llega al panel', async ({ page, make, adminPage }) => {
    const professor = await make.professor()
    const name = `Titular ${letters(10)}`
    const message = `Mensaje ${uid()}`
    await open(page, `/professors/${professor.id}`)
    await page.getByRole('button', { name: 'Soy este profesor' }).click()
    await page.getByRole('radio', { name: 'Corrección de datos incorrectos' }).check()
    await field(page, 'Tu nombre completo').fill(name)
    await field(page, 'Email institucional').fill(`${uid()}@${EMAIL_DOMAIN}`)
    await field(page, 'Explica brevemente tu solicitud').fill(message)
    const res = await during(page, 'POST', /\/api\/data_requests$/, () =>
      page.getByRole('button', { name: 'Enviar solicitud' }).click(),
    )
    expect(res.status()).toBe(201)
    await expect(page.getByText('Solicitud enviada correctamente.')).toBeVisible()

    await openAs(adminPage, ADMIN, '/admin/data-requests')
    const item = row(adminPage, name)
    await expect(item).toContainText('rectificacion')
    await expect(item).toContainText(message)
  })

  test('nombre y correo son obligatorios', async ({ page, seed }) => {
    await open(page, `/professors/${seed.course.professor.id}`)
    await page.getByRole('button', { name: 'Soy este profesor' }).click()
    await page.getByRole('button', { name: 'Enviar solicitud' }).click()
    await expect(field(page, 'Tu nombre completo')).toBeFocused()
    await expect(page.getByText('Solicitud enviada correctamente.')).toHaveCount(0)
  })

  test('el honeypot descarta en silencio', async ({ make }) => {
    const { id } = await make.anonymous.json<Resource>('POST', '/api/data_requests', {
      type: 'supresion',
      requesterName: 'Bot',
      requesterEmail: 'bot@udp.test',
      honeypot: 'relleno',
    })
    expect((await make.admin.raw('GET', `/api/data_requests/${id}`)).status()).toBe(404)
  })
})

test.describe('Panel RGPD', () => {
  test('pasar a revisión y rechazar', async ({ page, make }) => {
    const request = await make.dataRequest(await make.professor())
    await openAs(page, ADMIN, '/admin/data-requests')
    const item = page.locator('li').filter({ hasText: request.requesterName })
    await expect(item).toContainText('pending')
    await item.getByRole('button', { name: 'Pasar a revisión' }).click()
    await expect(item).toContainText('in_review')
    await item.getByRole('button', { name: 'Rechazar' }).click()
    await expect(item).toContainText('rejected')
    await expect(item.getByRole('button')).toHaveCount(0)
  })

  test('no se resuelve sin acreditar la identidad', async ({ make }) => {
    const professor = await make.professor()
    const { id } = await make.dataRequest(professor)
    const resolve = (action: string) => make.admin.raw('POST', `/api/data_requests/${id}/resolve`, { action })
    expect((await resolve('resolve')).status()).toBe(409)
    expect((await resolve('verify_identity')).status()).toBe(409)
    expect((await resolve('move_to_in_review')).status()).toBe(200)
    expect((await resolve('resolve')).status()).toBe(409)
    expect((await make.getProfessor(professor.id)).fullName).toBe(professor.fullName)
  })

  test('supresión completa desde el panel: revisión, identidad y borrado', async ({ page, make }) => {
    const { professor, link } = await make.course()
    await make.review(await make.student(), link)
    const request = await make.dataRequest(professor)
    await openAs(page, ADMIN, '/admin/data-requests')
    const item = page.locator('li').filter({ hasText: request.requesterName })
    const button = (name: string) => item.getByRole('button', { name })

    await button('Pasar a revisión').click()
    await expect(item).toContainText('Para resolverla, verifica antes la identidad del solicitante.')
    await expect(button('Marcar resuelta')).toBeDisabled()
    await button('Verificar identidad').click()
    await expect(item).toContainText('Identidad verificada el')
    await expect(button('Verificar identidad')).toHaveCount(0)
    await button('Marcar resuelta').click()
    await expect(item).toContainText('resolved')
    await expect(item.getByRole('button')).toHaveCount(0)

    expect(await make.getProfessor(professor.id)).toMatchObject({
      fullName: 'Datos suprimidos por solicitud RGPD',
      reviewCount: 0,
      globalRatingCache: 0,
    })
    expect(await make.reviewsOf(professor)).toEqual([])
  })

  test('una supresión sin ficha exige elegirla en el panel', async ({ page, make }) => {
    const professor = await make.professor()
    const request = await make.dataRequest(null)
    await openAs(page, ADMIN, '/admin/data-requests')
    const item = page.locator('li').filter({ hasText: request.requesterName })
    await item.getByRole('button', { name: 'Pasar a revisión' }).click()
    await item.getByRole('button', { name: 'Verificar identidad' }).click()
    await expect(item).toContainText('indica antes qué ficha de profesor hay que suprimir')
    const resolve = item.getByRole('button', { name: 'Marcar resuelta' })
    await expect(resolve).toBeDisabled()
    await field(page, 'Buscar la ficha del profesor', item).fill(professor.fullName)
    await choose(field(page, 'Ficha afectada', item), professor.fullName)
    await resolve.click()
    await expect(item).toContainText('resolved')
    expect((await make.getProfessor(professor.id)).fullName).toBe('Datos suprimidos por solicitud RGPD')
  })

  test('volver a pendiente permite revisarla de nuevo', async ({ page, make }) => {
    const request = await make.dataRequest(await make.professor(), 'oposicion')
    await openAs(page, ADMIN, '/admin/data-requests')
    const item = page.locator('li').filter({ hasText: request.requesterName })
    await item.getByRole('button', { name: 'Pasar a revisión' }).click()
    await item.getByRole('button', { name: 'Volver a pendiente' }).click()
    await expect(item).toContainText('pending')
    await expect(item.getByRole('button', { name: 'Pasar a revisión' })).toBeVisible()
  })
})
