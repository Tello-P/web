import { randomBytes } from 'node:crypto'

/** Solo letras: el nombre de un profesor no admite cifras. */
export function letters(length = 10): string {
  return [...randomBytes(length)].map((b) => String.fromCharCode(97 + (b % 26))).join('')
}

export function uid(): string {
  return randomBytes(6).toString('hex')
}

const word = () => letters(9).replace(/^./, (c) => c.toUpperCase())

/** Dos palabras al azar: con una común, la búsqueda por parecido mezclaría los de otros tests. */
export function professorName(): string {
  return `${word()} ${word()}`
}
