import { test, expect } from '../support/fixtures'
import { PAGES } from '../support/pages'

test.use({ viewport: { width: 360, height: 740 } })

for (const { id, visit } of PAGES) {
  test(`${id}: sin desbordamiento horizontal a 360 px`, async ({ page, seed }) => {
    await visit(page, seed)
    const { overflow, culprits } = await page.evaluate(() => {
      const width = document.documentElement.clientWidth
      const wide = [...document.querySelectorAll('body *')].filter((e) => e.getBoundingClientRect().right > width + 1)
      return {
        overflow: document.documentElement.scrollWidth - width,
        culprits: wide
          .slice(0, 5)
          .map((e) => `${e.tagName.toLowerCase()} "${(e.textContent ?? '').trim().slice(0, 30)}"`),
      }
    })
    expect(overflow, `sobresalen: ${culprits.join(', ')}`).toBeLessThanOrEqual(0)
  })
}
