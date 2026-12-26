import { test, expect } from '../support/fixtures'
import { ADMIN, PASSWORD } from '../support/env'
import { during, field, openAs, pick } from '../support/ui'
import { uid } from '../support/unique'
import { readFileSync } from 'node:fs'

test('cambiar la contraseña exige la actual', async ({ page, make, guard }) => {
  guard.allow(/4(03|22).*\/password\/change/)
  const user = await make.student()
  const password = `${PASSWORD}-cambiada`
  const button = page.getByRole('button', { name: 'Cambiar contraseña' })
  await openAs(page, user, '/settings')
  await field(page, 'Contraseña actual').fill('no-es-la-actual')
  await field(page, 'Contraseña nueva').fill(password)
  const wrong = await during(page, 'POST', /\/password\/change$/, () => button.click())
  expect(wrong.status()).toBeGreaterThanOrEqual(400)
  await expect(page.getByText('Contraseña cambiada.')).toHaveCount(0)
  await expect(page.getByText(/actual no es correcta|no es correcta/i)).toBeVisible()

  await field(page, 'Contraseña actual').fill(user.password)
  await button.click()
  await expect(page.getByText('Contraseña cambiada.')).toBeVisible()
  await expect(field(page, 'Contraseña actual')).toHaveValue('')

  const login = async (value: string) =>
    (await make.anonymous.raw('POST', '/login', { email: user.email, password: value })).status()
  expect(await login(user.password)).toBe(401)
  expect(await login(password)).toBe(200)
})

test('darse de baja retira las reseñas, cierra la sesión y es definitivo', async ({ page, make }) => {
  const { professor, link } = await make.course()
  await make.fill(link, [8, 8, 8, 8])
  const user = await make.student()
  await make.review(user, link)
  expect((await make.summary(professor)).subjects[0].published).toBe(true)

  await openAs(page, user, '/settings')
  const word = field(page, 'Escribe BAJA para confirmar')
  const button = page.getByRole('button', { name: 'Dar de baja mi cuenta' })
  await word.fill('sí')
  await button.click()
  await expect(page.getByText('Escribe BAJA para confirmarlo.')).toBeVisible()
  await word.fill('BAJA')
  const res = await during(page, 'DELETE', /\/api\/users\//, () => button.click())
  expect(res.status()).toBe(204)
  await expect(page).toHaveURL('/')

  expect((await make.summary(professor)).subjects[0]).toMatchObject({ reviewCount: 4, published: true })
  expect((await make.anonymous.raw('POST', '/login', { email: user.email, password: user.password })).status()).toBe(
    401,
  )
  expect(await make.admin.json('GET', `/api/users/${user.id}`)).not.toHaveProperty('university')

  // Con el mismo correo se empieza de cero.
  await make.anonymous.json('POST', '/register', { email: user.email, plainPassword: user.password })
})

test('descargar mis datos exige la contraseña, y otra petición no enseña el correo al admin', async ({
  page,
  otherPage,
  make,
  guard,
}) => {
  guard.allow(/403.*\/api\/me\/export/)
  const { link, subject } = await make.course()
  const user = await make.student()
  await make.review(user, link)
  await openAs(page, user, '/settings')
  const download = page.getByRole('button', { name: 'Descargar mis datos' })
  await field(page, 'Tu contraseña').fill('no-es-la-mia')
  await download.click()
  await expect(page.getByText('La contraseña no es correcta.')).toBeVisible()
  await field(page, 'Tu contraseña').fill(user.password)
  const [file] = await Promise.all([page.waitForEvent('download'), download.click()])
  const data = JSON.parse(readFileSync(await file.path(), 'utf8')) as {
    cuenta: { correo: string }
    resenas: { subject: { name: string } }[]
  }
  expect(data.cuenta.correo).toBe(user.email)
  expect(data.resenas.map((r) => r.subject.name)).toEqual([subject.name])

  const text = `Petición ${uid()}`
  await pick(page, '¿Qué necesitas?', 'Corregir un dato')
  await field(page, 'Explícanoslo').fill(text)
  await page.getByRole('button', { name: 'Enviar petición' }).click()
  await expect(page.getByText('Recibida.')).toBeVisible()
  await openAs(otherPage, ADMIN, '/admin/data-requests')
  const item = otherPage.getByRole('main').locator('li[data-row]').filter({ hasText: text })
  await expect(item.getByRole('link', { name: 'esta cuenta' })).toBeVisible()
  await expect(item).toContainText('Identidad verificada')
  await expect(item).not.toContainText('@')
})
