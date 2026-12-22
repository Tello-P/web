import { describe, expect, it } from 'vitest'
import { adminError, daysLeft, pendingFirst, statusLabel, yearError } from '../../src/utils/admin'

const failure = (status: number, detail?: string) => ({ response: { status, data: { detail } } })

describe('errores', () => {
  it('nunca enseña el SQL de los 409 de la base de datos', () => {
    const sql = failure(409, 'An exception occurred while executing a query: SQLSTATE[23505]: Unique violation')
    expect(adminError(sql, 'No se pudo.', 'Ya existe.')).toBe('Ya existe.')
    expect(adminError(sql, 'No se pudo.')).toBe('No se pudo.')
  })
  it('respeta el motivo del servidor y explica un 404', () => {
    expect(adminError(failure(409, 'Aprueba antes el grado.'), 'x', 'y')).toBe('Aprueba antes el grado.')
    expect(adminError(failure(404), 'x')).toContain('Ya no existe')
    expect(adminError(failure(500, 'Internal'), 'x')).toBe('x')
  })
})

it('el plazo cuenta días hacia arriba y es negativo si ya pasó', () => {
  const now = Date.parse('2026-06-01T12:00:00Z')
  expect(['2026-06-04T12:00:00Z', '2026-06-01T13:00:00Z', '2026-05-30T11:00:00Z'].map((d) => daysLeft(d, now))).toEqual([3, 1, -2])
})

it('lo pendiente va primero sin tocar el resto del orden', () => {
  const items = ['a:published', 'b:pending', 'c:rejected', 'd:pending'].map((s) => ({ id: s[0], status: s.slice(2) }))
  expect(pendingFirst(items).map((i) => i.id).join('')).toBe('bdac')
})

it('el estado concuerda con lo que describe', () => {
  expect([statusLabel('published'), statusLabel('hidden', 'review'), statusLabel('rejected', 'subject')]).toEqual(['Publicado', 'Oculta', 'Rechazada'])
})

it.each([['1', true], ['6', true], ['0', false], ['7', false], ['2.5', false], ['', false]])('curso %s', (year, ok) => {
  expect(yearError(year) === '').toBe(ok)
})
