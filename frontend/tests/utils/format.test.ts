import { describe, expect, it } from 'vitest'
import { formatAverage, formatReviewCount } from '../../src/utils/format'

describe('formatAverage', () => {
  it('usa coma y un decimal', () => {
    expect(formatAverage(7.45, 3)).toBe('7,5')
    expect(formatAverage(8, 1)).toBe('8,0')
  })
  it('sin reseñas no hay media, tampoco un cero', () => expect(formatAverage(0, 0)).toBeNull())
})

it('formatReviewCount concuerda en número', () => {
  expect([0, 1, 2].map(formatReviewCount)).toEqual(['0 reseñas', '1 reseña', '2 reseñas'])
})
