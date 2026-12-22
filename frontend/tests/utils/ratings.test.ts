import { describe, expect, it } from 'vitest'
import { academicYear, describeSpread, formatDate, formatScore, middleHalf, plural, reviewableYears, yearSpan } from '../../src/utils/ratings'

describe('formato', () => {
  it('nota con coma y un decimal', () => {
    expect(formatScore(7.4)).toBe('7,4')
    expect(formatScore(7)).toBe('7,0')
  })
  it('plurales con espacio que no se parte', () => {
    expect(plural(1, 'reseña', 'reseñas')).toBe('1\u00a0reseña')
    expect(plural(0, 'reseña', 'reseñas')).toBe('0\u00a0reseñas')
  })
  it('cursos', () => {
    expect(academicYear(2025)).toBe('2025\u201126')
    expect(academicYear(2099)).toBe('2099\u201100')
    expect(yearSpan({ from: 2025, to: 2025 })).toBe('curso 2025\u201126')
    expect(yearSpan({ from: 2023, to: 2025 })).toBe('cursos 2023\u201124 a 2025\u201126')
  })
  it('fecha sin desfase horario', () => expect(formatDate('2026-12-02')).toBe('2 de diciembre de 2026'))
})

describe('cursos que se pueden reseñar', () => {
  it('el curso cambia en septiembre', () => {
    expect(reviewableYears(new Date(2026, 7, 31))).toEqual([2025, 2024, 2023, 2022, 2021, 2020])
    expect(reviewableYears(new Date(2026, 8, 1))[0]).toBe(2026)
  })
})

describe('tramo central', () => {
  const total = (d: number[]) => d.reduce((a, b) => a + b, 0)
  it.each([
    [[0, 0, 0, 1, 1, 2, 3, 3, 1, 1]], [[5, 0, 0, 0, 0, 0, 0, 0, 0, 5]], [[0, 0, 0, 0, 1, 2, 1, 1, 0, 0]], [[1, 1, 1, 1, 1, 1, 1, 1, 1, 1]],
  ])('contiene al menos la mitad: %j', (d) => {
    const [low, high] = middleHalf(d)!
    expect(total(d.slice(low - 1, high)) * 2).toBeGreaterThanOrEqual(total(d))
  })
  it('lo dice en palabras', () => {
    expect(describeSpread([0, 0, 0, 0, 0, 0, 0, 9, 1, 0])).toBe('Al menos la mitad puso un\u00a08.')
    expect(describeSpread([0, 0, 0, 1, 1, 2, 3, 3, 1, 1])).toBe('Al menos la mitad puso entre 6\u00a0y\u00a08.')
    expect(describeSpread(Array(10).fill(0))).toBe('')
  })
})
