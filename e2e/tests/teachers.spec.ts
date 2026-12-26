import { test, expect } from '../support/fixtures'
import { ADMIN } from '../support/env'
import type { Factory, Professor } from '../support/api'
import { reviewBody } from '../support/api'
import { waitForLink, waitForMail } from '../support/mailpit'
import { action, confirm, during, field, open, openAs, outcome, pick, row } from '../support/ui'
import { letters, uid } from '../support/unique'
import type { APIRequestContext, Page } from '@playwright/test'

/** Solicitud desde la propia ficha, como la haría el docente. */
async function ask(page: Page, request: APIRequestContext, professor: Professor, need: string, message = '') {
  const name = `Titular ${letters(10)}`
  const email = `docente-${uid()}@correo.test`
  await open(page, `/professors/${professor.id}`)
  await page.getByRole('link', { name: 'Responde o corrige tu ficha' }).click()
  await expect(page.getByText(`Sobre la ficha de ${professor.fullName}`)).toBeVisible()
  await pick(page, '¿Qué necesitas?', need)
  await field(page, 'Nombre y apellidos').fill(name)
  await field(page, 'Correo').fill(email)
  if (message) await field(page, 'Mensaje').fill(message)
  const res = await during(page, 'POST', /\/api\/data_requests$/, () =>
    page.getByRole('button', { name: 'Enviar solicitud' }).click(),
  )
  expect(res.status()).toBe(201)
  await expect(page.getByRole('heading', { name: 'Confirma tu correo' })).toBeVisible()
  await expect(page.getByRole('main')).toContainText(email)
  await open(page, await waitForLink(request, email, 'confirmar-solicitud'))
  await expect(page.getByRole('heading', { name: 'Solicitud confirmada' })).toBeVisible()
  return { name, email }
}

/** De la llegada a la identidad acreditada, en el panel. */
async function verify(page: Page, name: string) {
  await openAs(page, ADMIN, '/admin/data-requests')
  const item = row(page, new RegExp(`, ${name}$`))
  await action(item, 'Pasar a revisión').click()
  await expect(item).toContainText('Antes de resolverla tienes que verificar su identidad.')
  await action(item, 'Verificar identidad').click()
  await confirm(page, 'Verificar identidad')
  await expect(item).toContainText('Identidad verificada el')
  return item
}

/** Lo que ve cualquiera al abrir la ficha: tiene que ser igual sea cual sea el motivo. */
async function gone(page: Page, make: Factory, professor: Professor) {
  await open(page, `/professors/${professor.id}`)
  await expect(page.getByRole('heading', { level: 1, name: 'Docente no disponible' })).toBeVisible()
  await expect(page).toHaveTitle(/^Docente no disponible/)
  const res = await make.anonymous.raw('GET', `/api/professors/${professor.id}`)
  expect(res.status()).toBe(404)
  expect((await make.anonymous.raw('GET', `/api/professors/${professor.id}/summary`)).status()).toBe(404)
  expect(await make.anonymous.list(`/api/professors/search?name=${encodeURIComponent(professor.fullName)}`)).toEqual([])
  return `${(await res.text()).replaceAll(professor.id, '{id}')}\n${await page.getByRole('main').innerText()}`
}

test('responder: lo pide el docente, lo publica el admin y sale junto a la asignatura', async ({
  page,
  otherPage,
  make,
  request,
}) => {
  test.slow()
  const { professor, subject } = await make.course()
  const wanted = `Lo que quiero decir ${uid()}`
  const { name, email } = await ask(page, request, professor, 'Responder', wanted)
  expect(await waitForMail(request, email, 'Confirma tu solicitud')).toContain('No publicaremos nada')

  const item = await verify(otherPage, name)
  await expect(item).toContainText(wanted)
  await item.getByRole('link', { name: professor.fullName }).click()
  await otherPage.getByRole('button', { name: `Escribir la respuesta: ${subject.name}` }).click()
  const text = field(otherPage, `Respuesta en ${subject.name}`)
  const publish = otherPage.getByRole('button', { name: `Publicar la respuesta: ${subject.name}` })
  await text.fill('Hola <script>alert(1)</script>')
  await publish.click()
  await expect(otherPage.getByText('Es texto plano: quita las etiquetas HTML.')).toBeVisible()
  await text.fill('Este curso cambio las prácticas.\nGracias.')
  // Pedirla no publica nada.
  expect((await make.summary(professor)).subjects[0].reply).toBeNull()
  await publish.click()
  await confirm(otherPage, 'Publicar la respuesta')
  await outcome(otherPage, `Respuesta publicada en ${subject.name}.`)

  // Se ve aunque la asignatura no tenga reseñas.
  await open(page, `/professors/${professor.id}`)
  const reply = page.getByRole('region', { name: `Respuesta de ${professor.fullName}` })
  await expect(reply).toContainText('Identidad comprobada')
  await expect(reply).toContainText('Este curso cambio las prácticas.')
  await expect(page.getByText(wanted)).toHaveCount(0)

  // Se puede cambiar y retirar.
  await otherPage.getByRole('button', { name: `Cambiar la respuesta: ${subject.name}` }).click()
  await text.fill('Versión corregida.')
  await publish.click()
  await confirm(otherPage, 'Publicar la respuesta')
  await expect(otherPage.getByRole('button', { name: `Borrar la respuesta: ${subject.name}` })).toBeVisible()
  await page.reload()
  await expect(reply).toContainText('Versión corregida.')
  await otherPage.getByRole('button', { name: `Borrar la respuesta: ${subject.name}` }).click()
  await confirm(otherPage, 'Borrar la respuesta')
  await outcome(otherPage, 'Respuesta borrada')
  await page.reload()
  await expect(page.getByRole('heading', { name: 'Aún no hay reseñas' })).toBeVisible()
  await expect(reply).toHaveCount(0)
})

test('oposición y supresión acaban en la misma página, igual que un docente oculto', async ({
  page,
  otherPage,
  make,
  request,
  guard,
}) => {
  test.slow()
  guard.allow(/404/)
  const [opposed, erased, hidden] = [await make.published(), await make.published(), await make.published()]

  const first = await ask(page, request, opposed.professor, 'Oponerme a aparecer')
  const opposition = await verify(otherPage, first.name)
  await action(opposition, 'Retirar y resolver').click()
  await confirm(otherPage, 'Retirar y resolver')
  await outcome(otherPage, 'la ficha ya no es pública')
  await waitForMail(request, first.email, 'Hemos resuelto tu solicitud')

  const second = await ask(page, request, erased.professor, 'Borrar mis datos')
  const suppression = await verify(otherPage, second.name)
  await action(suppression, 'Suprimir y resolver').click()
  await confirm(otherPage, 'Suprimir y resolver')
  await outcome(otherPage, 'la ficha y sus reseñas están borradas')
  await waitForMail(request, second.email, 'Hemos resuelto tu solicitud')
  // De la solicitud no quedan ni el nombre ni el correo.
  await expect(otherPage.getByRole('main')).not.toContainText(second.name)
  await expect(otherPage.getByRole('main')).not.toContainText(second.email)

  await make.moderate('professors', hidden.professor.id, 'hide')
  const seen = new Set<string>()
  for (const { professor } of [opposed, erased, hidden]) seen.add(await gone(page, make, professor))
  expect([...seen]).toHaveLength(1)

  // El admin tampoco encuentra ya el nombre suprimido, y nadie puede volver a proponerlo.
  expect((await make.getProfessor(erased.professor.id)).fullName).toBe('Datos suprimidos por solicitud RGPD')
  const student = await make.student()
  const again = await student.api.raw('POST', '/api/professors', { fullName: erased.professor.fullName.toUpperCase() })
  expect(again.status()).toBe(409)
  expect(await again.text()).not.toMatch(/supre|RGPD/i)

  // Ninguno admite reseñas nuevas, y la oposición no se puede deshacer.
  for (const { link } of [opposed, erased]) {
    expect((await student.api.raw('POST', '/api/reviews', reviewBody(link))).status()).toBeGreaterThanOrEqual(400)
  }
  const restore = { action: 'restore' }
  const res = await make.admin.raw('POST', `/api/professors/${opposed.professor.id}/moderate`, restore)
  expect(res.status()).toBe(409)
})

test('una supresión sin ficha exige elegirla antes', async ({ page, make }) => {
  const { professor } = await make.course()
  const { requesterName } = await make.dataRequest('supresion', null)
  const item = await verify(page, requesterName)
  await expect(item).toContainText('Elige antes la ficha que hay que retirar.')
  await expect(action(item, 'Suprimir y resolver')).toHaveCount(0)
  await field(page, 'Buscar la ficha del docente', item).fill(professor.fullName)
  await item.getByRole('radio', { name: professor.fullName }).check()
  await action(item, 'Suprimir y resolver').click()
  await confirm(page, 'Suprimir y resolver')
  await outcome(page, 'Solicitud resuelta')
  expect((await make.anonymous.raw('GET', professor['@id'])).status()).toBe(404)
})

test('rechazar una solicitud avisa a quien la presentó y es definitivo', async ({ page, make, request }) => {
  const { professor } = await make.course()
  const { id, requesterName, requesterEmail } = await make.dataRequest('acceso', professor)
  await openAs(page, ADMIN, '/admin/data-requests')
  const item = row(page, new RegExp(`, ${requesterName}$`))
  await expect(item).toContainText('Sin empezar')
  await action(item, 'Rechazar').click()
  await confirm(page, 'Rechazar')
  await outcome(page, `Solicitud de ${requesterName} rechazada.`)
  await expect(item).toContainText('Rechazada')
  await expect(item.getByRole('button')).toHaveCount(0)
  await waitForMail(request, requesterEmail, 'Sobre tu solicitud en DocentRate')
  const res = await make.admin.raw('POST', `/api/data_requests/${id}/resolve`, { action: 'move_to_in_review' })
  expect(res.status()).toBe(409)
  expect((await make.anonymous.raw('GET', professor['@id'])).status()).toBe(200)
})

test('se puede devolver a sin empezar', async ({ page, make }) => {
  const { requesterName } = await make.dataRequest('rectificacion', await make.professor())
  await openAs(page, ADMIN, '/admin/data-requests')
  const item = row(page, new RegExp(`, ${requesterName}$`))
  await action(item, 'Pasar a revisión').click()
  await action(item, 'Devolver a sin empezar').click()
  await expect(item).toContainText('Sin empezar')
})

test('la API no resuelve sin acreditar la identidad', async ({ make }) => {
  const professor = await make.professor()
  const { id } = await make.dataRequest('supresion', professor)
  const act = async (action: string) =>
    (await make.admin.raw('POST', `/api/data_requests/${id}/resolve`, { action })).status()
  expect(await act('resolve')).toBe(409)
  expect(await act('verify_identity')).toBe(409)
  expect(await act('move_to_in_review')).toBe(200)
  expect(await act('resolve')).toBe(409)
  expect((await make.getProfessor(professor.id)).fullName).toBe(professor.fullName)
})

test('sin venir de una ficha, hay que buscarla o decir de quién se trata', async ({ page, make }) => {
  const { professor } = await make.course()
  await open(page, '/para-docentes')
  await pick(page, '¿Qué necesitas?', 'Borrar mis datos')
  await field(page, 'Correo').fill('sin-arroba')
  const submit = page.getByRole('button', { name: 'Enviar solicitud' })
  await submit.click()
  await expect(page.getByText('Busca tu nombre y elige tu ficha.')).toBeVisible()
  await expect(page.getByText('Escribe tu nombre y apellidos.')).toBeVisible()
  await expect(page.getByText('Escribe un correo en el que podamos contestarte.')).toBeVisible()
  await field(page, 'Busca tu ficha por tu nombre').fill(professor.fullName)
  await page.getByRole('radio', { name: professor.fullName }).check()
  await expect(page.getByText('Busca tu nombre y elige tu ficha.')).toHaveCount(0)
  await page.getByRole('button', { name: 'No la encuentro' }).click()
  await expect(page.getByText('Dinos tu universidad y qué asignaturas das.')).toBeVisible()
})

test('sin confirmar el correo, el admin no puede dar por buena la identidad', async ({ page, otherPage, make }) => {
  const name = `Titular ${letters(10)}`
  await open(page, '/tus-datos')
  await field(page, '¿De qué nos conoces?').fill('Denuncié una ficha con este correo')
  await pick(page, '¿Qué necesitas?', 'Saber qué datos hay')
  await field(page, 'Nombre y apellidos').fill(name)
  await field(page, 'Correo').fill(`${uid()}@correo.test`)
  await page.getByRole('button', { name: 'Enviar solicitud' }).click()
  await expect(page.getByRole('heading', { name: 'Confirma tu correo' })).toBeVisible()

  await openAs(otherPage, ADMIN, '/admin/data-requests')
  const item = row(otherPage, new RegExp(`, ${name}$`))
  await expect(item).toContainText('Correo sin confirmar.')
  await expect(item).toContainText('Denuncié una ficha con este correo')
  await action(item, 'Pasar a revisión').click()
  await expect(item).toContainText('Falta que abra el enlace')
  await expect(action(item, 'Verificar identidad')).toHaveCount(0)
  expect(await make.admin.list('/api/data_requests')).not.toHaveLength(0)
})

test('se puede soltar la ficha si no era esa', async ({ page, seed }) => {
  await open(page, `/para-docentes?docente=${seed.course.professor.id}`)
  await page.getByRole('button', { name: 'No es esta' }).click()
  await expect(page.getByText('Sobre la ficha de')).toHaveCount(0)
})

test('la respuesta pública no revela si la ficha existe, y la trampa para bots no guarda nada', async ({ make }) => {
  const professor = await make.professor((await make.student()).api)
  const post = (body: object) =>
    make.anonymous.json<Record<string, unknown>>('POST', '/api/data_requests', {
      subject: 'professor',
      about: 'Universidad de Pruebas',
      type: 'acceso',
      requesterName: 'Nadie',
      requesterEmail: `${uid()}@correo.test`,
      honeypot: '',
      ...body,
    })
  const [real, invented] = [
    await post({ professor: professor['@id'] }),
    await post({ professor: '/api/professors/00000000-0000-7000-8000-000000000000' }),
  ]
  expect(Object.keys(real)).toEqual(Object.keys(invented))
  const bot = await post({ honeypot: 'relleno' })
  expect((await make.admin.raw('GET', `/api/data_requests/${String(bot.id)}`)).status()).toBe(404)
})
