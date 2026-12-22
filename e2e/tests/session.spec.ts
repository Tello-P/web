import { test, expect } from '../support/fixtures'
import { ADMIN, API_URL } from '../support/env'
import { during, field, menu, open, openAs, signIn } from '../support/ui'
import type { BrowserContext } from '@playwright/test'

const refreshCookie = async (context: BrowserContext) =>
  (await context.cookies(API_URL)).find((c) => c.name === 'refresh_token')!

const STUDENT_PAGES = ['/mis-resenas', '/contribute', '/settings']
const ADMIN_PAGES = ['/admin/moderation', '/admin/reports', '/admin/data-requests', '/admin/catalog', '/admin/people']

test('la sesión sobrevive a recargas sucesivas en cualquier página protegida', async ({ page, make }) => {
  await openAs(page, await make.student(), '/')
  // Cada recarga gasta un token de un solo uso y recibe otro.
  for (const path of STUDENT_PAGES) {
    await open(page, path)
    const res = await during(page, 'POST', /\/token\/refresh$/, () => page.reload())
    expect(res.status()).toBe(200)
    await expect(page).toHaveURL(path)
  }
})

test('recargar una página de administración la mantiene', async ({ page }) => {
  await openAs(page, ADMIN, '/')
  for (const path of ADMIN_PAGES) {
    await open(page, path)
    await page.reload()
    await expect(page.locator('main h1')).toBeVisible()
    await expect(page).toHaveURL(path)
  }
})

test('una sesión caducada lleva a entrar', async ({ page, context, make }) => {
  await openAs(page, await make.student(), '/settings')
  await context.clearCookies()
  await page.reload()
  await expect(page).toHaveURL('/login?redirect=/settings')
})

test('el token de acceso no se guarda en el navegador y la cookie es HttpOnly', async ({ page, context, make }) => {
  const user = await make.student()
  await open(page, '/login')
  await field(page, 'Correo de la universidad').fill(user.email)
  await field(page, 'Contraseña').fill(user.password)
  const res = await during(page, 'POST', /\/login$/, () =>
    page.getByRole('main').getByRole('button', { name: 'Entrar' }).click(),
  )
  const { token } = (await res.json()) as { token: string }
  await expect(page).toHaveURL('/')

  const visible = await page.evaluate(() =>
    JSON.stringify([{ ...localStorage }, { ...sessionStorage }, document.cookie]),
  )
  expect(visible).not.toContain(token)
  expect(visible).not.toMatch(/eyJ|refresh_token/)
  expect(await refreshCookie(context)).toMatchObject({ httpOnly: true, sameSite: 'Lax' })
})

test('el token de refresco es de un solo uso', async ({ context, make, playwright }) => {
  await signIn(context, await make.student())
  const headers = { Cookie: `refresh_token=${(await refreshCookie(context)).value}` }
  for (const expected of [200, 401]) {
    const request = await playwright.request.newContext()
    expect((await request.post(`${API_URL}/token/refresh`, { headers })).status()).toBe(expected)
    await request.dispose()
  }
})

test('salir cierra la sesión también en el servidor', async ({ page, context, make, playwright }) => {
  await openAs(page, await make.student(), '/')
  const { value } = await refreshCookie(context)
  const nav = await menu(page)
  const res = await during(page, 'POST', /\/logout$/, () => nav.getByRole('button', { name: 'Salir' }).click())
  expect(res.status()).toBe(204)

  const stolen = await playwright.request.newContext()
  const replay = await stolen.post(`${API_URL}/token/refresh`, { headers: { Cookie: `refresh_token=${value}` } })
  expect(replay.status()).toBe(401)
  await stolen.dispose()

  await open(page, '/')
  await expect((await menu(page)).getByRole('link', { name: 'Entrar' })).toBeVisible()
})

test('salir desde una página protegida la abandona', async ({ page, make }) => {
  await openAs(page, await make.student(), '/settings')
  await (await menu(page)).getByRole('button', { name: 'Salir' }).click()
  await expect(page).toHaveURL('/')
  await expect(page.getByRole('heading', { name: 'Mi cuenta' })).toHaveCount(0)
})
