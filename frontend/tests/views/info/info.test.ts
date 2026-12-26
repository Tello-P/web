import { afterEach, describe, expect, it } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { legal } from '../../../src/config/legal'
import CalculationView from '../../../src/views/info/CalculationView.vue'
import ConfirmRequestView from '../../../src/views/info/ConfirmRequestView.vue'
import ContactView from '../../../src/views/info/ContactView.vue'
import LegalNoticeView from '../../../src/views/info/LegalNoticeView.vue'
import ModerationView from '../../../src/views/info/ModerationView.vue'
import PrivacyView from '../../../src/views/info/PrivacyView.vue'
import RulesView from '../../../src/views/info/RulesView.vue'
import TeachersView from '../../../src/views/info/TeachersView.vue'
import YourDataView from '../../../src/views/info/YourDataView.vue'
import { networkError, reply } from '../../support/server'
import { server } from '../../support/context'
import { professor } from '../../support/fixtures'
import { click, fill, mountView, page, pageText } from '../../support/mount'

const original = { ...legal }
afterEach(() => { Object.assign(legal, original) })

describe('páginas', () => {
  it.each([
    [CalculationView, 'Cómo calculamos la nota', false], [ModerationView, 'Cómo moderamos', false], [ContactView, 'Contacto', false],
    [RulesView, 'Normas', true], [PrivacyView, 'Privacidad', true], [LegalNoticeView, 'Aviso legal', true],
  ])('%#: un título y, si es legal, aviso de borrador', async (view, title, draft) => {
    await mountView(view)
    expect(page().findAll('h1').map((h) => h.text())).toEqual([title])
    expect(pageText().includes('Es un borrador')).toBe(draft)
  })

  it('lo que falta se marca como pendiente, no se inventa', async () => {
    await mountView(LegalNoticeView)
    expect(page().findAll('mark').map((m) => m.text())).toEqual([
      'Pendiente: nombre o razón social', 'Pendiente: NIF', 'Pendiente: domicilio', 'Pendiente: correo de contacto', 'Pendiente: ley aplicable y tribunales',
    ])
  })

  it('al completarlo y validarlo desaparecen las marcas', async () => {
    Object.assign(legal, { contactEmail: 'hola@docentrate.test', validated: true })
    await mountView(ContactView)
    expect(page().find('a[href="mailto:hola@docentrate.test"]').exists()).toBe(true)
    expect(page().find('mark').exists()).toBe(false)
    await mountView(RulesView)
    expect(pageText()).not.toContain('Es un borrador')
  })
})

describe('para docentes', () => {
  const POST = 'POST /api/data_requests'
  const send = () => page().find('form').trigger('submit').then(flushPromises)
  const person = async () => { await fill(page(), 'Nombre y apellidos', 'Marta Ruiz'); await fill(page(), 'Correo', 'marta@udp.test') }

  it('desde la ficha ya sabe de quién se habla, y se puede desligar', async () => {
    server.on('GET /api/professors/p1', reply(professor())).on(POST, reply({}, 201))
    await mountView(TeachersView, { path: '/para-docentes?docente=p1' })
    expect(pageText()).toContain('Sobre la ficha de Marta Ruiz.')
    await page().find('input[value=oposicion]').setValue()
    expect(pageText()).toContain('la ficha y sus reseñas dejan de ser públicas')
    await person()
    await send()
    expect(server.bodies(POST)).toEqual([{ subject: 'professor', type: 'oposicion', requesterName: 'Marta Ruiz', requesterEmail: 'marta@udp.test', message: '', honeypot: '', professor: '/api/professors/p1' }])
    expect(document.activeElement?.textContent).toBe('Confirma tu correo')
  })

  it('«no es esta» quita la ficha', async () => {
    server.on('GET /api/professors/p1', reply(professor()))
    await mountView(TeachersView, { path: '/para-docentes?docente=p1' })
    await click(page(), 'No es esta')
    expect(pageText()).not.toContain('Sobre la ficha')
  })

  it('sin ficha hay que buscarla o decir de quién se trata; la trampa viaja tal cual', async () => {
    server.on('GET /api/professors/p1', reply(null, 404)).on(POST, networkError())
    await mountView(TeachersView, { path: '/para-docentes?docente=p1' })
    await send()
    expect(pageText()).toContain('Busca tu nombre y elige tu ficha.')
    expect(pageText()).toContain('Elige qué necesitas.')
    await click(page(), 'No la encuentro')
    expect(pageText()).toContain('Dinos tu universidad')
    await fill(page(), 'Universidad y asignaturas que das', ' UDP, Cálculo ')
    await page().find('input[value=replica]').setValue()
    await person()
    await fill(page(), 'Mensaje', 'Quiero contestar')
    await page().find('input[name=website]').setValue('soy un bot')
    await send()
    expect(server.bodies(POST)).toEqual([expect.objectContaining({ subject: 'professor', type: 'replica', about: 'UDP, Cálculo', honeypot: 'soy un bot' })])
    expect(page().find('form [role=alert]').text()).toContain('Lo que has escrito sigue aquí.')
  })
})

describe('tus datos', () => {
  it('sin cuenta ni ficha: dice de qué nos conoce', async () => {
    server.on('POST /api/data_requests', reply({}, 201))
    await mountView(YourDataView)
    expect(page().find('input[value=replica]').exists()).toBe(false)
    await page().find('input[value=acceso]').setValue()
    await page().find('form').trigger('submit').then(flushPromises)
    expect(pageText()).toContain('Dinos de qué nos conoces')
    await fill(page(), '¿De qué nos conoces?', 'Denuncié una ficha')
    await fill(page(), 'Nombre y apellidos', 'Ana Ruiz')
    await fill(page(), 'Correo', 'ana@example.com')
    await page().find('form').trigger('submit').then(flushPromises)
    expect(server.bodies('POST /api/data_requests')).toEqual([{ subject: 'other', type: 'acceso', requesterName: 'Ana Ruiz', requesterEmail: 'ana@example.com', message: '', honeypot: '', about: 'Denuncié una ficha' }])
  })

  it.each([
    [reply(null, 204), 'Solicitud confirmada'], [reply({ detail: 'x' }, 400), 'El enlace no es válido'], [networkError(), 'No hemos podido comprobarlo'],
  ])('confirmar el correo %#', async (answer, title) => {
    server.on('POST /api/data_requests/confirm', answer)
    await mountView(ConfirmRequestView, { path: '/confirmar-solicitud?token=abc' })
    expect(server.bodies('POST /api/data_requests/confirm')).toEqual([{ token: 'abc' }])
    expect(page().find('h1').text()).toBe(title)
  })

  it('sin token no pregunta al servidor', async () => {
    await mountView(ConfirmRequestView, { path: '/confirmar-solicitud' })
    expect(page().find('h1').text()).toBe('El enlace no es válido')
  })
})
