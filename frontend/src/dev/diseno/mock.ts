/**
 * Datos inventados para /_diseno. Personas, universidad y cifras no existen.
 * El resumen se calcula a partir de las reseñas para que siempre cuadren.
 */
import type { SearchGroup } from '../../components/search/SearchBox.vue'
import type {
  Attendance, ProfessorSummary, PublicReview, PublishedSubject, QuestionKey, ScoreSummary, SubjectSummary, TeacherReply,
} from '../../types/ratings'
import { QUESTIONS } from '../../utils/ratings'

export const MIN = 5
export const professor = { id: 'p1', fullName: 'Elena Vidal Montoro' }
const university = { id: 'u1', name: 'Universidad de Ribalta', acronym: 'URB' }

export const tags = [
  'Muchos ejemplos', 'Ritmo rápido', 'Apuntes completos', 'Resuelve problemas en clase', 'Diapositivas breves',
  'Pregunta en clase', 'Teoría densa', 'Entregas semanales', 'Trabajo en grupo', 'Exámenes largos',
].map((name, i) => ({ id: `/api/review_tags/${i + 1}`, name }))

// Aleatorio con semilla: las capturas salen siempre iguales.
function random(seed: number) {
  let s = seed
  return () => {
    s = (s * 1103515245 + 12345) % 2147483648
    return s / 2147483648
  }
}

const keys = Object.keys(QUESTIONS) as QuestionKey[]
const lean: Record<QuestionKey, number> = {
  explainsWell: 0.86, accessible: 0.78, gradesQuickly: 0.3, hasRecordedClassesOrOnlineMaterial: 0.55, hasPartialExams: 0.95,
  examIsTest: 0.12, wrongAnswerPenalty: 0.8, allowsMaterialInExam: 0.08, sharesSampleExams: 0.62, examMatchesClass: 0.74,
}

function makeReviews(pair: string, subject: { id: string; name: string }, scores: number[][], seed: number): PublicReview[] {
  const next = random(seed)
  return scores.map(([g, d, w], i) => {
    const thorough = next()
    const answers = Object.fromEntries(keys
      .filter(() => next() < 0.35 + thorough * 0.65)
      .map((k) => [k, next() < lean[k]]))
    if (answers.examIsTest !== true) delete answers.wrongAnswerPenalty
    const roll = next()
    const attendance: Attendance | null = roll < 0.3 ? null : roll < 0.55 ? 'essential' : roll < 0.85 ? 'counts' : 'optional'
    return {
      publicId: `${pair}-${i}`, professorSubject: pair, subject, academicYear: 2023 + Math.floor(next() * 3),
      scoreGlobal: g, scoreDifficulty: d, scoreWorkload: w, ...answers, attendance,
      tags: tags.filter(() => next() < 0.16).slice(0, 5), likeCount: Math.floor(next() ** 3 * 15),
    }
  })
}

const zip = (...columns: number[][]) => columns[0].map((_, i) => columns.map((c) => c[i]))
const spread = (counts: number[]) => counts.flatMap((n, i) => Array<number>(n).fill(i + 1))
function shuffle(list: number[], seed: number) {
  const next = random(seed)
  return list.map((v) => ({ v, k: next() })).sort((a, b) => a.k - b.k).map((x) => x.v)
}

const calculus = { id: 's1', name: 'Cálculo I' }
const methods = { id: 's2', name: 'Métodos numéricos' }
const geometry = { id: 's3', name: 'Geometría diferencial' }

export const reviews: PublicReview[] = [
  ...makeReviews('/api/professor_subjects/ps1', calculus, zip(
    shuffle(spread([0, 0, 1, 2, 3, 5, 9, 11, 6, 3]), 3),
    shuffle(spread([0, 0, 0, 1, 4, 7, 10, 11, 5, 2]), 8),
    shuffle(spread([0, 1, 2, 5, 9, 10, 7, 4, 2, 0]), 15),
  ), 21),
  ...makeReviews('/api/professor_subjects/ps2', methods, zip(
    shuffle(spread([0, 0, 0, 1, 1, 2, 3, 3, 1, 1]), 5),
    shuffle(spread([0, 0, 1, 2, 4, 3, 1, 1, 0, 0]), 6),
    shuffle(spread([0, 0, 0, 1, 1, 2, 4, 3, 1, 0]), 7),
  ), 34),
]
reviews[2].mine = true
reviews[2].likeCount = 12
reviews[1].likedByMe = true
reviews[1].likeCount = 9
reviews[4].reported = true
reviews[41].reported = true
reviews[41].likeCount = 10

const count = <T>(items: T[], test: (item: T) => boolean) => items.filter(test).length
function score(values: number[]): ScoreSummary {
  return {
    average: Math.round((values.reduce((a, b) => a + b, 0) / values.length) * 10) / 10,
    distribution: Array.from({ length: 10 }, (_, i) => count(values, (v) => v === i + 1)),
  }
}
const scores = (list: PublicReview[]) => ({
  global: score(list.map((r) => r.scoreGlobal)),
  difficulty: score(list.map((r) => r.scoreDifficulty)),
  workload: score(list.map((r) => r.scoreWorkload)),
})

function publish(pair: string, subject: { id: string; name: string; year: number }): PublishedSubject {
  const list = reviews.filter((r) => r.professorSubject === pair)
  const years = list.map((r) => r.academicYear)
  return {
    professorSubject: pair, subject, degree: { id: 'd1', name: 'Grado en Matemáticas' }, university,
    reviewCount: list.length, missing: 0, published: true, scores: scores(list),
    questions: keys.map((key) => ({ key, yes: count(list, (r) => r[key] === true), no: count(list, (r) => r[key] === false) })),
    attendance: {
      essential: count(list, (r) => r.attendance === 'essential'),
      counts: count(list, (r) => r.attendance === 'counts'),
      optional: count(list, (r) => r.attendance === 'optional'),
    },
    tags: tags.map((t) => ({ ...t, count: count(list, (r) => r.tags.some((x) => x.id === t.id)) }))
      .filter((t) => t.count > 1).sort((a, b) => b.count - a.count).slice(0, 6),
    academicYears: { from: Math.min(...years), to: Math.max(...years) },
  }
}

export const shortReply: TeacherReply = {
  text: 'Este curso los parciales pasan a ser dos y las entregas dejan de contar para la nota. Está todo en la guía docente.',
  date: '2026-11-18',
}
export const longReply: TeacherReply = {
  text: `Gracias por dedicar un rato a escribir. He leído el resumen completo y quiero aclarar algunas cosas.

La carga de trabajo es alta, y es así a propósito: es la primera asignatura en la que se demuestra en serio, y sin practicar cada semana cuesta mucho seguir el ritmo. Aun así, desde este curso he quitado dos entregas del segundo cuatrimestre.

Sobre las correcciones: tenéis razón en que tardan. Somos una sola persona para tres grupos. Mi compromiso es devolver los parciales en tres semanas como máximo.

Los exámenes de los últimos cinco años están en el campus virtual, en la carpeta «Exámenes». Si no la veis, escribidme.

Y venid a tutorías antes del examen, no después: los martes de 12 a 14 casi nunca hay cola.`,
  date: '2026-12-02',
}

const s1 = publish('/api/professor_subjects/ps1', { ...calculus, year: 1 })
const s2 = publish('/api/professor_subjects/ps2', { ...methods, year: 3 })
const s3: SubjectSummary = {
  professorSubject: '/api/professor_subjects/ps3', subject: { ...geometry, year: 3 }, degree: { id: 'd1', name: 'Grado en Matemáticas' },
  university, reviewCount: 3, missing: 2, published: false,
}
export const summary: ProfessorSummary = {
  minReviews: MIN,
  overall: { reviewCount: reviews.length, scores: scores(reviews) },
  subjects: [{ ...s1, reply: longReply }, s2, s3],
}
/** Mismo docente con denuncias pendientes a los tres niveles y respuesta en la asignatura sin resumen. */
export const reportedSummary: ProfessorSummary = {
  ...summary, reported: true,
  subjects: [s1, { ...s2, reported: true, reply: shortReply }, { ...s3, reply: shortReply }],
}

const people = [
  ['Elena Vidal Montoro', 'Cálculo I, Métodos numéricos'], ['Tomás Arrieta Sanz', 'Álgebra lineal'],
  ['Nuria Peñalver Gil', 'Estadística'], ['Íñigo Calvo Beltrán', 'Programación'],
]
const subjects = [calculus.name, methods.name, geometry.name, 'Álgebra lineal', 'Estadística', 'Programación']
export const universities = [
  { name: 'Universidad de Ribalta', degrees: 'Matemáticas y Física' },
  { name: 'Universidad del Cierzo', degrees: 'Ingeniería Informática' },
]

const plain = (s: string) => s.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase()
export function search(query: string): SearchGroup[] {
  const q = plain(query.trim())
  if (!q) return []
  const hits = (list: string[][], to: string) => list.filter(([t]) => plain(t).includes(q)).map(([text, detail]) => ({ id: text, text, detail, to }))
  return [
    { title: 'Docentes', hits: hits(people, '/_diseno/docente') },
    { title: 'Asignaturas', hits: hits(subjects.map((s) => [s, 'Universidad de Ribalta']), '/_diseno/docente') },
    { title: 'Universidades', hits: hits(universities.map((u) => [u.name, u.degrees]), '/_diseno/portada') },
  ]
}
