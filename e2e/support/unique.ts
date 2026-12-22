import { randomBytes } from 'node:crypto'

/** Solo letras: el nombre de un profesor no admite cifras. */
export function letters(length = 10): string {
  return [...randomBytes(length)].map((b) => String.fromCharCode(97 + (b % 26))).join('')
}

export function uid(): string {
  return randomBytes(6).toString('hex')
}

export function professorName(prefix = 'Docente'): string {
  const word = letters(12)
  return `${prefix} ${word[0].toUpperCase()}${word.slice(1)}`
}
