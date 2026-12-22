import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import CatalogView from '../../../src/views/admin/CatalogView.vue'
import { collection, reply } from '../../support/server'
import { server } from '../../support/context'
import { degree, professor, professorSubject, reviewTag, searchResult, subject, university } from '../../support/fixtures'
import { confirmed, dialog, labels, outcome, row, stubDialogs } from '../../support/admin'
import { button, click, field, fill, link, mountView, options, page, pageText } from '../../support/mount'

stubDialogs()
const taken = reply({ detail: 'Ya existe uno igual.' }, 409)
const inUse = reply({ detail: 'No se puede borrar: hay contenido que depende de esto.' }, 409)
const domain = (o = {}) => ({ '@id': '/api/university_domains/dm1', id: 'dm1', domain: 'udp.test', kind: 'student', university: '/api/universities/u1', ...o })

beforeEach(() => {
  server.on('GET /api/universities', reply(collection([university()]))).on('GET /api/university_domains', reply(collection([domain()])))
    .on('GET /api/degrees', reply(collection([degree(), degree({ id: 'd2', name: 'Física', status: 'pending' })])))
    .on('GET /api/subjects', reply(collection([subject({ id: 's2', name: 'Álgebra', year: 2 }), subject()])))
    .on('GET /api/professors', reply(collection([professor(), professor({ id: 'p2', fullName: 'Eva Sanz', status: 'pending' })])))
    .on('GET /api/professor_subjects', reply(collection([professorSubject()]))).on('GET /api/professors/p1', reply(professor()))
    .on('GET /api/review_tags', reply(collection([reviewTag()])))
})

const setup = (seccion?: string) => mountView(CatalogView, { path: `/admin/catalog${seccion ? `?seccion=${seccion}` : ''}`, session: 'admin' })
const names = () => page().findAll('li[data-row]').map((l) => l.attributes('aria-label'))
const submit = async (label: string) => { await click(page(), label); await flushPromises() }

it('las secciones son enlaces y lo elegido se conserva al cambiar', async () => {
  const { wrapper } = await setup('grados')
  await fill(page(), 'Universidad', 'u1')
  const nav = () => wrapper.findAll('nav a')
  expect(nav().map((a) => a.text())).toEqual(['Universidades', 'Grados', 'Asignaturas', 'Docentes', 'Vínculos', 'Etiquetas'])
  expect(nav().filter((a) => a.attributes('aria-current')).map((a) => a.text())).toEqual(['Grados'])
  await link(wrapper, 'Asignaturas').trigger('click')
  await flushPromises()
  expect(field(page(), 'Universidad').element.value).toBe('u1')
  expect(options(field(page(), 'Grado'))).toContain('Informática')
})

describe('universidades', () => {
  it('añadir valida, crea y abre sus dominios', async () => {
    server.on('POST /api/universities', reply(university({ id: 'u1', name: 'Nueva' }), 201))
    await setup()
    await submit('Añadir universidad')
    expect(pageText()).toContain('Escribe el nombre.')
    expect(document.activeElement).toBe(field(page(), 'Nombre').element)
    await fill(page(), 'Nombre', ' Nueva ')
    await submit('Añadir universidad')
    expect(pageText()).toContain('Escribe las siglas.')
    await fill(page(), 'Siglas', 'NVA')
    await submit('Añadir universidad')
    expect(server.bodies('POST /api/universities')).toEqual([{ name: 'Nueva', acronym: 'NVA' }])
    expect(outcome()).toContain('Añadida: Nueva.')
    expect(field(page(), 'Dominio nuevo')).toBeDefined()
  })
  it('editar manda los dos campos: la API los exige', async () => {
    server.on('PUT /api/universities/u1', reply({}))
    await setup()
    await click(page(), 'Editar')
    const form = page().findAll('form').at(-1)!
    await fill(form, 'Siglas', '')
    await click(form, 'Guardar')
    expect(form.text()).toContain('Escribe las siglas.')
    await fill(form, 'Siglas', 'UPR')
    await click(form, 'Guardar')
    expect(server.bodies('PUT /api/universities/u1')).toEqual([{ name: 'Universidad de Prueba', acronym: 'UPR' }])
  })
  it('borrar avisa de los dominios y, si no se puede, dice por qué', async () => {
    server.on('DELETE /api/universities/u1', inUse)
    await setup()
    expect(await confirmed(page(), 'Borrar')).toContain('Se borran también sus dominios')
    expect(dialog().find('[role=alert]').text()).toBe('No se puede borrar: hay contenido que depende de esto.')
  })
  it('si no cargan, lo dice', async () => {
    server.on('GET /api/university_domains', reply(null, 500))
    await setup()
    expect(pageText()).toContain('No se han podido cargar las universidades.')
  })
})

describe('dominios de correo', () => {
  async function open() {
    await setup()
    await click(page(), 'Dominios')
    return page().find('.bg-petrol-wash')
  }
  it('añade uno en minúsculas y con su tipo', async () => {
    server.on('POST /api/university_domains', reply({}, 201))
    const panel = await open()
    for (const [text, error] of [['', 'Escribe el dominio.'], ['ana@udp.test', 'sin arroba'], ['udp', 'sin arroba']]) {
      await fill(panel, 'Dominio nuevo', text)
      await submit('Añadir dominio')
      expect(panel.text()).toContain(error)
    }
    await fill(panel, 'Dominio nuevo', ' Alumni.UDP.test ')
    await fill(panel, 'De quién es', 'alumni')
    await submit('Añadir dominio')
    expect(server.bodies('POST /api/university_domains')).toEqual([{ domain: 'alumni.udp.test', kind: 'alumni', university: '/api/universities/u1' }])
  })
  it('uno repetido lo dice', async () => {
    server.on('POST /api/university_domains', taken)
    const panel = await open()
    await fill(panel, 'Dominio nuevo', 'otra.test')
    await submit('Añadir dominio')
    expect(panel.find('[role=alert]').text()).toBe('Ya existe uno igual.')
  })
  it('se edita y se borra', async () => {
    server.on('PUT /api/university_domains/dm1', reply({})).on('DELETE /api/university_domains/dm1', reply(null, 204))
    const panel = await open()
    await click(panel, 'Editar')
    await fill(panel, 'De quién es', 'staff')
    await click(panel, 'Guardar')
    await flushPromises()
    expect(server.bodies('PUT /api/university_domains/dm1')).toEqual([{ domain: 'udp.test', kind: 'staff', university: '/api/universities/u1' }])
    expect(await confirmed(panel, 'Borrar')).toContain('Las cuentas que ya existen siguen igual')
    expect(server.callsTo('DELETE /api/university_domains/dm1')).toHaveLength(1)
  })
  it('sin dominios avisa de que nadie puede registrarse', async () => {
    server.on('GET /api/university_domains', reply(collection([])))
    expect((await open()).text()).toContain('nadie de UDP puede registrarse')
    await click(page(), 'Dominios')
    expect(page().find('.bg-petrol-wash').exists()).toBe(false)
  })
})

describe('grados', () => {
  it('lo pendiente primero, y se añade con Intro', async () => {
    server.on('POST /api/degrees', reply(degree({ name: 'Química' }), 201))
    await setup('grados')
    expect(names()).toEqual([])
    await fill(page(), 'Universidad', 'u1')
    expect(server.callsTo('GET /api/degrees')[0].params).toEqual({ university: 'u1' })
    expect(names()).toEqual(['Física', 'Informática'])
    expect(labels(row('Física'))).toEqual(['Aprobar', 'Rechazar', 'Corregir datos', 'Borrar'])
    expect(labels(row('Informática'))).toEqual(['Retirar', 'Corregir datos', 'Borrar'])
    await submit('Añadir grado')
    expect(pageText()).toContain('Escribe el nombre.')
    await fill(page(), 'Grado nuevo', ' Química ')
    await page().find('form').trigger('submit')
    await flushPromises()
    expect(server.bodies('POST /api/degrees')).toEqual([{ name: 'Química', university: '/api/universities/u1' }])
  })
  it('uno retirado se puede volver a aprobar', async () => {
    server.on('GET /api/degrees', reply(collection([degree({ status: 'rejected' })]))).on('POST /api/degrees/d1/moderate', reply({}))
    await setup('grados')
    await fill(page(), 'Universidad', 'u1')
    await submit('Aprobar')
    expect(server.bodies('POST /api/degrees/d1/moderate')).toEqual([{ action: 'approve' }])
  })
  it('borrar', async () => {
    server.on('DELETE /api/degrees/d1', reply(null, 204))
    await setup('grados')
    await fill(page(), 'Universidad', 'u1')
    await confirmed(row('Informática'), 'Borrar')
    expect(outcome()).toContain('Borrado: Informática.')
  })
  it('vacío, y universidades que no cargan', async () => {
    server.on('GET /api/degrees', reply(collection([])))
    const { wrapper } = await setup('grados')
    await fill(page(), 'Universidad', 'u1')
    expect(pageText()).toContain('Esta universidad no tiene grados.')
    wrapper.unmount()
    server.on('GET /api/universities', reply(null, 500))
    await setup('grados')
    expect(pageText()).toContain('No se han podido cargar las universidades.')
  })
})

describe('asignaturas', () => {
  it('por curso, y se añaden con el curso como número', async () => {
    server.on('POST /api/subjects', reply(subject({ name: 'Óptica' }), 201))
    await setup('asignaturas')
    await fill(page(), 'Universidad', 'u1')
    await fill(page(), 'Grado', 'd1')
    expect(names()).toEqual(['Cálculo', 'Álgebra'])
    await fill(page(), 'Asignatura nueva', 'Óptica')
    await fill(page(), 'Curso', '9')
    await submit('Añadir asignatura')
    expect(pageText()).toContain('Escribe un curso del 1 al 6.')
    await fill(page(), 'Curso', '3')
    await submit('Añadir asignatura')
    expect(server.bodies('POST /api/subjects')).toEqual([{ name: 'Óptica', year: 3, degree: '/api/degrees/d1' }])
    await fill(page(), 'Universidad', '')
    expect(names()).toEqual([])
  })
  it('un grado sin asignaturas lo dice', async () => {
    server.on('GET /api/subjects', reply(collection([])))
    await setup('asignaturas')
    await fill(page(), 'Universidad', 'u1')
    await fill(page(), 'Grado', 'd1')
    expect(pageText()).toContain('Este grado no tiene asignaturas.')
  })
})

describe('docentes', () => {
  it('por universidad, lo pendiente primero; lo publicado se modera en su ficha', async () => {
    await setup('docentes')
    await fill(page(), 'Universidad', 'u1')
    expect(names()).toEqual(['Eva Sanz', 'Marta Ruiz'])
    expect(labels(row('Marta Ruiz'))).toEqual(['Corregir datos', 'Borrar'])
    expect(link(page(), 'Marta Ruiz').attributes('href')).toBe('/admin/professors/p1')
    server.on('GET /api/professors', reply(collection([])))
    await fill(page(), 'Universidad', '')
    await fill(page(), 'Universidad', 'u1')
    expect(pageText()).toContain('Esta universidad no tiene docentes.')
  })
  it('por nombre busca una vez, y añadir uno lo deja a la vista', async () => {
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] })
    server.on('GET /api/professors/search', reply(collection([searchResult({ fullName: 'Nora Gil' })]))).on('POST /api/professors', reply(professor({ fullName: 'Nora Gil' }), 201))
    await setup('docentes')
    await fill(page(), 'Buscar por nombre', 'no')
    await fill(page(), 'Buscar por nombre', 'nora')
    vi.advanceTimersByTime(250)
    await flushPromises()
    expect(server.callsTo('GET /api/professors/search').map((c) => c.params)).toEqual([{ name: 'nora' }])
    expect(row('Nora Gil').text()).toContain('Cálculo')
    server.on('GET /api/professors/search', reply(collection([])))
    await submit('Añadir docente')
    expect(pageText()).toContain('Escribe el nombre.')
    await fill(page(), 'Nombre y apellidos', 'Nora Gil')
    await submit('Añadir docente')
    expect(field(page(), 'Buscar por nombre').element.value).toBe('Nora Gil')
    vi.advanceTimersByTime(250)
    await flushPromises()
    expect(pageText()).toContain('No hay ninguno con ese nombre.')
  })
})

describe('vínculos', () => {
  async function open() {
    await setup('vinculos')
    await fill(page(), 'Universidad', 'u1')
    await fill(page(), 'Grado', 'd1')
    await fill(page(), 'Asignatura', 's1')
  }
  it('enseña quién da la asignatura y deja retirarlo', async () => {
    server.on('POST /api/professor_subjects/ps1/moderate', reply({}))
    await open()
    expect(server.callsTo('GET /api/professor_subjects')[0].params).toEqual({ subject: 's1' })
    expect(await confirmed(row('Marta Ruiz'), 'Retirar')).toContain('deja de aparecer en esta asignatura')
  })
  it('asocia a otro docente', async () => {
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] })
    server.on('GET /api/professors/search', reply(collection([searchResult({ id: 'p2' })]))).sequence('POST /api/professor_subjects', reply({}, 201), taken)
    server.on('GET /api/professor_subjects', reply(collection([])))
    await open()
    expect(pageText()).toContain('Nadie la da todavía.')
    await submit('Asociar docente')
    expect(pageText()).toContain('Busca y elige un docente.')
    const pick = async () => {
      await fill(page(), 'Docente que la da', 'marta')
      vi.advanceTimersByTime(250)
      await flushPromises()
      await page().find('input[type=radio]').setValue()
      await submit('Asociar docente')
    }
    await pick()
    expect(server.bodies('POST /api/professor_subjects')).toEqual([{ professor: '/api/professors/p2', subject: '/api/subjects/s1' }])
    expect(field(page(), 'Docente que la da').element.value).toBe('')
    await pick()
    expect(pageText()).toContain('Ya existe uno igual.')
  })
  it('cambiar de grado vacía la asignatura', async () => {
    await open()
    await fill(page(), 'Grado', '')
    expect(names()).toEqual([])
  })
})

describe('etiquetas', () => {
  it('se añaden, y una repetida lo dice', async () => {
    server.sequence('POST /api/review_tags', reply(reviewTag({ name: 'Exigente' }), 201), taken)
    await setup('etiquetas')
    await submit('Añadir etiqueta')
    expect(pageText()).toContain('Escribe el nombre.')
    for (const text of ['Etiqueta añadida: Exigente.', 'Ya existe uno igual.']) {
      await fill(page(), 'Etiqueta nueva', ' Exigente ')
      await submit('Añadir etiqueta')
      expect(pageText()).toContain(text)
    }
    expect(server.bodies('POST /api/review_tags')[0]).toEqual({ name: 'Exigente' })
  })
  it.each([['Retirar', true, 'deja de ofrecerse'], ['Volver a ofrecer', false, 'vuelve a ofrecerse']])('%s cambia solo el estado', async (name, active, text) => {
    server.on('GET /api/review_tags', reply(collection([reviewTag({ active })]))).on('PUT /api/review_tags/t1', reply({}))
    await setup('etiquetas')
    await submit(name)
    expect(server.bodies('PUT /api/review_tags/t1')).toEqual([{ name: 'Clases amenas', active: !active }])
    expect(outcome()).toContain(text)
  })
  it('renombrar una retirada no la vuelve a ofrecer', async () => {
    server.on('GET /api/review_tags', reply(collection([reviewTag({ active: false })]))).on('PUT /api/review_tags/t1', reply({}))
    await setup('etiquetas')
    await click(page(), 'Editar')
    await fill(page(), 'Nombre de la etiqueta', 'Amenas')
    await submit('Guardar')
    expect(server.bodies('PUT /api/review_tags/t1')).toEqual([{ name: 'Amenas', active: false }])
    expect(button(page(), 'Editar').attributes('aria-label')).toBe('Editar: Clases amenas')
  })
  it('una en uso no se borra: propone retirarla', async () => {
    server.on('DELETE /api/review_tags/t1', inUse)
    await setup('etiquetas')
    expect(await confirmed(page(), 'Borrar')).toContain('no se borrará: retírala')
    expect(dialog().find('[role=alert]').text()).toContain('No se puede borrar')
  })
  it('ninguna lo dice', async () => {
    server.on('GET /api/review_tags', reply(collection([])))
    await setup('etiquetas')
    expect(pageText()).toContain('No hay ninguna etiqueta.')
  })
})
