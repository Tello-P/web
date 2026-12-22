import { expect, type BrowserContext, type Locator, type Page, type Response } from '@playwright/test'
import { API_URL } from './env'
import { currentYear, type Credentials } from './api'

/** Deja en el navegador la cookie de sesión, sin pasar por el formulario. */
export async function signIn(context: BrowserContext, user: Credentials): Promise<void> {
  const res = await context.request.post(`${API_URL}/login`, {
    data: { email: user.email, password: user.password },
  })
  expect(res.status(), `login de ${user.email}`).toBe(200)
}

/** Abre una ruta y espera a que la app esté montada: la sesión ya está restaurada. */
export async function open(page: Page, path: string): Promise<void> {
  await page.goto(path)
  await expect(page.locator('main h1').first()).toBeVisible()
}

/** Abre la ruta directamente, con la sesión ya iniciada. */
export async function openAs(page: Page, user: Credentials, path: string): Promise<void> {
  await signIn(page.context(), user)
  await open(page, path)
  await expect(page).toHaveURL(path)
}

/** Navegación interna, como si se pulsara un enlace: no recarga la app. */
export async function navigate(page: Page, path: string): Promise<void> {
  await page.evaluate((to) => {
    history.pushState(null, '', to)
    window.dispatchEvent(new PopStateEvent('popstate', { state: null }))
  }, path)
}

/** Menú principal a la vista: en móvil hay que abrirlo. */
export async function menu(page: Page, name: 'Principal' | 'Administración' = 'Principal'): Promise<Locator> {
  const toggle = page.getByRole('button', { name: 'Menú' })
  const nav = page.getByRole('navigation', { name, exact: true })
  await expect(toggle.or(nav).first()).toBeVisible()
  if (await toggle.isVisible()) await toggle.click()
  await expect(nav).toBeVisible()
  return nav
}

const escape = (s: string) => s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')

/** Campo de texto o desplegable por su etiqueta, sea opcional o no. */
export function field(page: Page, label: string, scope: Locator = page.locator('body')): Locator {
  return scope
    .getByLabel(new RegExp(`^\\s*${escape(label)}\\s*(\\(opcional\\))?\\s*$`))
    .and(page.locator('input:not([type=radio]):not([type=checkbox]), select, textarea'))
}

/** Elige una opción cuando ya se ha cargado (los desplegables son en cascada). */
export async function choose(select: Locator, option: string | RegExp): Promise<void> {
  await expect(select).toBeEnabled()
  const match = select.locator('option').filter({ hasText: option })
  await expect(match).toHaveCount(1)
  await select.selectOption((await match.getAttribute('value'))!)
}

/** Marca una respuesta de un grupo de opciones. */
export async function pick(scope: Page | Locator, group: string | RegExp, option: string | RegExp): Promise<void> {
  const radio = scope
    .getByRole('radiogroup', { name: group })
    .getByRole('radio', { name: option, exact: typeof option === 'string' })
  await radio.check()
}

export const scale = (page: Page, group: string, score: number) => pick(page, group, String(score))

export const academicYear = (start: number) => `${start}\u2011${String((start + 1) % 100).padStart(2, '0')}`

/** Lo mínimo para publicar una reseña. */
export async function fillReview(page: Page, [global, difficulty, workload]: number[]): Promise<void> {
  await scale(page, 'Valoración global', global)
  await scale(page, 'Dificultad', difficulty)
  await scale(page, 'Carga de trabajo', workload)
  await pick(page, '¿Qué curso la hiciste?', academicYear(currentYear()))
  await page.getByRole('checkbox', { name: 'He cursado esta asignatura con este docente.' }).check()
}

/** Fila de administración, por lo que anuncia. */
export const row = (page: Page, name: string | RegExp) => page.getByRole('main').getByRole('listitem', { name })

/** Botón de una fila; los nombres son «Acción: a qué». */
export const action = (scope: Locator, name: string) => scope.getByRole('button', { name: new RegExp(`^${name}(:|$)`) })

/** Confirma el diálogo abierto con el botón de la acción. */
export async function confirm(page: Page, name: string): Promise<void> {
  await page.getByRole('dialog').getByRole('button', { name, exact: true }).click()
  await expect(page.getByRole('dialog')).toHaveCount(0)
}

/** El resultado de la última acción de administración. */
export const outcome = (page: Page, text: string | RegExp) =>
  expect(page.getByRole('status').filter({ hasText: text }).first()).toBeVisible()

/** Ejecuta la acción y devuelve la respuesta de la API que provoca. */
export async function during(page: Page, method: string, path: RegExp, act: () => Promise<unknown>): Promise<Response> {
  const [res] = await Promise.all([
    page.waitForResponse((r) => r.request().method() === method && path.test(new URL(r.url()).pathname)),
    act(),
  ])
  return res
}

export const REPORTED = 'Alguien ha denunciado este contenido. Puede contener errores.'
