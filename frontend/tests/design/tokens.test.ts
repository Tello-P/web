import { readdirSync, readFileSync } from 'node:fs'
import { join } from 'node:path'
import { describe, expect, it } from 'vitest'

const NEW = ['src/components/ui', 'src/components/ratings', 'src/components/layout', 'src/components/review', 'src/components/professor', 'src/components/search', 'src/components/admin', 'src/views/admin', 'src/dev']
const files = NEW.flatMap((dir) => readdirSync(dir, { recursive: true, encoding: 'utf8' }).filter((f) => f.endsWith('.vue')).map((f) => join(dir, f)))
const css = readFileSync('src/styles/tokens.css', 'utf8')

// OKLCH → luminancia relativa de sRGB, para medir contraste sin navegador.
function luminance(name: string) {
  const [, l, c, h] = css.match(new RegExp(`--color-${name}: oklch\\(([\\d.]+) ([\\d.]+) ([\\d.]+)\\)`))!.map(Number)
  const [a, b] = [c * Math.cos((h * Math.PI) / 180), c * Math.sin((h * Math.PI) / 180)]
  const [L, M, S] = [l + 0.3963377774 * a + 0.2158037573 * b, l - 0.1055613458 * a - 0.0638541728 * b, l - 0.0894841775 * a - 1.291485548 * b].map((x) => x ** 3)
  const rgb = [4.0767416621 * L - 3.3077115913 * M + 0.2309699292 * S, -1.2684380046 * L + 2.6097574011 * M - 0.3413193965 * S, -0.0041960863 * L - 0.7034186147 * M + 1.707614701 * S]
  const [r, g, bl] = rgb.map((x) => Math.min(1, Math.max(0, x)))
  return 0.2126 * r + 0.7152 * g + 0.0722 * bl
}
function contrast(a: string, b: string) {
  const [hi, lo] = [luminance(a), luminance(b)].sort((x, y) => y - x)
  return (hi + 0.05) / (lo + 0.05)
}

describe('tokens', () => {
  it.each([
    ['ink', 'paper'], ['ink-soft', 'paper'], ['ink-soft', 'petrol-wash'], ['ink-soft', 'line'], ['petrol', 'paper'], ['petrol', 'petrol-wash'],
    ['petrol', 'petrol-tint'], ['paper', 'ink'], ['ink', 'you'], ['fault', 'paper'],
  ])('%s sobre %s se lee (4,5:1)', (text, ground) => {
    expect(contrast(text, ground)).toBeGreaterThanOrEqual(4.5)
  })

  it.each([['edge', 'paper'], ['petrol', 'paper'], ['you', 'petrol']])('%s se distingue de %s (3:1)', (a, b) => {
    expect(contrast(a, b)).toBeGreaterThanOrEqual(3)
  })

  it('lo nuevo no usa la paleta, los tamaños ni las sombras de serie de Tailwind', () => {
    const stock = /(?:^|[\s"'`:])(?:[a-z-]+:)*(?:(?:bg|text|border|outline|fill|stroke|ring|from|to|decoration|accent)-(?:slate|gray|zinc|neutral|stone|red|orange|amber|yellow|lime|green|emerald|teal|cyan|sky|blue|indigo|violet|purple|fuchsia|pink|rose|black|white)(?:-\d+)?|text-(?:xs|sm|base|lg|[2-9]?xl)|shadow(?:-\w+)?)(?=[\s"'`/])/
    const offenders = files.filter((f) => stock.test(readFileSync(f, 'utf8')))
    expect(offenders).toEqual([])
  })

  it('nada nuevo inyecta HTML', () => {
    expect(files.filter((f) => /<[^>]*\sv-html=/.test(readFileSync(f, 'utf8')))).toEqual([])
  })
})
