import { test, expect } from '../support/fixtures'
import { PASSWORD } from '../support/env'
import { during, field, openAs } from '../support/ui'
import { uid } from '../support/unique'

test('cambiar el alias se refleja en las reseñas ya publicadas', async ({ page, make }) => {
  const { professor, link } = await make.course()
  const user = await make.student()
  await make.review(user, link)
  const alias = `nuevo.${uid()}`
  await openAs(page, user, '/settings')
  await expect(field(page, 'Nombre de usuario')).toHaveValue(user.username)
  await expect(page.getByRole('button', { name: 'Guardar cambios' })).toBeDisabled()
  await field(page, 'Nombre de usuario').fill(alias)
  await page.getByRole('button', { name: 'Guardar cambios' }).click()
  await expect(page.getByText('Nombre de usuario actualizado correctamente.')).toBeVisible()
  expect((await make.reviewsOf(professor))[0].username).toBe(alias)
  await page.reload()
  await expect(field(page, 'Nombre de usuario')).toHaveValue(alias)
})

test('rechaza un alias con caracteres no válidos', async ({ page, make, guard }) => {
  guard.allow(/422.*\/api\/users\//)
  const user = await make.student()
  await openAs(page, user, '/settings')
  await expect(field(page, 'Nombre de usuario')).toHaveValue(user.username)
  await field(page, 'Nombre de usuario').fill('con espacios')
  await page.getByRole('button', { name: 'Guardar cambios' }).click()
  await expect(page.getByText('El nombre de usuario solo puede contener letras')).toBeVisible()
  expect(await user.api.json('GET', '/api/me')).toMatchObject({ username: user.username })
})

test('rechaza un alias que ya usa otra cuenta', async ({ page, make, guard }) => {
  guard.allow(/409.*\/api\/users\//)
  const [user, other] = await Promise.all([make.student(), make.student()])
  await openAs(page, user, '/settings')
  await expect(field(page, 'Nombre de usuario')).toHaveValue(user.username)
  await field(page, 'Nombre de usuario').fill(other.username)
  await page.getByRole('button', { name: 'Guardar cambios' }).click()
  await expect(page.getByText('Ese nombre de usuario ya está en uso.')).toBeVisible()
})

test('cambiar la contraseña exige la actual', async ({ page, make, guard }) => {
  guard.allow(/403.*\/password\/change/)
  const user = await make.student()
  const newPassword = `${PASSWORD}-cambiada`
  await openAs(page, user, '/settings')
  await field(page, 'Contraseña actual').fill('no-es-la-actual')
  await field(page, 'Contraseña nueva').fill(newPassword)
  await page.getByRole('button', { name: 'Cambiar contraseña' }).click()
  await expect(page.getByText('La contraseña actual no es correcta.')).toBeVisible()

  await field(page, 'Contraseña actual').fill(user.password)
  await page.getByRole('button', { name: 'Cambiar contraseña' }).click()
  await expect(page.getByText('Contraseña actualizada.')).toBeVisible()

  const login = (password: string) => make.anonymous.raw('POST', '/login', { email: user.email, password })
  expect((await login(user.password)).status()).toBe(401)
  expect((await login(newPassword)).status()).toBe(200)
})

test('darse de baja retira las reseñas, cierra la sesión y es definitivo', async ({ page, make }) => {
  const { professor, link } = await make.course()
  const user = await make.student()
  await make.review(user, link)
  await openAs(page, user, '/settings')
  const button = page.getByRole('button', { name: 'Dar de baja mi cuenta' })
  await expect(button).toBeDisabled()
  const confirmation = page.getByPlaceholder('BAJA')
  await confirmation.fill('baja')
  await expect(button).toBeDisabled()
  await confirmation.fill('BAJA')
  const res = await during(page, 'DELETE', /\/api\/users\//, () => button.click())
  expect(res.status()).toBe(204)
  await expect(page).toHaveURL('/')
  await expect(page.getByRole('link', { name: 'Entrar' })).toBeVisible()

  expect(await make.reviewsOf(professor)).toEqual([])
  expect(await make.getProfessor(professor.id)).toMatchObject({ reviewCount: 0, globalRatingCache: 0 })
  expect((await make.anonymous.raw('POST', '/login', { email: user.email, password: user.password })).status()).toBe(
    401,
  )
  const { username } = await make.admin.json<{ username: string }>('GET', `/api/users/${user.id}`)
  expect(username).toMatch(/^cuenta-eliminada-/)
})
