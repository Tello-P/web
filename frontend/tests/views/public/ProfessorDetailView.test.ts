import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, type VueWrapper } from '@vue/test-utils'
import ProfessorDetailView from '../../../src/views/public/ProfessorDetailView.vue'
import type { ReviewOutput } from '../../../src/types/api'
import { collection, networkError, reply } from '../../support/server'
import { server } from '../../support/context'
import { degree, professor, professorSubject, review, reviewTag, subject, university, withoutNulls } from '../../support/fixtures'
import type { Session } from '../../support/session'
import { answer, button, buttons, click, field, fill, link, mountView, options, page, pageText } from '../../support/mount'

const REVIEWS = 'GET /api/reviews'
const LIKE = 'POST /api/reviews/r1/like'
const REPORT = 'POST /api/reports'
const CLAIM = 'POST /api/data_requests'
const TAGS = 'GET /api/review_tags'

beforeEach(() => {
  server
    .on('GET /api/professors/p1', reply(professor()))
    .on(REVIEWS, reply(collection([review()])))
    .on('GET /api/professor_subjects', reply(collection([
      professorSubject(),
      professorSubject({ '@id': '/api/professor_subjects/ps2', id: 'ps2', subject: '/api/subjects/s2' }),
    ])))
    .on('GET /api/subjects/s1', reply(subject()))
    .on('GET /api/subjects/s2', reply(subject({ '@id': '/api/subjects/s2', id: 's2', name: 'Álgebra' })))
    .on(TAGS, reply(collection([])))
})

const setup = (session: Session = 'anon') =>
  mountView(ProfessorDetailView, { path: '/professors/p1', session, props: { id: 'p1' } })

describe('cabecera', () => {
  it('muestra nombre, media y número de reseñas', async () => {
    const { wrapper } = await setup()
    expect(wrapper.find('h1').text()).toBe('Marta Ruiz')
    expect(pageText()).toContain('7,5/ 10')
    expect(pageText()).toContain('(2 reseñas)')
    expect(server.callsTo(REVIEWS)[0].params).toEqual({ professor: 'p1' })
    expect(server.callsTo('GET /api/professor_subjects')[0].params).toEqual({ professor: 'p1' })
  })

  it('volver retrocede en el historial', async () => {
    const { wrapper, router } = await setup()
    const back = vi.spyOn(router, 'back')
    await click(wrapper, 'Volver')
    expect(back).toHaveBeenCalledOnce()
  })

  it.each([
    ['404', reply(null, 404), 'Este profesor no existe o su ficha no está disponible.'],
    ['500', reply(null, 500), 'No se pudo cargar la ficha.'],
    ['red caída', networkError(), 'No se pudo cargar la ficha.'],
  ])('%s: explica qué pasa y deja reintentar', async (_, r, message) => {
    server.on('GET /api/professors/p1', r)
    const { wrapper } = await setup('user')
    expect(pageText()).toContain(message)
    expect(link(wrapper, 'Volver al inicio').attributes('href')).toBe('/')
    expect(wrapper.find('form').exists()).toBe(false)

    server.on('GET /api/professors/p1', reply(professor()))
    await click(wrapper, 'Reintentar')
    expect(wrapper.find('h1').text()).toBe('Marta Ruiz')
  })

  it('mientras carga, lo dice', async () => {
    const pending = server.hold('GET /api/professors/p1')
    await setup()
    expect(pageText()).toBe('Cargando…')
    pending.resolve(reply(professor()))
    await flushPromises()
    expect(pageText()).not.toContain('Cargando…')
  })

  it('una asignatura que no carga no estorba a las demás', async () => {
    server.on('GET /api/subjects/s1', reply(null, 500))
    const { wrapper } = await setup('user')
    expect(options(field(wrapper, 'Asignatura'))).toEqual(['Álgebra'])
  })
})

describe('reseñas', () => {
  it('sin reseñas lo dice', async () => {
    server.on(REVIEWS, reply(collection([])))
    await setup()
    expect(pageText()).toContain('Aún no hay reseñas para este profesor.')
  })

  it('sin reseñas no enseña un cero como nota', async () => {
    server.on('GET /api/professors/p1', reply(professor({ globalRatingCache: 0, reviewCount: 0 })))
    server.on(REVIEWS, reply(collection([])))
    await setup()
    expect(pageText()).toContain('Aún sin valoraciones')
    expect(pageText()).not.toContain('/ 10')
  })

  it('muestra autor, asignatura, grado, fecha y notas', async () => {
    server.on(REVIEWS, reply(collection([review({ scoreDifficulty: 3, scoreWorkload: 4, scoreExamDifficulty: 9 })])))
    await setup()
    for (const t of ['ana', 'Cálculo', 'Informática', '2026-05-01', '3/10', '4/10', '9/10']) expect(pageText()).toContain(t)
  })

  // La API omite las claves null: undefined no es una respuesta negativa.
  it.each([['null', review()], ['ausentes', withoutNulls(review())]])('no inventa lo que nadie respondió (%s)', async (_, r) => {
    server.on(REVIEWS, reply(collection([r])))
    await setup()
    for (const t of ['✓', '✗', 'Fama de', 'Los fallos restan', 'Pasa lista', 'Dificultad de aprobar', 'Carga de trabajo', '/10']) {
      expect(pageText()).not.toContain(t)
    }
  })

  const shown: [string, keyof ReviewOutput][] = [
    ['Asistencia obligatoria', 'attendanceMandatory'], ['Asistencia cuenta para nota', 'attendanceCountsForGrade'],
    ['Muchos trabajos', 'manyAssignments'], ['Trabajos pesan más que el examen', 'assignmentsWeightMoreThanExam'],
    ['Permite apuntes en el examen', 'allowsNotesInExam'], ['Sube nota con participación', 'participationBoostsGrade'],
    ['Explica bien', 'explainsWell'], ['Resuelve dudas / accesible', 'accessible'], ['Examen tipo test', 'examIsTest'],
    ['Da segundas oportunidades', 'givesSecondChances'], ['Sigue temario fijo', 'followsFixedSyllabus'],
    ['Corrige rápido', 'gradesQuickly'], ['Repite exámenes de años anteriores', 'repeatsOldExams'],
    ['Reutiliza preguntas de exámenes pasados', 'reusesOldQuestions'], ['Da temario cerrado', 'givesClosedSyllabus'],
    ['Exámenes sorpresa', 'unexpectedExams'], ['Sube modelos de examen', 'sharesSampleExams'],
    ['Permite calculadora / formulario', 'allowsCalculatorFormulaSheet'], ['Redondea la nota hacia arriba', 'roundsUpFinalGrade'],
    ['Tiene liberatorios (parciales)', 'hasPartialExams'], ['Guarda notas de parciales', 'savesPartialGrades'],
    ['Los trabajos suben mucho la nota', 'assignmentsBoostGradeALot'], ['Hay examen final', 'hasFinalExam'],
    ['Se puede aprobar sin asistir', 'canPassWithoutAttending'], ['Da puntos extra', 'extraPoints'],
    ['Hace media aunque suspendas una parte', 'averagesEvenIfFail'], ['Pasa lista', 'takesAttendance'],
    ['Penaliza faltas de ortografía', 'penalizesSpelling'], ['Permite entregar tarde', 'allowsLateSubmissions'],
    ['Exige tutorías', 'requiresTutoringSessions'], ['Clases grabadas / material online', 'hasRecordedClassesOrOnlineMaterial'],
  ]

  it.each(shown)('"%s" distingue sí, no y sin responder', async (label, key) => {
    server.on(REVIEWS, reply(collection([review({ [key]: true })])))
    const yes = await setup()
    expect(pageText()).toContain(`✓ ${label}`)
    yes.wrapper.unmount()

    server.on(REVIEWS, reply(collection([review({ [key]: false })])))
    const no = await setup()
    expect(pageText()).toContain(`✗ ${label}`)
    no.wrapper.unmount()

    server.on(REVIEWS, reply(collection([review()])))
    await setup()
    expect(pageText()).not.toContain(label)
  })

  it.each([
    [{ reputationHard: true }, 'Fama de hueso'],
    [{ reputationHard: false }, 'Fama de fácil'],
    [{ takesAttendance: true, attendanceFrequency: 'a veces' }, 'Pasa lista (a veces)'],
  ])('campos especiales: %o', async (fields, text) => {
    server.on(REVIEWS, reply(collection([review(fields)])))
    await setup()
    expect(pageText()).toContain(text)
  })

  it('la penalización por fallo muestra cuánto resta', async () => {
    server.on(REVIEWS, reply(collection([review({ wrongAnswerPenalty: true, wrongAnswerPenaltyAmount: '1/3' })])))
    await setup()
    expect(pageText()).toContain('1/3')
  })

  it('filtra por asignatura solo si hay más de una', async () => {
    const { wrapper: single } = await setup()
    expect(single.findAll('label').some((l) => l.text().startsWith('Filtrar'))).toBe(false)
    single.unmount()

    server.on(REVIEWS, reply(collection([
      review(), review({ id: 'r2', username: 'luis', subjectName: 'Álgebra' }), review({ id: 'r3', username: 'eva' }),
    ])))
    const { wrapper } = await setup()
    const filter = 'Filtrar por asignatura:'
    expect(options(field(wrapper, filter))).toEqual(['Todas', 'Cálculo', 'Álgebra'])

    await fill(wrapper, filter, 'Álgebra')
    expect(pageText()).toContain('(1 de 3)')
    expect(pageText()).toContain('luis')
    expect(pageText()).not.toContain('eva')
    await fill(wrapper, filter, '')
    expect(pageText()).toContain('eva')
  })
})

describe('me gusta', () => {
  const useful = (w: VueWrapper) => button(w, /^Útil/).text().replace(/\s+/g, ' ')
  const withReview = (o: Partial<ReviewOutput>) => server.on(REVIEWS, reply(collection([review(o)])))

  it('el anónimo ve el recuento, no el botón', async () => {
    withReview({ likeCount: 1 })
    const one = await setup()
    expect(pageText()).toContain('1 útil')
    expect(buttons(one.wrapper, /^Útil/)).toHaveLength(0)
    one.wrapper.unmount()

    withReview({ likeCount: 3 })
    await setup()
    expect(pageText()).toContain('3 útiles')
  })

  it('suma antes de que responda la API', async () => {
    withReview({ likeCount: 2 })
    const pending = server.hold(LIKE)
    const { wrapper } = await setup('user')
    await click(wrapper, /^Útil/)
    expect(useful(wrapper)).toBe('Útil (3)')
    pending.resolve(reply({ liked: true }))
    await flushPromises()
    expect(useful(wrapper)).toBe('Útil (3)')
  })

  it('volver a pulsar lo quita', async () => {
    withReview({ likeCount: 2, likedByMe: true })
    server.on(LIKE, reply({ liked: false }))
    const { wrapper } = await setup('user')
    await click(wrapper, /^Útil/)
    expect(useful(wrapper)).toBe('Útil (1)')
  })

  it.each([
    ['al sumar', { likeCount: 2, likedByMe: false }, 'Útil (2)'],
    ['al quitar', { likeCount: 2, likedByMe: true }, 'Útil (2)'],
  ])('deshace el cambio si la API falla %s', async (_, state, expected) => {
    withReview(state)
    server.on(LIKE, reply(null, 500))
    const { wrapper } = await setup('user')
    await click(wrapper, /^Útil/)
    expect(useful(wrapper)).toBe(expected)

    // También se deshizo likedByMe: el siguiente clic repite el mismo sentido.
    server.on(LIKE, reply({ liked: !state.likedByMe }))
    await click(wrapper, /^Útil/)
    expect(useful(wrapper)).toBe(state.likedByMe ? 'Útil (1)' : 'Útil (3)')
  })

  it('manda la respuesta del servidor si no coincide', async () => {
    withReview({ likeCount: 2 })
    server.on(LIKE, reply({ liked: false }))
    const { wrapper } = await setup('user')
    await click(wrapper, /^Útil/)
    expect(useful(wrapper)).toBe('Útil (2)')
  })
})

describe('formulario de reseña', () => {
  const POST = 'POST /api/reviews'
  const SEND = 'Enviar reseña'

  async function rate(w: VueWrapper) {
    await answer(w, 'Dificultad de aprobar', '3')
    await answer(w, 'Carga de trabajo', '10')
    await answer(w, 'Dificultad exámenes', '1')
  }
  const sent = () => server.bodies(POST)[0] as Record<string, unknown>

  it('el anónimo ve la invitación a entrar', async () => {
    const { wrapper } = await setup()
    expect(buttons(wrapper, SEND)).toHaveLength(0)
    expect(link(wrapper, 'Iniciar sesión').attributes('href')).toBe('/login')
    expect(link(wrapper, 'Crear cuenta').attributes('href')).toBe('/register')
  })

  it('sin asignaturas no se puede reseñar', async () => {
    server.on('GET /api/professor_subjects', reply(collection([])))
    const { wrapper } = await setup('user')
    expect(buttons(wrapper, SEND)).toHaveLength(0)
  })

  it('no deja enviar hasta puntuar las tres notas', async () => {
    const { wrapper } = await setup('user')
    const disabled = () => button(wrapper, SEND).attributes('disabled') !== undefined
    expect(disabled()).toBe(true)
    await answer(wrapper, 'Dificultad de aprobar', '3')
    await answer(wrapper, 'Carga de trabajo', '10')
    expect(disabled()).toBe(true)
    await answer(wrapper, 'Dificultad exámenes', '1')
    expect(disabled()).toBe(false)
  })

  it('lo no respondido va como null', async () => {
    server.on(POST, reply({}, 201))
    const { wrapper } = await setup('user')
    await rate(wrapper)
    await click(wrapper, SEND)

    const { professorSubject: ps, scoreGlobal, scoreDifficulty, scoreWorkload, scoreExamDifficulty, ...rest } = sent()
    expect({ ps, scoreGlobal, scoreDifficulty, scoreWorkload, scoreExamDifficulty }).toEqual({
      ps: '/api/professor_subjects/ps1', scoreGlobal: 5, scoreDifficulty: 3, scoreWorkload: 10, scoreExamDifficulty: 1,
    })
    const { tags, ...answers } = rest
    expect(tags).toEqual([])
    expect(Object.keys(answers)).toHaveLength(35)
    expect(new Set(Object.values(answers))).toEqual(new Set([null]))
  })

  it('manda la asignatura y la nota global elegidas', async () => {
    server.on(POST, reply({}, 201))
    const { wrapper } = await setup('user')
    await fill(wrapper, 'Asignatura', '/api/professor_subjects/ps2')
    await fill(wrapper, 'Valoración global', 9)
    await rate(wrapper)
    await click(wrapper, SEND)
    expect(sent()).toMatchObject({ professorSubject: '/api/professor_subjects/ps2', scoreGlobal: 9 })
  })

  const questions: [string, string][] = [
    ['¿Hay que asistir obligatoriamente?', 'attendanceMandatory'], ['¿Asistencia cuenta para la nota?', 'attendanceCountsForGrade'],
    ['¿Manda muchos trabajos?', 'manyAssignments'], ['¿Los trabajos pesan más que el examen?', 'assignmentsWeightMoreThanExam'],
    ['¿Permite apuntes en el examen?', 'allowsNotesInExam'], ['¿Sube nota con participación?', 'participationBoostsGrade'],
    ['¿Explica bien / claro?', 'explainsWell'], ['¿Resuelve dudas / accesible?', 'accessible'],
    ['¿Examen tipo test?', 'examIsTest'], ['¿Da segundas oportunidades?', 'givesSecondChances'],
    ['¿Sigue un temario fijo?', 'followsFixedSyllabus'], ['¿Corrige rápido?', 'gradesQuickly'],
    ['¿Repite exámenes de años anteriores?', 'repeatsOldExams'], ['¿Reutiliza preguntas de exámenes pasados?', 'reusesOldQuestions'],
    ['¿Da temario cerrado?', 'givesClosedSyllabus'], ['¿Exámenes sorpresa?', 'unexpectedExams'],
    ['¿Sube modelos de examen?', 'sharesSampleExams'], ['¿Permite calculadora / formulario?', 'allowsCalculatorFormulaSheet'],
    ['¿Redondea la nota final hacia arriba?', 'roundsUpFinalGrade'], ['¿Los fallos restan en el test?', 'wrongAnswerPenalty'],
    ['¿Tiene liberatorios (parciales)?', 'hasPartialExams'],
    ['¿Guarda notas de parciales para la siguiente convocatoria?', 'savesPartialGrades'],
    ['¿Los trabajos suben mucho la nota?', 'assignmentsBoostGradeALot'], ['¿Hay examen final?', 'hasFinalExam'],
    ['¿Se puede aprobar sin asistir?', 'canPassWithoutAttending'], ['¿Da puntos extra?', 'extraPoints'],
    ['¿Hace media aunque suspendas una parte?', 'averagesEvenIfFail'], ['¿Pasa lista?', 'takesAttendance'],
    ['¿Penaliza faltas de ortografía?', 'penalizesSpelling'], ['¿Permite entregar tarde?', 'allowsLateSubmissions'],
    ['¿Exige asistencia a tutorías?', 'requiresTutoringSessions'],
    ['¿Clases grabadas / material online?', 'hasRecordedClassesOrOnlineMaterial'],
  ]

  async function openDetails() {
    server.on(POST, reply({}, 201))
    const { wrapper } = await setup('user')
    expect(pageText()).not.toContain('¿Da puntos extra?')
    await click(wrapper, 'Añadir más detalles (opcional)')
    await rate(wrapper)
    return wrapper
  }

  it.each(['Sí', 'No'])('cada pregunta opcional rellena su campo (%s)', async (choice) => {
    const wrapper = await openDetails()
    for (const [q] of questions) await answer(wrapper, q, choice)
    await click(wrapper, SEND)
    expect(sent()).toMatchObject(Object.fromEntries(questions.map(([, k]) => [k, choice === 'Sí'])))
  })

  it.each(['Sí', 'No'])('pulsar dos veces %s deja la pregunta sin responder', async (choice) => {
    const wrapper = await openDetails()
    for (const [q] of questions) {
      await answer(wrapper, q, choice)
      await answer(wrapper, q, choice)
    }
    await click(wrapper, SEND)
    expect(sent()).toMatchObject(Object.fromEntries(questions.map(([, k]) => [k, null])))
  })

  it('las preguntas dependientes solo aparecen tras un Sí', async () => {
    const wrapper = await openDetails()
    expect(pageText()).not.toContain('¿Cuánto resta?')
    expect(pageText()).not.toContain('¿Con qué frecuencia?')
    await answer(wrapper, '¿Los fallos restan en el test?', 'Sí')
    await answer(wrapper, '¿Cuánto resta?', '1/3')
    await answer(wrapper, '¿Pasa lista?', 'Sí')
    await answer(wrapper, '¿Con qué frecuencia?', 'raramente')
    await answer(wrapper, '¿Fama de...?', 'Hueso')
    await click(wrapper, SEND)
    expect(sent()).toMatchObject({
      wrongAnswerPenalty: true, wrongAnswerPenaltyAmount: '1/3',
      takesAttendance: true, attendanceFrequency: 'raramente', reputationHard: true,
    })
  })

  it('las opciones dependientes y la fama se pueden retirar', async () => {
    const wrapper = await openDetails()
    await answer(wrapper, '¿Los fallos restan en el test?', 'Sí')
    await answer(wrapper, '¿Pasa lista?', 'Sí')
    for (const [q, o] of [['¿Cuánto resta?', '1/2'], ['¿Con qué frecuencia?', 'siempre'], ['¿Fama de...?', 'Fácil']]) {
      await answer(wrapper, q, o)
      await answer(wrapper, q, o)
    }
    await click(wrapper, SEND)
    expect(sent()).toMatchObject({ wrongAnswerPenaltyAmount: null, attendanceFrequency: null, reputationHard: null })
  })

  it('tras enviar recarga la ficha y vacía el formulario', async () => {
    server.on(POST, reply({}, 201))
    const { wrapper } = await setup('user')
    await click(wrapper, 'Añadir más detalles (opcional)')
    await rate(wrapper)
    server.on(REVIEWS, reply(collection([review({ username: 'nueva' })])))
      .on('GET /api/professors/p1', reply(professor({ globalRatingCache: 6.2, reviewCount: 3 })))
    await click(wrapper, SEND)

    expect(pageText()).toContain('nueva')
    expect(pageText()).toContain('6,2')
    expect(button(wrapper, SEND).attributes('disabled')).toBeDefined()
    expect(pageText()).not.toContain('¿Da puntos extra?')
  })

  it.each([
    ['409 con detalle', reply({ detail: 'Espera 12 días' }, 409), 'Espera 12 días (el plazo se cuenta desde tu última edición de esta reseña)'],
    ['409 sin detalle', reply(null, 409), 'Ya reseñaste esto recientemente.'],
    ['422', reply({ detail: 'x', violations: [{ message: 'Uno.' }, { message: 'Dos.' }] }, 422), 'Uno. Dos.'],
    ['422 solo con detalle', reply({ detail: 'Etiqueta retirada.' }, 422), 'Etiqueta retirada.'],
    ['422 sin detalle', reply(null, 422), 'No se pudo enviar la reseña.'],
    ['429', reply({ detail: 'Demasiadas reseñas creadas.' }, 429), 'Demasiadas reseñas creadas.'],
    ['429 sin detalle', reply(null, 429), 'Demasiadas reseñas en poco tiempo.'],
    ['500', reply({ detail: 'Internal Server Error' }, 500), 'No se pudo enviar la reseña.'],
    ['red caída', networkError(), 'No se pudo enviar la reseña.'],
  ])('%s: avisa y conserva lo rellenado', async (_, r, message) => {
    server.on(POST, r)
    const { wrapper } = await setup('user')
    await rate(wrapper)
    await click(wrapper, SEND)
    expect(pageText()).toContain(message)
    expect(button(wrapper, SEND).attributes('disabled')).toBeUndefined()
  })

  it('mientras envía, bloquea el botón', async () => {
    const pending = server.hold(POST)
    const { wrapper } = await setup('user')
    await rate(wrapper)
    await click(wrapper, SEND)
    expect(button(wrapper, 'Enviando…').attributes('disabled')).toBeDefined()
    pending.resolve(reply(null, 500))
    await flushPromises()
  })

  it('si la reseña se guarda pero falla la recarga, no dice que no se envió', async () => {
    server.on(POST, reply({}, 201))
    const { wrapper } = await setup('user')
    await rate(wrapper)
    server.on(REVIEWS, reply(null, 500))
    await click(wrapper, SEND)
    expect(pageText()).not.toContain('No se pudo enviar la reseña.')
    expect(pageText()).toContain('Tu reseña se ha guardado')
    expect(button(wrapper, SEND).attributes('disabled')).toBeDefined()
  })
})

describe('etiquetas', () => {
  const POST = 'POST /api/reviews'
  const MAX = 5
  const many = Array.from({ length: MAX + 1 }, (_, i) =>
    reviewTag({ '@id': `/api/review_tags/t${i}`, id: `t${i}`, name: `Etiqueta ${i}` }))
  const tag = (w: VueWrapper, name: string) => field(w, name) as ReturnType<typeof field>
  const toggle = async (w: VueWrapper, name: string, on = true) => {
    await tag(w, name).setValue(on)
  }
  async function send(w: VueWrapper) {
    for (const q of ['Dificultad de aprobar', 'Carga de trabajo', 'Dificultad exámenes']) await answer(w, q, '5')
    await click(w, 'Enviar reseña')
  }

  it('se muestran en la reseña que las tiene', async () => {
    server.on(REVIEWS, reply(collection([review({ tags: [{ id: 't1', name: 'Clases amenas' }] }), review({ id: 'r2' })])))
    const { wrapper } = await setup()
    const lists = wrapper.findAll('ul[aria-label="Etiquetas"]')
    expect(lists.map((l) => l.text())).toEqual(['Clases amenas'])
  })

  it('viajan como IRI y se vacían tras enviar', async () => {
    server.on(TAGS, reply(collection(many))).on(POST, reply({}, 201))
    const { wrapper } = await setup('user')
    for (const name of ['Etiqueta 0', 'Etiqueta 1', 'Etiqueta 2']) await toggle(wrapper, name)
    await toggle(wrapper, 'Etiqueta 1', false)
    await send(wrapper)
    expect(server.bodies(POST)).toMatchObject([{ tags: ['/api/review_tags/t0', '/api/review_tags/t2'] }])
    expect(pageText()).toContain('Seleccionadas: 0 de 5.')
  })

  it('no deja pasar de cinco, y quitar una libera el resto', async () => {
    server.on(TAGS, reply(collection(many)))
    const { wrapper } = await setup('user')
    for (const t of many.slice(0, MAX)) await toggle(wrapper, t.name)
    expect(pageText()).toContain('Seleccionadas: 5 de 5.')
    expect(tag(wrapper, 'Etiqueta 5').element.disabled).toBe(true)
    expect(tag(wrapper, 'Etiqueta 0').element.disabled).toBe(false)
    await toggle(wrapper, 'Etiqueta 0', false)
    expect(tag(wrapper, 'Etiqueta 5').element.disabled).toBe(false)
  })

  // Un admin también recibe las retiradas.
  it('no ofrece las retiradas', async () => {
    server.on(TAGS, reply(collection([reviewTag(), reviewTag({ id: 't2', '@id': '/api/review_tags/t2', name: 'Vieja', active: false })])))
    await setup('admin')
    expect(pageText()).toContain('Clases amenas')
    expect(pageText()).not.toContain('Vieja')
  })

  it.each([['500', reply(null, 500)], ['red caída', networkError()]])('si no cargan (%s), la ficha y el formulario siguen sirviendo', async (_, r) => {
    server.on(TAGS, r).on(POST, reply({}, 201))
    const { wrapper } = await setup('user')
    expect(wrapper.find('h1').text()).toBe('Marta Ruiz')
    await send(wrapper)
    expect(server.bodies(POST)).toMatchObject([{ tags: [] }])
  })

  it('si el envío falla por una etiqueta retirada, la quita y conserva las demás', async () => {
    server.sequence(TAGS, reply(collection(many)), reply(collection(many.slice(1))))
    server.on(POST, reply({ detail: 'Etiqueta retirada.' }, 422))
    const { wrapper } = await setup('user')
    await toggle(wrapper, 'Etiqueta 0')
    await toggle(wrapper, 'Etiqueta 1')
    await send(wrapper)
    expect(pageText()).toContain('Etiqueta retirada.')
    expect(pageText()).not.toContain('Etiqueta 0')
    await click(wrapper, 'Enviar reseña')
    expect(server.bodies(POST)[1]).toMatchObject({ tags: ['/api/review_tags/t1'] })
  })
})

describe('denunciar', () => {
  const OPEN = 'Enviar reporte'

  async function open(session: Session = 'user') {
    const m = await setup(session)
    await click(m.wrapper, 'Reportar')
    return m
  }

  it('el anónimo no puede denunciar', async () => {
    const { wrapper } = await setup()
    expect(buttons(wrapper, 'Reportar')).toHaveLength(0)
    expect(buttons(wrapper, '!')).toHaveLength(0)
  })

  it('denuncia al profesor y confirma', async () => {
    server.on(REPORT, reply({}, 201))
    await open()
    expect(pageText()).toContain('Reportar: Marta Ruiz')
    await fill(page(), 'Motivo', 'nombre_incorrecto')
    await click(page(), OPEN)
    expect(server.bodies(REPORT)).toEqual([{ reason: 'nombre_incorrecto', reasonOtherText: null, professor: '/api/professors/p1' }])
    expect(pageText()).toContain('Reporte enviado.')
    await click(page(), 'Cerrar')
    expect(pageText()).not.toContain('Reporte enviado.')
  })

  it.each([
    ['usuario', undefined, 'ana', { targetUser: '/api/users/usr1' }],
    ['asignatura', 'Reportar asignatura', 'Cálculo', { subject: '/api/subjects/s1' }],
    ['grado', 'Reportar grado', 'Informática', { degree: '/api/degrees/d1' }],
  ])('denuncia %s desde una reseña', async (_, title, label, target) => {
    server.on(REPORT, reply({}, 201))
    const { wrapper } = await setup('user')
    await buttons(wrapper, '!').find((b) => b.attributes('title') === title)!.trigger('click')
    expect(pageText()).toContain(`Reportar: ${label}`)
    await click(page(), OPEN)
    expect(server.bodies(REPORT)).toEqual([{ reason: 'nombre_inapropiado', reasonOtherText: null, ...target }])
  })

  it('"Otro" exige explicación y la envía recortada', async () => {
    server.on(REPORT, reply({}, 201))
    await open()
    await fill(page(), 'Motivo', 'otro')
    expect(button(page(), OPEN).attributes('disabled')).toBeDefined()
    await fill(page(), 'Explica el motivo', '   ')
    expect(button(page(), OPEN).attributes('disabled')).toBeDefined()
    await fill(page(), 'Explica el motivo', '  duplicado ')
    await click(page(), OPEN)
    expect(server.bodies(REPORT)).toMatchObject([{ reason: 'otro', reasonOtherText: 'duplicado' }])
  })

  it('la explicación no viaja si luego se cambia el motivo', async () => {
    server.on(REPORT, reply({}, 201))
    await open()
    await fill(page(), 'Motivo', 'otro')
    await fill(page(), 'Explica el motivo', 'duplicado')
    await fill(page(), 'Motivo', 'spam')
    await click(page(), OPEN)
    expect(server.bodies(REPORT)).toMatchObject([{ reason: 'spam', reasonOtherText: null }])
  })

  it.each([
    ['409', reply({ detail: 'x' }, 409), 'Ya tienes una denuncia pendiente sobre este contenido.'],
    ['429', reply({ detail: 'x' }, 429), 'Demasiadas denuncias en poco tiempo. Espera un momento.'],
    ['422 con detail', reply({ detail: 'Motivo no válido.' }, 422), 'Motivo no válido.'],
    ['422 en formato hydra', reply({ 'hydra:description': 'Descripción hydra.' }, 422), 'Descripción hydra.'],
    ['500', reply(null, 500), 'No se pudo enviar el reporte.'],
    ['red caída', networkError(), 'No se pudo enviar el reporte.'],
  ])('%s: mensaje propio y se puede reintentar', async (_, r, message) => {
    server.on(REPORT, r)
    await open()
    await click(page(), OPEN)
    expect(pageText()).toContain(message)
    expect(button(page(), OPEN).attributes('disabled')).toBeUndefined()
  })

  it('mientras envía, bloquea el botón', async () => {
    const pending = server.hold(REPORT)
    await open()
    await click(page(), OPEN)
    expect(button(page(), 'Enviando…').attributes('disabled')).toBeDefined()
    pending.resolve(reply({}, 201))
    await flushPromises()
  })

  it('cerrar y reabrir empieza de cero', async () => {
    server.on(REPORT, reply(null, 409))
    const { wrapper } = await open()
    await fill(page(), 'Motivo', 'spam')
    await click(page(), OPEN)
    await click(page(), '✕')
    expect(pageText()).not.toContain('Reportar: Marta Ruiz')
    await click(wrapper, 'Reportar')
    expect(field(page(), 'Motivo').element.value).toBe('nombre_inapropiado')
    expect(pageText()).not.toContain('Ya tienes una denuncia pendiente')
  })
})

describe('reclamación del profesor', () => {
  async function open() {
    const m = await setup()
    await click(m.wrapper, 'Soy este profesor')
    await fill(m.wrapper, 'Tu nombre completo', 'Marta Ruiz')
    await fill(m.wrapper, 'Email institucional', 'marta@udp.test')
    return m
  }

  it('la envía un anónimo, con supresión por defecto y el honeypot vacío', async () => {
    server.on(CLAIM, reply({}, 201))
    const { wrapper } = await open()
    await fill(wrapper, 'Explica brevemente tu solicitud', 'No soy yo')
    await click(wrapper, 'Enviar solicitud')
    expect(server.bodies(CLAIM)).toEqual([{
      type: 'supresion', requesterName: 'Marta Ruiz', requesterEmail: 'marta@udp.test',
      message: 'No soy yo', professor: '/api/professors/p1', honeypot: '',
    }])
    expect(pageText()).toContain('Solicitud enviada correctamente.')
    expect(buttons(wrapper, 'Soy este profesor')).toHaveLength(0)
  })

  it.each(['oposicion', 'rectificacion'])('permite pedir %s', async (type) => {
    server.on(CLAIM, reply({}, 201))
    const { wrapper } = await open()
    await wrapper.find(`input[type="radio"][value="${type}"]`).setValue()
    await click(wrapper, 'Enviar solicitud')
    expect(server.bodies(CLAIM)).toMatchObject([{ type }])
  })

  it.each([['429', reply({ detail: 'x' }, 429)], ['422', reply(null, 422)]])('%s: avisa y conserva lo escrito', async (_, r) => {
    server.on(CLAIM, r)
    const { wrapper } = await open()
    await click(wrapper, 'Enviar solicitud')
    expect(pageText()).toContain('No se pudo enviar la solicitud. Inténtalo de nuevo.')
    expect(field(wrapper, 'Tu nombre completo').element.value).toBe('Marta Ruiz')
  })

  it('no envía sin nombre ni email', async () => {
    const { wrapper } = await setup()
    await click(wrapper, 'Soy este profesor')
    await click(wrapper, 'Enviar solicitud')
    expect(server.callsTo(CLAIM)).toHaveLength(0)
  })

  it('cancelar cierra el formulario', async () => {
    const { wrapper } = await open()
    await click(wrapper, 'Cancelar')
    expect(buttons(wrapper, 'Enviar solicitud')).toHaveLength(0)
    expect(buttons(wrapper, 'Soy este profesor')).toHaveLength(1)
  })

  it('mientras envía, bloquea el botón', async () => {
    const pending = server.hold(CLAIM)
    const { wrapper } = await open()
    await click(wrapper, 'Enviar solicitud')
    expect(button(wrapper, 'Enviando…').attributes('disabled')).toBeDefined()
    pending.resolve(reply({}, 201))
    await flushPromises()
  })
})

describe('añadir asignatura', () => {
  const LINK = 'POST /api/professor_subjects'
  const OPEN = 'Añadir asignatura a este profesor'

  beforeEach(() => {
    server
      .on('GET /api/universities', reply(collection([university()])))
      .on('GET /api/degrees', reply(collection([degree()])))
      .on('GET /api/subjects', reply(collection([subject({ '@id': '/api/subjects/s3', id: 's3', name: 'Física' })])))
      .on(LINK, reply(professorSubject({ '@id': '/api/professor_subjects/ps3', id: 'ps3' }), 201))
  })

  async function pick() {
    const { wrapper } = await setup('user')
    await click(wrapper, OPEN)
    await fill(wrapper, 'Universidad', 'u1')
    await fill(wrapper, 'Grado', 'd1')
    await fill(wrapper, 'Asignatura', 's3')
    return wrapper
  }

  it('el anónimo no puede', async () => {
    const { wrapper } = await setup()
    expect(buttons(wrapper, OPEN)).toHaveLength(0)
  })

  it('vincula la asignatura y la ofrece para reseñar', async () => {
    const wrapper = await pick()
    await click(wrapper, 'Añadir asignatura')
    expect(server.bodies(LINK)).toEqual([{ professor: '/api/professors/p1', subject: '/api/subjects/s3' }])
    expect(pageText()).toContain('"Física" añadida correctamente.')
    expect(options(field(wrapper, 'Asignatura', 1))).toEqual(['Cálculo', 'Álgebra', 'Física'])
    expect(field(wrapper, 'Universidad').element.value).toBe('')
  })

  it('un fallo avisa y deja reintentar', async () => {
    server.on(LINK, reply(null, 409))
    const wrapper = await pick()
    await click(wrapper, 'Añadir asignatura')
    expect(pageText()).toContain('No se pudo añadir la asignatura. Puede que ya exista.')
    expect(button(wrapper, 'Añadir asignatura').attributes('disabled')).toBeUndefined()
  })

  it('mientras guarda, bloquea el botón', async () => {
    const pending = server.hold(LINK)
    const wrapper = await pick()
    await click(wrapper, 'Añadir asignatura')
    expect(button(wrapper, 'Guardando…').attributes('disabled')).toBeDefined()
    pending.resolve(reply(null, 409))
    await flushPromises()
  })

  it('deshacer la selección bloquea los niveles siguientes', async () => {
    const wrapper = await pick()
    await fill(wrapper, 'Grado', '')
    expect(field(wrapper, 'Asignatura').element.disabled).toBe(true)
    await fill(wrapper, 'Universidad', '')
    expect(field(wrapper, 'Grado').element.disabled).toBe(true)
  })

  it('cerrar y reabrir no vuelve a pedir las universidades', async () => {
    const wrapper = await pick()
    await click(wrapper, '✕')
    await click(wrapper, OPEN)
    expect(server.callsTo('GET /api/universities')).toHaveLength(1)
  })

  it('se puede reseñar la asignatura recién añadida', async () => {
    server.on('POST /api/reviews', reply({}, 201))
    const wrapper = await pick()
    await click(wrapper, 'Añadir asignatura')
    const select = field(wrapper, 'Asignatura', 1)
    select.element.value = select.findAll('option').find((o) => o.text() === 'Física')!.element.value
    await select.trigger('change')
    for (const q of ['Dificultad de aprobar', 'Carga de trabajo', 'Dificultad exámenes']) await answer(wrapper, q, '5')
    await click(wrapper, 'Enviar reseña')
    expect(server.bodies('POST /api/reviews')).toMatchObject([{ professorSubject: '/api/professor_subjects/ps3' }])
  })

  it('la primera asignatura queda elegida para reseñar', async () => {
    server.on('GET /api/professor_subjects', reply(collection([]))).on('POST /api/reviews', reply({}, 201))
    const wrapper = await pick()
    await click(wrapper, 'Añadir asignatura')
    for (const q of ['Dificultad de aprobar', 'Carga de trabajo', 'Dificultad exámenes']) await answer(wrapper, q, '5')
    await click(wrapper, 'Enviar reseña')
    expect(server.bodies('POST /api/reviews')).toMatchObject([{ professorSubject: '/api/professor_subjects/ps3' }])
  })
})
