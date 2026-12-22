import { test } from '../support/fixtures'
import { PAGES } from '../support/pages'

// La comprobación la hace la fixture automática `guard` al terminar cada test.
for (const { id, visit } of PAGES) {
  test(`${id}: sin errores de consola ni excepciones`, async ({ page, seed }) => {
    await visit(page, seed)
    await page.waitForLoadState('networkidle')
  })
}
