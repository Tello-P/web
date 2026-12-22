import AxeBuilder from '@axe-core/playwright'
import type { Page } from '@playwright/test'
import { test, expect } from '../support/fixtures'
import { PAGES } from '../support/pages'

const TAGS = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']

// Sin animaciones: axe mediría el contraste de textos a medio aparecer.
test.use({ contextOptions: { reducedMotion: 'reduce' } })

async function overflow(page: Page, width: number): Promise<string[]> {
  await page.setViewportSize({ width, height: 740 })
  return page.evaluate(() => {
    const root = document.documentElement
    if (root.scrollWidth <= root.clientWidth) return []
    return [...document.querySelectorAll('body *')]
      .filter((e) => e.getBoundingClientRect().right > root.clientWidth + 1)
      .slice(0, 5)
      .map((e) => `${e.tagName.toLowerCase()} "${(e.textContent ?? '').trim().slice(0, 40)}"`)
      .concat(`ancho ${root.scrollWidth}`)
  })
}

// Una visita por pantalla. No hay lista de excepciones: cualquier infracción falla.
// Los errores de consola los comprueba la fixture automática `guard`.
for (const { id, visit, allow } of PAGES) {
  test(`${id}: accesible, sin desbordar y sin errores`, async ({ page, seed, guard }) => {
    guard.allow(...(allow ?? []))
    await visit(page, seed)
    // Con la página entera a la vista: si no, axe da por pequeño lo que en ese
    // momento queda a medias bajo la barra fija de «Publicar».
    const size = page.viewportSize()!
    const height = await page.evaluate(() => document.documentElement.scrollHeight)
    await page.setViewportSize({ width: size.width, height: Math.max(size.height, height) })
    const { violations } = await new AxeBuilder({ page }).withTags(TAGS).analyze()
    const broken = violations.map(
      (v) =>
        `${v.id}: ${v.nodes
          .slice(0, 3)
          .map((n) => n.target.join(' '))
          .join(' | ')}`,
    )
    expect.soft(broken, 'infracciones WCAG 2.2 A/AA').toEqual([])
    for (const width of [360, 320]) {
      expect.soft(await overflow(page, width), `sobresale a ${width} px`).toEqual([])
    }
  })
}
