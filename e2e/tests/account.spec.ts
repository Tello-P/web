import { test, expect } from '../support/fixtures'
import { PASSWORD } from '../support/env'
import { during, field, openAs } from '../support/ui'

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

  expect((await make.summary(professor)).subjects[0]).toMatchObject({ reviewCount: 4, published: false })
  expect((await make.anonymous.raw('POST', '/login', { email: user.email, password: user.password })).status()).toBe(
    401,
  )
  expect(await make.admin.json('GET', `/api/users/${user.id}`)).not.toHaveProperty('university')

  // Con el mismo correo se empieza de cero.
  await make.anonymous.json('POST', '/register', { email: user.email, plainPassword: user.password })
})
