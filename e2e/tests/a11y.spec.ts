import AxeBuilder from '@axe-core/playwright'
import { test, expect } from '../support/fixtures'
import { A11Y_BASELINE } from '../support/a11y-baseline'
import { PAGES } from '../support/pages'

const TAGS = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']

for (const { id, visit } of PAGES) {
  test(`${id}: sin infracciones WCAG A/AA graves nuevas`, async ({ page, seed }, testInfo) => {
    await visit(page, seed)
    const { violations } = await new AxeBuilder({ page }).withTags(TAGS).analyze()
    const serious = violations.filter((v) => v.impact === 'serious' || v.impact === 'critical')
    const known = A11Y_BASELINE[id] ?? []

    const found = serious.map((v) => v.id)
    const fixed = known.filter((rule) => !found.includes(rule))
    if (fixed.length > 0) {
      testInfo.annotations.push({ type: 'a11y-baseline', description: `ya no aparece, retirar: ${fixed.join(', ')}` })
    }

    const added = serious
      .filter((v) => !known.includes(v.id))
      .map(
        (v) =>
          `${v.id} (${v.impact}): ${v.nodes
            .slice(0, 3)
            .map((n) => n.target.join(' '))
            .join(' | ')}`,
      )
    expect(added, 'reglas de axe incumplidas que no están en support/a11y-baseline.ts').toEqual([])
  })
}
