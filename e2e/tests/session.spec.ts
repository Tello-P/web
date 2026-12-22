import { test, expect } from '../support/fixtures'
import { ADMIN, API_URL } from '../support/env'
import { during, field, open, openAs, signIn } from '../support/ui'

const logoutButton = { name: 'Salir' }

test('la sesión sobrevive a recargas sucesivas con la cookie de refresco', async ({ page, make }) => {
  await openAs(page, await make.student(), '/')
  // Dos veces: cada recarga gasta un token de un solo uso y recibe otro.
  for (let i = 0; i < 2; i++) {
    const res = await during(page, 'POST', /\/token\/refresh$/, () => page.reload())
    expect(res.status()).toBe(200)
    await expect(page.getByRole('button', logoutButton)).toBeVisible()
  }
})

for (const path of ['/settings', '/contribute']) {
  test(`recargar ${path} mantiene la página`, async ({ page, make }) => {
    await openAs(page, await make.student(), path)
    await page.reload()
    await expect(page.getByRole('button', logoutButton)).toBeVisible()
    await expect(page).toHaveURL(path)
  })
}

test('recargar una página de administración mantiene la página', async ({ page }) => {
  for (const path of ['/admin/catalog', '/admin/moderation', '/admin/reports', '/admin/data-requests']) {
    await openAs(page, ADMIN, path)
    await page.reload()
    await expect(page.getByRole('button', logoutButton)).toBeVisible()
    await expect(page).toHaveURL(path)
  }
})

test('una sesión caducada lleva al login desde una página protegida', async ({ page, context, make }) => {
  await openAs(page, await make.student(), '/settings')
  await context.clearCookies()
  await page.reload()
  await expect(page).toHaveURL('/login?redirect=/settings')
})

test('el token de acceso no se guarda en el navegador y la cookie es HttpOnly', async ({ page, context, make }) => {
  const user = await make.student()
  await open(page, '/login')
  await field(page, 'Email institucional').fill(user.email)
  await field(page, 'Contraseña').fill(user.password)
  const res = await during(page, 'POST', /\/login$/, () =>
    page.getByRole('main').getByRole('button', { name: 'Entrar' }).click(),
  )
  const { token } = (await res.json()) as { token: string }
  await expect(page.getByRole('button', logoutButton)).toBeVisible()

  const visible = await page.evaluate(() =>
    JSON.stringify([{ ...localStorage }, { ...sessionStorage }, document.cookie]),
  )
  expect(visible).not.toContain(token)
  expect(visible).not.toMatch(/eyJ|refresh_token/)

  const cookie = (await context.cookies(API_URL)).find((c) => c.name === 'refresh_token')
  expect(cookie).toMatchObject({ httpOnly: true, sameSite: 'Lax' })
})

test('el token de refresco es de un solo uso', async ({ context, make, playwright }) => {
  await signIn(context, await make.student())
  const cookie = (await context.cookies(API_URL)).find((c) => c.name === 'refresh_token')!
  const fresh = await playwright.request.newContext()
  const headers = { Cookie: `refresh_token=${cookie.value}` }
  expect((await fresh.post(`${API_URL}/token/refresh`, { headers })).status()).toBe(200)
  await fresh.dispose()
  const again = await playwright.request.newContext()
  expect((await again.post(`${API_URL}/token/refresh`, { headers })).status()).toBe(401)
  await again.dispose()
})

test('salir cierra la sesión también en el servidor', async ({ page, context, make, playwright }) => {
  await openAs(page, await make.student(), '/')
  const cookie = (await context.cookies(API_URL)).find((c) => c.name === 'refresh_token')!
  const res = await during(page, 'POST', /\/logout$/, () => page.getByRole('button', logoutButton).click())
  expect(res.status()).toBe(204)
  await expect(page.getByRole('link', { name: 'Entrar' })).toBeVisible()

  const stolen = await playwright.request.newContext()
  const replay = await stolen.post(`${API_URL}/token/refresh`, { headers: { Cookie: `refresh_token=${cookie.value}` } })
  expect(replay.status()).toBe(401)
  await stolen.dispose()

  await page.reload()
  await expect(page.getByRole('link', { name: 'Entrar' })).toBeVisible()
  await expect(page.getByRole('button', logoutButton)).toHaveCount(0)
})

test('salir desde una página protegida la abandona', async ({ page, make }) => {
  await openAs(page, await make.student(), '/settings')
  await page.getByRole('button', logoutButton).click()
  await expect(page.getByRole('link', { name: 'Entrar' })).toBeVisible()
  await expect(page).toHaveURL('/')
})
