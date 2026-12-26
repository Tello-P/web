import { beforeEach, describe, expect, it } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import ProfessorView from '../../../src/views/admin/ProfessorView.vue'
import { collection, reply } from '../../support/server'
import { server } from '../../support/context'
import { degree, professor, professorSubject, subject } from '../../support/fixtures'
import { adminReview, confirmed, dialog, labels, outcome, row, stubDialogs } from '../../support/admin'
import { button, click, field, fill, link, mountView, page, pageText } from '../../support/mount'

stubDialogs()
const REVIEWS = 'GET /api/admin/reviews'
const REPLY = '/api/admin/professor_subjects/ps1/reply'
const BAN = 'POST /api/users/a1/ban'

const setup = () => mountView(ProfessorView, { path: '/admin/professors/p1', session: 'admin', props: { id: 'p1' } })
const replies = (text?: string) => (text ? reply({ text, date: '2026-05-01' }) : reply({}))

beforeEach(() => {
  server.on('GET /api/professors/p1', reply(professor())).on('GET /api/professor_subjects', reply(collection([professorSubject()])))
    .on('GET /api/subjects/s1', reply(subject())).on('GET /api/degrees/d1', reply(degree()))
    .on(`GET ${REPLY}`, replies()).on(REVIEWS, reply(collection([adminReview()])))
})

describe('ficha', () => {
  it('estado, asignaturas y cuántas reseñas', async () => {
    server.on(REVIEWS, reply(collection([adminReview(), adminReview({ id: 'r2', status: 'hidden' })])))
      .on('GET /api/professors/p1', reply(professor({ reported: true })))
    await setup()
    const text = pageText().replace(/\u00a0/g, ' ')
    expect(page().find('h1').text()).toBe('Marta Ruiz')
    expect(text).toContain('Publicado, 2 reseñas, 1 oculta')
    expect(text).toContain('Informática, curso 1')
    expect(document.title).toContain('Marta Ruiz')
    expect(link(page(), 'ver la cola').attributes('href')).toBe('/admin/moderation')
    // Se decide en la propia denuncia, no en dos sitios.
    expect(labels(page())).not.toContain('Ocultar la ficha')
  })
  it('sin publicar también se lee y se prepara su respuesta, avisando de cuándo se verá', async () => {
    server.on('GET /api/professors/p1', reply(professor({ status: 'hidden' }))).on(`GET ${REPLY}`, replies('La de antes')).on(`PUT ${REPLY}`, reply({}))
      .on('GET /api/professor_subjects', reply(collection([professorSubject({ status: 'rejected' })])))
    await setup()
    expect(pageText()).toContain('Rechazado.')
    expect(pageText()).toContain('La de antes')
    expect(labels(page())).toContain('Restaurar la ficha')
    await click(page(), 'Cambiar la respuesta')
    expect(await confirmed(page(), 'Publicar la respuesta')).toContain('en cuanto sea pública')
    expect(outcome()).toContain('Se verá cuando sea pública.')
  })
  it('sin asignaturas ni reseñas lo dice', async () => {
    server.on('GET /api/professor_subjects', reply(collection([]))).on(REVIEWS, reply(collection([])))
    await setup()
    expect(pageText()).toContain('No tiene ninguna asignatura.')
    expect(pageText()).toContain('Todavía no tiene ninguna.')
  })
  it('las reseñas fallan aparte de la ficha', async () => {
    server.sequence(REVIEWS, reply(null, 500), reply(collection([])))
    await setup()
    expect(pageText()).toContain('No se han podido cargar las reseñas.')
    expect(pageText()).toContain('Cálculo')
    await click(page(), 'Volver a intentarlo')
    expect(pageText()).toContain('Todavía no tiene ninguna.')
  })
  it('un docente que no existe lo dice', async () => {
    server.on('GET /api/professors/p1', reply(null, 404))
    await setup()
    expect(pageText()).toContain('Ya no existe.')
  })
})

describe('respuesta del docente', () => {
  const FIELD = 'Respuesta en Cálculo'

  it('se escribe, se ve como quedará y se publica tras confirmar', async () => {
    server.on(`PUT ${REPLY}`, reply({ text: 'x', date: '2026-05-01' }))
    await setup()
    await click(page(), 'Escribir la respuesta')
    await fill(page(), FIELD, '  Ya no hay\nparciales. ')
    expect(pageText()).toContain('Así se verá')
    expect(pageText()).toContain('Respuesta de Marta Ruiz')
    server.on(`GET ${REPLY}`, replies('Ya no hay\nparciales.'))
    const asked = await confirmed(page(), 'Publicar la respuesta')
    expect(asked).toContain('«Identidad comprobada»')
    expect(asked).not.toContain('Sustituye')
    expect(server.bodies(`PUT ${REPLY}`)).toEqual([{ text: 'Ya no hay\nparciales.' }])
    expect(outcome()).toContain('Respuesta publicada en Cálculo.')
    expect(labels(page())).toContain('Cambiar la respuesta')
  })

  it.each([
    ['', 'Escribe el texto de la respuesta.'], ['a'.repeat(1003), 'Sobran 3 caracteres.'], ['<b>Hola</b>', 'Es texto plano: quita las etiquetas HTML.'],
  ])('no publica lo que el servidor rechazaría', async (text, error) => {
    await setup()
    await click(page(), 'Escribir la respuesta')
    await fill(page(), FIELD, text)
    await click(page(), 'Publicar la respuesta')
    await flushPromises()
    expect(dialog().exists()).toBe(false)
    expect(pageText()).toContain(error)
    expect(document.activeElement).toBe(field(page(), FIELD).element)
    await fill(page(), FIELD, 'Hola, 3 < 5')
    expect(pageText()).not.toContain(error)
  })

  it('un emoji cuenta como un carácter, igual que en el servidor', async () => {
    await setup()
    await click(page(), 'Escribir la respuesta')
    await fill(page(), FIELD, '😀'.repeat(1000))
    expect(pageText()).toContain('1000 de 1000')
    await click(page(), 'Publicar la respuesta')
    expect(dialog().exists()).toBe(true)
  })

  it('cambiarla avisa de que se pierde la anterior; cancelar no toca nada', async () => {
    server.on(`GET ${REPLY}`, replies('La de antes')).on(`PUT ${REPLY}`, reply({}))
    await setup()
    await click(page(), 'Cambiar la respuesta')
    expect(field(page(), FIELD).element.value).toBe('La de antes')
    await click(page(), 'Cancelar')
    expect(page().find('textarea').exists()).toBe(false)
    await click(page(), 'Cambiar la respuesta')
    expect(await confirmed(page(), 'Publicar la respuesta')).toContain('Sustituye a la que hay')
  })

  it('borrarla pregunta', async () => {
    server.on(`GET ${REPLY}`, replies('La de antes')).on(`DELETE ${REPLY}`, reply(null, 204))
    await setup()
    expect(await confirmed(page(), 'Borrar la respuesta')).toContain('El texto se pierde')
    expect(server.callsTo(`DELETE ${REPLY}`)).toHaveLength(1)
  })
})

describe('reseñas', () => {
  it.each([
    ['Ocultar', adminReview(), 'hide', 'ya no se ve ni cuenta'],
    ['Restaurar', adminReview({ status: 'hidden' }), 'restore', 'vuelve a verse'],
    ['Restaurar', adminReview({ status: 'hidden', author: { id: 'a1', reviewCount: 1, isBanned: true } }), 'restore', 'mientras su cuenta siga suspendida'],
  ] as const)('«%s» no pregunta', async (name, review, action, text) => {
    server.on(REVIEWS, reply(collection([review]))).on('POST /api/reviews/r1/moderate', reply({}))
    await setup()
    await click(page(), name)
    await flushPromises()
    expect(server.bodies('POST /api/reviews/r1/moderate')).toEqual([{ action }])
    expect(outcome()).toContain(text)
  })

  it('suspender a quien la escribió dice cuántas reseñas arrastra; reactivar no pregunta', async () => {
    server.sequence(REVIEWS, reply(collection([adminReview()])), reply(collection([adminReview({ author: { id: 'a1', reviewCount: 4, isBanned: true } })])))
    server.on(BAN, reply({}))
    await setup()
    expect(await confirmed(page(), 'Suspender la cuenta')).toContain('todas sus reseñas, que son 4')
    expect(pageText()).toContain(', suspendida')
    await click(page(), 'Reactivar la cuenta')
    await flushPromises()
    expect(server.bodies(BAN)).toEqual([{ action: 'ban' }, { action: 'unban' }])
  })

  it('se filtran por asignatura y estado, y van por partes', async () => {
    const other = { id: 's2', name: 'Álgebra' }
    server.on(REVIEWS, reply(collection([
      ...Array.from({ length: 11 }, (_, i) => adminReview({ id: `a${i}` })),
      adminReview({ id: 'b', subject: other, status: 'hidden' }), adminReview({ id: 'c', subject: other, author: { id: 'x', reviewCount: 1, isBanned: true } }),
    ])))
    await setup()
    const shown = () => page().findAll('li[aria-label^="Reseña de"]').length
    expect(shown()).toBe(10)
    await click(page(), 'Ver más')
    expect(shown()).toBe(13)
    await fill(page(), 'Asignatura', 's2')
    expect(shown()).toBe(2)
    await fill(page(), 'Mostrar', 'hidden')
    expect(row('Reseña de Álgebra, oculta').text()).toContain('Oculta')
    expect(shown()).toBe(1)
    await fill(page(), 'Mostrar', 'banned')
    expect(row('Reseña de Álgebra, publicada').text()).toContain('cuenta con una reseña')
    await fill(page(), 'Mostrar', 'published')
    expect(pageText()).toContain('1 reseña')
  })
})

it('retirar un vínculo recarga solo la ficha', async () => {
  server.on('POST /api/professor_subjects/ps1/moderate', reply({}))
  await setup()
  await confirmed(page(), 'Retirar')
  expect(server.callsTo(REVIEWS)).toHaveLength(1)
  expect(outcome()).toContain('Retirado: Marta Ruiz en Cálculo.')
  expect(button(page(), 'Retirar').attributes('aria-label')).toBe('Retirar: Marta Ruiz en Cálculo')
})
