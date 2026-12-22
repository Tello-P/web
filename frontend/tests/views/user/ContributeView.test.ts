import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import ContributeView from '../../../src/views/user/ContributeView.vue'
import { collection, networkError, reply } from '../../support/server'
import { server } from '../../support/context'
import { degree, professor, professorSubject, searchResult, subject, university } from '../../support/fixtures'
import { button, click, field, fill, link, mountView, options, page, pageText } from '../../support/mount'
import type { Session } from '../../support/session'

const me = { id: 'usr1', university: { id: 'u1', name: 'Universidad de Prueba', acronym: 'UDP' }, roles: ['ROLE_USER'] }
const pending = { status: 'pending' as const }

beforeEach(() => {
  vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] })
  server.on('GET /api/me', reply(me)).on('GET /api/me/proposals', reply(collection([]))).on('GET /api/universities', reply(collection([university()])))
    .on('GET /api/degrees', reply(collection([degree(), degree({ id: 'd2', name: 'Física', ...pending })])))
    .on('GET /api/subjects', reply(collection([subject()])))
    .on('GET /api/professors/search', reply(collection([searchResult()])))
    .on('POST /api/degrees', reply(degree({ id: 'dN', name: 'Telemática', ...pending }), 201))
    .on('POST /api/subjects', reply(subject({ id: 'sN', name: 'Redes', ...pending }), 201))
    .on('POST /api/professors', reply(professor({ id: 'pN', fullName: 'Ana Gil', ...pending }), 201))
    .on('POST /api/professor_subjects', reply(professorSubject({ '@id': '/api/professor_subjects/psN', ...pending }), 201))
})
const open = (session: Session = 'user') => mountView(ContributeView, { path: '/contribute', session })
async function person(name: string) {
  await fill(page(), /^Docente/, name)
  await vi.advanceTimersByTimeAsync(300)
  await flushPromises()
}
const send = () => page().find('form').trigger('submit').then(flushPromises)

it('parte de la universidad de la cuenta y marca lo que sigue pendiente', async () => {
  await open()
  expect(pageText()).toContain('Universidad: Universidad de Prueba')
  expect(server.callsTo('GET /api/universities')).toHaveLength(0)
  expect(options(field(page(), 'Grado'))).toEqual(['Elige uno', 'Informática', 'Física (pendiente de aprobar)', 'No está en la lista'])
})

it('todo nuevo: cuatro peticiones en orden, y a reseñar', async () => {
  await open()
  await fill(page(), 'Grado', 'new')
  await fill(page(), 'Nombre del grado', ' Telemática ')
  await fill(page(), 'Nombre de la asignatura', 'Redes')
  await fill(page(), 'Curso', '3')
  await person('Ana Gil')
  await page().find('input[value=new]').setValue()
  await send()
  expect(server.bodies('POST /api/degrees')).toEqual([{ name: 'Telemática', university: '/api/universities/u1' }])
  expect(server.bodies('POST /api/subjects')).toEqual([{ name: 'Redes', year: 3, degree: '/api/degrees/dN' }])
  expect(server.bodies('POST /api/professors')).toEqual([{ fullName: 'Ana Gil' }])
  expect(server.bodies('POST /api/professor_subjects')).toEqual([{ professor: '/api/professors/pN', subject: '/api/subjects/sN' }])
  expect(page().find('h1').text()).toBe('Propuesta enviada')
  expect(page().find('dl').text().match(/Pendiente de aprobar/g)).toHaveLength(4)
  expect(link(page(), 'Escribir la reseña').attributes('href')).toBe('/resenar/psN')
  await click(page(), 'Proponer otra cosa')
  expect(page().find('h1').text()).toBe('Propón lo que falta')
})

it('un docente que ya está solo se vincula', async () => {
  await open()
  await fill(page(), 'Grado', 'd1')
  await fill(page(), 'Asignatura', 's1')
  await person('Ruiz')
  await page().find('input[value=p1]').setValue()
  await send()
  expect(server.bodies('POST /api/professor_subjects')).toEqual([{ professor: '/api/professors/p1', subject: '/api/subjects/s1' }])
  expect(pageText()).toContain('Marta Ruiz, en Cálculo')
})

it('solo la asignatura también vale', async () => {
  await open()
  await fill(page(), 'Grado', 'd1')
  await fill(page(), 'Asignatura', 'new')
  await fill(page(), 'Nombre de la asignatura', 'Redes')
  await send()
  expect(server.callsTo('POST /api/professor_subjects')).toHaveLength(0)
  expect(page().find('h1').text()).toBe('Propuesta enviada')
})

it('si falla a medias, dice qué se guardó y reintentar no lo duplica', async () => {
  server.on('POST /api/professors', reply({ detail: 'No se puede añadir a este docente.' }, 409))
  await open()
  await fill(page(), 'Grado', 'new')
  await fill(page(), 'Nombre del grado', 'Telemática')
  await fill(page(), 'Nombre de la asignatura', 'Redes')
  await person('Ana Gil')
  await page().find('input[value=new]').setValue()
  await send()
  expect(page().find('form [role=alert]').text()).toContain('Ya hemos guardado: Telemática, Redes. No se puede añadir a este docente.')
  server.on('POST /api/professors', reply(professor({ id: 'pN', fullName: 'Ana Gil', ...pending }), 201))
  await send()
  expect(server.callsTo('POST /api/degrees')).toHaveLength(1)
  expect(server.callsTo('POST /api/subjects')).toHaveLength(1)
  expect(page().find('h1').text()).toBe('Propuesta enviada')
})

describe('lo que falta', () => {
  it('sin nada, lleva el foco al primer fallo', async () => {
    await open()
    await send()
    expect(pageText()).toContain('Elige un grado o di que no está en la lista.')
    expect(pageText()).toContain('Escribe el nombre del docente.')
    expect(document.activeElement).toBe(field(page(), 'Grado').element)
  })
  it('un nombre con números o sin decir quién es no se envía', async () => {
    await open()
    await fill(page(), 'Grado', 'd1')
    await fill(page(), 'Asignatura', 's1')
    await person('Ana 3')
    await send()
    expect(pageText()).toContain('sin números ni otros signos')
    await person('Ana')
    expect(pageText()).toContain('Dinos si es una de estas personas o alguien nuevo.')
    expect(server.callsTo('POST /api/professor_subjects')).toHaveLength(0)
  })
})

it('la administración elige universidad y publica al momento', async () => {
  server.on('GET /api/me', reply({ id: 'adm', roles: ['ROLE_ADMIN'] })).on('POST /api/degrees', reply(degree({ id: 'dN' }), 201)).on('POST /api/subjects', reply(subject({ id: 'sN' }), 201))
  await open('admin')
  await fill(page(), 'Universidad', 'u1')
  await fill(page(), 'Grado', 'new')
  await fill(page(), 'Nombre del grado', 'X')
  await fill(page(), 'Nombre de la asignatura', 'Y')
  await button(page(), 'Añadir').trigger('submit')
  await flushPromises()
  expect(page().find('h1').text()).toBe('Añadido')
  expect(pageText()).toContain('Publicado')
})

it('si no carga la cuenta, se reintenta', async () => {
  server.on('GET /api/me', networkError())
  await open()
  server.on('GET /api/me', reply(me))
  await click(page(), 'Volver a intentarlo')
  expect(page().find('form').exists()).toBe(true)
})

describe('pendientes de aprobar', () => {
  const LIST = 'GET /api/me/proposals'
  it('las propias, con enlace a la ficha y a reseñar, y se actualizan al proponer', async () => {
    server.on(LIST, reply(collection([
      { type: 'professor', id: 'p5', name: 'Ana Gil', context: '' }, { type: 'degree', id: 'd5', name: 'Telemática', context: 'Universidad de Prueba' },
      { type: 'subject', id: 's5', name: 'Redes', context: 'Telemática' }, { type: 'professor_subject', id: 'ps5', name: 'Ana Gil', context: 'Redes' },
    ])))
    await open()
    expect(page().findAll('section li > span:first-child').map((s) => s.text())).toEqual(['Docente', 'Grado', 'Asignatura', 'Docente en una asignatura'])
    expect(link(page(), 'Ana Gil').attributes('href')).toBe('/professors/p5')
    expect(page().find('[aria-label="Reseñar a Ana Gil en Redes"]').attributes('href')).toBe('/resenar/ps5')
    await fill(page(), 'Grado', 'd1')
    await fill(page(), 'Asignatura', 'new')
    await fill(page(), 'Nombre de la asignatura', 'X')
    await send()
    expect(server.callsTo(LIST)).toHaveLength(2)
  })
  it('sin ninguna lo dice; si falla, se reintenta', async () => {
    server.on(LIST, networkError())
    await open()
    server.on(LIST, reply(collection([])))
    await click(page(), 'Volver a intentarlo')
    expect(pageText()).toContain('No tienes nada pendiente.')
  })
  it('la administración no la necesita: lo suyo se publica al momento', async () => {
    await open('admin')
    expect(server.callsTo(LIST)).toHaveLength(0)
  })
})
