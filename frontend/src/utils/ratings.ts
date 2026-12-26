import type { Attendance, Measure, QuestionKey, YearSpan } from '../types/ratings'

const NBSP = '\u00a0'

/** Con menos se avisa. Igual que ProfessorSubject::FEW_REVIEWS; el resumen trae el suyo en `minReviews`. */
export const MIN_REVIEWS = 5
const decimal = new Intl.NumberFormat('es-ES', { minimumFractionDigits: 1, maximumFractionDigits: 1 })
const list = new Intl.ListFormat('es', { type: 'conjunction' })
const longDate = new Intl.DateTimeFormat('es-ES', { day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' })

export const formatScore = (n: number) => decimal.format(n)
export const formatList = (items: string[]) => list.format(items)
export const formatDate = (iso: string) => longDate.format(new Date(iso.slice(0, 10)))
export const plural = (n: number, one: string, many: string) => `${n}${NBSP}${n === 1 ? one : many}`
export const capitalize = (s: string) => s.charAt(0).toUpperCase() + s.slice(1)

/** 2025 → «2025-26», con guion que no se parte. */
export const academicYear = (start: number) => `${start}\u2011${String((start + 1) % 100).padStart(2, '0')}`

export function yearSpan({ from, to }: YearSpan): string {
  return from === to ? `curso ${academicYear(from)}` : `cursos ${academicYear(from)} a ${academicYear(to)}`
}

/** Cursos que se pueden reseñar: el actual y los cinco anteriores. Empiezan en septiembre. */
export function reviewableYears(today = new Date()): number[] {
  const current = today.getMonth() >= 8 ? today.getFullYear() : today.getFullYear() - 1
  return Array.from({ length: 6 }, (_, i) => current - i)
}

/** Tramo entre los cuartiles: contiene siempre al menos la mitad de las notas. */
export function middleHalf(distribution: number[]): [number, number] | null {
  const total = distribution.reduce((a, b) => a + b, 0)
  if (total === 0) return null
  const at = (rank: number) => {
    let seen = 0
    return distribution.findIndex((n) => (seen += n) >= rank) + 1
  }
  return [at(Math.ceil(total * 0.25)), at(Math.ceil(total * 0.75))]
}

export function describeSpread(distribution: number[]): string {
  const span = middleHalf(distribution)
  if (!span) return ''
  const [low, high] = span
  return low === high ? `Al menos la mitad puso un${NBSP}${low}.` : `Al menos la mitad puso entre ${low}${NBSP}y${NBSP}${high}.`
}

export const MEASURES: Record<Measure, { label: string; low: string; high: string }> = {
  global: { label: 'Valoración global', low: 'Muy baja', high: 'Muy alta' },
  difficulty: { label: 'Dificultad', low: 'Muy fácil', high: 'Muy difícil' },
  workload: { label: 'Carga de trabajo', low: 'Muy ligera', high: 'Muy alta' },
}

/**
 * `ask` va en el formulario; `says`, en «8 de 10 dicen que…»; `short`, en cada
 * reseña: siempre un sustantivo, para que se lea bien tras «Sí» y tras «No».
 */
export const QUESTIONS: Record<QuestionKey, { ask: string; says: string; short: string }> = {
  explainsWell: { ask: '¿Explica bien?', says: 'explica bien', short: 'explicaciones claras' },
  accessible: { ask: '¿Atiende bien las dudas?', says: 'atiende bien las dudas', short: 'buena atención a las dudas' },
  gradesQuickly: { ask: '¿Corrige rápido?', says: 'corrige rápido', short: 'correcciones rápidas' },
  hasRecordedClassesOrOnlineMaterial: { ask: '¿Hay clases grabadas o material en línea?', says: 'hay clases grabadas o material en línea', short: 'clases grabadas o material en línea' },
  hasPartialExams: { ask: '¿Hay parciales?', says: 'hay parciales', short: 'parciales' },
  examIsTest: { ask: '¿El examen es tipo test?', says: 'el examen es tipo test', short: 'examen tipo test' },
  wrongAnswerPenalty: { ask: '¿Los fallos del test restan?', says: 'los fallos del test restan', short: 'fallos que restan' },
  allowsMaterialInExam: { ask: '¿Se puede llevar material al examen?', says: 'se puede llevar material al examen', short: 'material permitido en el examen' },
  sharesSampleExams: { ask: '¿Comparte exámenes de otros años?', says: 'comparte exámenes de otros años', short: 'exámenes de otros años' },
  examMatchesClass: { ask: '¿El examen se parece a lo visto en clase?', says: 'el examen se parece a lo visto en clase', short: 'examen como lo visto en clase' },
}

export const QUESTION_GROUPS: { title: string; keys: QuestionKey[] }[] = [
  { title: 'En clase', keys: ['explainsWell', 'accessible', 'hasRecordedClassesOrOnlineMaterial'] },
  {
    title: 'En la evaluación',
    keys: ['examMatchesClass', 'hasPartialExams', 'examIsTest', 'wrongAnswerPenalty', 'allowsMaterialInExam', 'sharesSampleExams', 'gradesQuickly'],
  },
]

export const ATTENDANCE: Record<Attendance, string> = {
  essential: 'Imprescindible',
  counts: 'Cuenta para la nota',
  optional: 'Opcional',
}
