import { expect, type BrowserContext, type Locator, type Page, type Response } from '@playwright/test'
import { API_URL } from './env'
import type { Credentials } from './api'

/** Deja en el navegador la cookie de sesión, sin pasar por el formulario. */
export async function signIn(context: BrowserContext, user: Credentials): Promise<void> {
  const res = await context.request.post(`${API_URL}/login`, {
    data: { email: user.email, password: user.password },
  })
  expect(res.status(), `login de ${user.email}`).toBe(200)
}

/** Abre una ruta y espera a que la app termine de restaurar la sesión. */
export async function open(page: Page, path: string): Promise<void> {
  await page.goto(path)
  await expect(page.getByRole('navigation').first()).toBeVisible()
}

/** Navegación interna, como si se pulsara un enlace: no recarga la app. */
export async function navigate(page: Page, path: string): Promise<void> {
  await page.evaluate((to) => {
    history.pushState(null, '', to)
    window.dispatchEvent(new PopStateEvent('popstate', { state: null }))
  }, path)
}

/** Abre la ruta directamente, con la sesión ya iniciada. */
export async function openAs(page: Page, user: Credentials, path: string): Promise<void> {
  await signIn(page.context(), user)
  await open(page, path)
  await expect(page.getByRole('button', { name: 'Salir' })).toBeVisible()
  await expect(page).toHaveURL(path)
}

const escape = (s: string) => s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')

/** Campo por su etiqueta visible, con o sin el asterisco de obligatorio. */
export function field(page: Page, label: string, scope: Locator = page.locator('body')): Locator {
  return scope
    .getByLabel(new RegExp(`^\\s*${escape(label)}\\s*\\*?\\s*$`))
    .and(page.locator('input:not([type=radio]), select, textarea'))
}

/** Elige una opción cuando ya se ha cargado (los desplegables son en cascada). */
export async function choose(select: Locator, option: string | RegExp): Promise<void> {
  await expect(select).toBeEnabled()
  const match = select.locator('option').filter({ hasText: option })
  await expect(match).toHaveCount(1)
  await select.selectOption((await match.getAttribute('value'))!)
}

/** Fila o tarjeta más interna que contiene el texto y algún botón. */
export function row(page: Page, text: string): Locator {
  return page
    .locator('li, tr, div')
    .filter({ hasText: text })
    .filter({ has: page.getByRole('button') })
    .last()
}

/** Ejecuta la acción y devuelve la respuesta de la API que provoca. */
export async function during(
  page: Page,
  method: string,
  path: RegExp,
  action: () => Promise<unknown>,
): Promise<Response> {
  const [res] = await Promise.all([
    page.waitForResponse((r) => r.request().method() === method && path.test(new URL(r.url()).pathname)),
    action(),
  ])
  return res
}
