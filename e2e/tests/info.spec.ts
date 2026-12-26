import { test, expect } from '../support/fixtures'
import { ADMIN } from '../support/env'
import { INFO } from '../support/pages'
import { navigate, open, openAs } from '../support/ui'
import type { Page } from '@playwright/test'

const robots = (page: Page) => page.locator('meta[name=robots]')

for (const { path, title } of INFO) {
  test(`${path}: se llega desde el pie, tiene título propio y sus enlaces funcionan`, async ({ page, guard }) => {
    guard.allow(/status of 401/)
    await open(page, '/')
    await page.getByRole('contentinfo').locator(`a[href="${path}"]`).click()
    await expect(page.getByRole('heading', { level: 1, name: title })).toBeVisible()
    await expect(page).toHaveTitle(`${title} · DocentRate`)
    // Se puede indexar: no habla de nadie.
    await expect(robots(page)).toHaveCount(0)

    const links = await page
      .getByRole('main')
      .locator('a[href^="/"]')
      .evaluateAll((all) => [...new Set(all.map((a) => a.getAttribute('href')!))])
    for (const link of links) {
      await open(page, link)
      await expect(page.getByRole('heading', { name: 'Esta aula está vacía' }), link).toHaveCount(0)
    }
  })
}

test('los textos legales sin validar se presentan como borrador', async ({ page }) => {
  for (const path of ['/privacidad', '/aviso-legal', '/normas']) {
    await open(page, path)
    await expect(page.getByText('Es un borrador')).toBeVisible()
  }
})

test('las fichas quedan fuera de los buscadores, y la marca se quita al salir', async ({ page, seed }) => {
  const { professor } = seed.course
  await open(page, `/professors/${professor.id}`)
  await expect(robots(page)).toHaveAttribute('content', 'noindex, nofollow')
  await expect(page).toHaveTitle(`${professor.fullName} · DocentRate`)
  await navigate(page, '/browse')
  await expect(page.getByRole('heading', { level: 1, name: 'Explorar' })).toBeVisible()
  await expect(robots(page)).toHaveCount(0)
  // Llegando por un enlace interno, también.
  await navigate(page, `/professors/${professor.id}`)
  await expect(robots(page)).toHaveAttribute('content', 'noindex, nofollow')
})

test('las pantallas personales y de administración tampoco se indexan', async ({ page, seed }) => {
  await openAs(page, seed.reader, '/mis-resenas')
  for (const path of ['/mis-resenas', '/contribute', '/settings', '/403', '/no-existe', '/buscar?q=a']) {
    await open(page, path)
    await expect(robots(page), path).toHaveCount(1)
  }
  await openAs(page, ADMIN, '/admin/moderation')
  await expect(robots(page)).toHaveCount(1)
})

test('la vista previa al compartir no nombra a nadie', async ({ page, seed }) => {
  await open(page, `/professors/${seed.course.professor.id}`)
  const metas = await page
    .locator('meta[property^="og:"], meta[name^="twitter:"], meta[name=description]')
    .evaluateAll((all) => all.map((m) => m.getAttribute('content')).join(' '))
  expect(metas).toContain('DocentRate')
  expect(metas).not.toContain(seed.course.professor.fullName)
})

test('la portada enseña con un ejemplo cuánto pesa una sola opinión', async ({ page }) => {
  await open(page, '/')
  await expect(page.getByRole('heading', { name: 'Una opinión no es una nota' })).toBeVisible()
  await expect(page.locator('html')).toHaveAttribute('lang', 'es')
  await expect(page).toHaveTitle('DocentRate')
})
