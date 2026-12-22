import { test, expect } from '../support/fixtures'
import { ADMIN } from '../support/env'
import type { Campus, Named } from '../support/api'
import { reviewBody } from '../support/api'
import { action, choose, confirm, field, open, openAs, outcome, row } from '../support/ui'
import { letters, professorName } from '../support/unique'
import type { Locator, Page } from '@playwright/test'

const section = (page: Page, name: string) => openAs(page, ADMIN, `/admin/catalog?seccion=${name}`)
const save = (scope: Locator) => scope.getByRole('button', { name: 'Guardar', exact: true }).click()

async function remove(page: Page, item: Locator) {
  await action(item, 'Borrar').click()
  await page.getByRole('dialog').getByRole('button', { name: 'Borrar', exact: true }).click()
}

test.describe('Moderar docentes', () => {
  test('ocultar y restaurar una ficha desde su página', async ({ page, make }) => {
    const { professor } = await make.published()
    await openAs(page, ADMIN, `/admin/professors/${professor.id}`)
    await page.getByRole('button', { name: `Ocultar la ficha: ${professor.fullName}` }).click()
    await outcome(page, 'está oculta')
    expect((await make.anonymous.raw('GET', professor['@id'])).status()).toBe(404)
    expect(await make.reviewsOf(professor)).toEqual([])
    await page.getByRole('button', { name: `Restaurar la ficha: ${professor.fullName}` }).click()
    await outcome(page, 'vuelve a ser pública')
    expect((await make.summary(professor)).overall).toMatchObject({ reviewCount: 5 })
  })

  test('rechazar una ficha publicada es definitivo', async ({ page, make }) => {
    const { professor } = await make.course()
    await openAs(page, ADMIN, `/admin/professors/${professor.id}`)
    await page.getByRole('button', { name: `Rechazar: ${professor.fullName}` }).click()
    await expect(page.getByRole('dialog')).toContainText('No se puede deshacer')
    await confirm(page, 'Rechazar')
    await outcome(page, `Rechazado: ${professor.fullName}`)
    await expect(page.getByRole('button', { name: /^(Aprobar|Restaurar)/ })).toHaveCount(0)
  })

  test('confirmar uno denunciado cierra sus denuncias y lo saca de la cola', async ({ page, make }) => {
    const professor = await make.professor()
    await make.report({ professor: professor['@id'] })
    await openAs(page, ADMIN, '/admin/moderation')
    const item = row(page, `Docente: ${professor.fullName}`)
    await action(item, 'Dejar como está').click()
    await outcome(page, 'sus denuncias quedan desestimadas')
    await expect(item).toHaveCount(0)
    expect(await make.queued(professor.id)).toBeUndefined()
    expect(await make.summary(professor)).toMatchObject({ reported: false })
  })

  test('ocultar y restaurar una reseña desde la página del docente', async ({ page, make }) => {
    const { professor, subject } = await make.published()
    await openAs(page, ADMIN, `/admin/professors/${professor.id}`)
    const item = row(page, new RegExp(`^Reseña de ${subject.name}, publicada`)).first()
    await action(item, 'Ocultar').click()
    await outcome(page, 'Reseña oculta')
    expect((await make.summary(professor)).subjects[0]).toMatchObject({ reviewCount: 4, published: false })
    await choose(field(page, 'Mostrar'), 'Ocultas')
    await action(row(page, new RegExp(`^Reseña de ${subject.name}, oculta`)), 'Restaurar').click()
    await outcome(page, 'Reseña restaurada')
    expect((await make.summary(professor)).subjects[0]).toMatchObject({ reviewCount: 5, published: true })
    expect((await make.getProfessor(professor.id)).rating).toMatchObject({ average: 8, reviewCount: 5 })
  })

  test('retirar un vínculo quita la asignatura de la ficha y se puede volver a aprobar', async ({ page, make }) => {
    const { professor, subject } = await make.published()
    await openAs(page, ADMIN, `/admin/professors/${professor.id}`)
    const about = `${professor.fullName} en ${subject.name}`
    await page.getByRole('button', { name: `Retirar: ${about}` }).click()
    await confirm(page, 'Retirar')
    await outcome(page, 'Retirado:')
    expect((await make.summary(professor)).subjects).toEqual([])
    await page.getByRole('button', { name: `Aprobar: ${about}` }).click()
    await outcome(page, 'Ya es público.')
    expect((await make.summary(professor)).subjects[0].reviewCount).toBe(5)
  })

  test('diez reseñas en un día avisan de un pico sin ocultar nada', async ({ page, make }) => {
    test.slow()
    const { professor, link } = await make.course()
    await make.fill(link, [5, 5, 5, 5, 5])
    const more = await Promise.all(Array.from({ length: 5 }, () => make.student()))
    for (const student of more) await make.review(student, link)
    await openAs(page, ADMIN, '/admin/moderation')
    const item = row(page, new RegExp(`^Pico de reseñas: .*${professor.fullName}`))
    await item.getByRole('link', { name: 'Ver sus reseñas' }).click()
    await expect(page).toHaveURL(`/admin/professors/${professor.id}#resenas`)
    expect((await make.summary(professor)).subjects[0]).toMatchObject({ reviewCount: 10, reported: false })
  })
})

test.describe('Personas', () => {
  test('suspender una cuenta retira sus reseñas y le cierra la puerta; reactivarla lo devuelve', async ({
    page,
    otherPage,
    make,
    guard,
  }) => {
    guard.allow(/401.*\/login/)
    const { professor, link } = await make.course()
    await make.fill(link, [8, 8, 8, 8])
    const author = await make.student()
    await make.review(author, link)

    await openAs(page, ADMIN, `/admin/people?cuenta=${author.id}`)
    const item = row(page, `Cuenta ${author.id}`)
    await expect(item).toContainText(/1\s+reseña/)
    await expect(page.getByRole('main')).not.toContainText(author.email)
    await action(item, 'Suspender la cuenta').click()
    await confirm(page, 'Suspender la cuenta')
    await outcome(page, 'Cuenta suspendida.')
    await expect(item).toContainText('Suspendida.')
    expect((await make.summary(professor)).subjects[0]).toMatchObject({ reviewCount: 4, published: false })
    expect(await make.reviewsOf(professor)).toEqual([])

    await open(otherPage, '/login')
    await field(otherPage, 'Correo de la universidad').fill(author.email)
    await field(otherPage, 'Contraseña').fill(author.password)
    await otherPage.getByRole('main').getByRole('button', { name: 'Entrar' }).click()
    await expect(otherPage.getByRole('alert')).toContainText(/suspendida/i)

    await action(item, 'Reactivar la cuenta').click()
    await outcome(page, 'Cuenta reactivada.')
    expect((await make.summary(professor)).subjects[0]).toMatchObject({ reviewCount: 5, published: true })
    expect((await make.getProfessor(professor.id)).rating).toMatchObject({ average: 8, reviewCount: 5 })
  })

  test('restaurar una reseña de una cuenta suspendida no la devuelve a la nota', async ({ make }) => {
    const { professor, link } = await make.course()
    const author = await make.student()
    const review = await make.review(author, link)
    await make.moderate('reviews', review.id, 'hide')
    await make.admin.json('POST', `/api/users/${author.id}/ban`, { action: 'ban' })
    await make.moderate('reviews', review.id, 'restore')
    expect((await make.summary(professor)).subjects[0].reviewCount).toBe(0)
    await make.admin.json('POST', `/api/users/${author.id}/ban`, { action: 'unban' })
    expect((await make.summary(professor)).subjects[0].reviewCount).toBe(1)
  })

  test('la suspensión corta también la sesión abierta', async ({ make }) => {
    const { link } = await make.course()
    const user = await make.student()
    await make.admin.json('POST', `/api/users/${user.id}/ban`, { action: 'ban' })
    // `raw` volvería a entrar con un 401: por eso se usa el token ya emitido.
    const res = await user.api.withoutRetry('POST', '/api/reviews', reviewBody(link))
    expect(res.status()).toBe(401)
  })

  test('nadie suspende a un administrador, tampoco a sí mismo', async ({ page, make }) => {
    const me = await make.admin.json<{ id: string }>('GET', '/api/me')
    await openAs(page, ADMIN, `/admin/people?cuenta=${me.id}`)
    await expect(row(page, `Cuenta ${me.id}`)).toContainText('Es tu cuenta')
    await expect(page.getByRole('button', { name: /Suspender/ })).toHaveCount(0)
    const res = await make.admin.raw('POST', `/api/users/${me.id}/ban`, { action: 'ban' })
    expect(res.status()).toBeGreaterThanOrEqual(400)
  })
})

test.describe('Catálogo', () => {
  test('universidad y sus dominios: deciden quién puede registrarse', async ({ page, make }) => {
    const word = letters(9)
    const name = `Universidad ${word}`
    const register = async (domain: string) =>
      (
        await make.anonymous.raw('POST', '/register', { email: `x@${domain}`, plainPassword: 'clave-larga-e2e-1' })
      ).status()
    await section(page, 'universidades')
    await page.getByText('Añadir una universidad').click()
    await field(page, 'Nombre').fill(name)
    await field(page, 'Siglas').fill(word)
    await page.getByRole('button', { name: 'Añadir universidad' }).click()
    await outcome(page, `Añadida: ${name}`)
    const item = row(page, `${name} (${word})`)
    await expect(item).toContainText(`Sin dominios: nadie de ${word} puede registrarse.`)

    await field(page, 'Dominio nuevo', item).fill('alumnos@mal')
    await item.getByRole('button', { name: 'Añadir dominio' }).click()
    await expect(item).toContainText('Escribe solo el dominio, sin arroba')
    await field(page, 'Dominio nuevo', item).fill(`${word}.test`)
    await item.getByRole('button', { name: 'Añadir dominio' }).click()
    await outcome(page, `Dominio añadido: ${word}.test`)
    // Sin abrir el correo no queda ninguna cuenta activa.
    expect(await register(`${word}.test`)).toBe(201)

    const domain = item.getByRole('listitem').filter({ hasText: `${word}.test` })
    await action(domain, 'Editar').click()
    await choose(field(page, 'De quién es', domain), 'Personal')
    await save(domain)
    await outcome(page, `Guardado: ${word}.test`)
    expect(await register(`${word}.test`)).toBe(422)
    await remove(page, domain)
    await outcome(page, `Borrado: ${word}.test`)

    await item.getByRole('button', { name: `Editar: ${name}` }).click()
    await field(page, 'Nombre', item).fill(`${name} bis`)
    await save(item)
    await expect(row(page, `${name} bis (${word})`)).toBeVisible()
    const all = () => make.anonymous.list<Campus['university']>('/api/universities')
    expect((await all()).map((u) => u.name)).toContain(`${name} bis`)
  })

  test('los dominios no son públicos', async ({ make, seed }) => {
    expect((await make.anonymous.raw('GET', '/api/university_domains')).status()).toBe(401)
    expect((await seed.reader.api.raw('GET', '/api/university_domains')).status()).toBe(403)
    const { domain } = await make.campus()
    expect(await (await make.anonymous.raw('GET', seed.course.university['@id'])).text()).not.toContain(domain)
  })

  test('grado y asignatura: crear, corregir y borrar', async ({ page, make }) => {
    const { university } = await make.campus()
    const [degree, subject] = [`Grado en ${letters(10)}`, `Asignatura ${letters(10)}`]
    await section(page, 'grados')
    await choose(field(page, 'Universidad'), university.name)
    await field(page, 'Grado nuevo').fill(degree)
    await page.getByRole('button', { name: 'Añadir grado' }).click()
    await outcome(page, `Añadido y publicado: ${degree}`)
    await action(row(page, degree), 'Corregir datos').click()
    await field(page, 'Nombre', row(page, degree)).fill(`${degree} bis`)
    await save(row(page, degree))
    await expect(row(page, `${degree} bis`)).toBeVisible()

    await page
      .getByRole('navigation', { name: 'Secciones del catálogo' })
      .getByRole('link', { name: 'Asignaturas' })
      .click()
    await choose(field(page, 'Grado'), `${degree} bis`)
    await field(page, 'Asignatura nueva').fill(subject)
    await field(page, 'Curso').fill('9')
    await page.getByRole('button', { name: 'Añadir asignatura' }).click()
    await expect(page.getByText('Escribe un curso del 1 al 6.')).toBeVisible()
    await field(page, 'Curso').fill('3')
    await page.getByRole('button', { name: 'Añadir asignatura' }).click()
    await expect(row(page, subject)).toContainText('Curso 3')
    await remove(page, row(page, subject))
    await outcome(page, `Borrado: ${subject}`)
    await expect(page.getByText('Este grado no tiene asignaturas.')).toBeVisible()

    await page.getByRole('navigation', { name: 'Secciones del catálogo' }).getByRole('link', { name: 'Grados' }).click()
    await remove(page, row(page, `${degree} bis`))
    await outcome(page, `Borrado: ${degree} bis`)
    const left = await make.admin.list<Named>(`/api/degrees?university=${university.id}`)
    expect(left.map((d) => d.name)).not.toContain(`${degree} bis`)
  })

  test('no se borra algo de lo que cuelga otra cosa', async ({ page, make, guard }) => {
    guard.allow(/409.*\/api\/degrees\//)
    const { university, degree } = await make.course()
    await section(page, 'grados')
    await choose(field(page, 'Universidad'), university.name)
    await remove(page, row(page, degree.name))
    await expect(page.getByRole('dialog').getByRole('alert')).toBeVisible()
    await page.getByRole('dialog').getByRole('button', { name: 'Cancelar' }).click()
    await expect(row(page, degree.name)).toBeVisible()
    expect((await make.anonymous.raw('GET', degree['@id'])).status()).toBe(200)
  })

  test('docente: crear, corregir el nombre, asociar y borrar', async ({ page, make, guard }) => {
    guard.allow(/409.*\/api\/professors\//)
    const { university, degree, subject } = await make.course()
    const name = professorName()
    await section(page, 'docentes')
    await page.getByText('Añadir un docente', { exact: true }).click()
    await field(page, 'Nombre y apellidos').fill(name)
    await page.getByRole('button', { name: 'Añadir docente' }).click()
    await outcome(page, `Añadido y publicado: ${name}`)
    await action(row(page, name), 'Corregir datos').click()
    await field(page, 'Nombre y apellidos', row(page, name)).fill(`${name} Bis`)
    await save(row(page, name))
    await outcome(page, `Guardado: ${name} Bis`)

    await section(page, 'vinculos')
    await choose(field(page, 'Universidad'), university.name)
    await choose(field(page, 'Grado'), degree.name)
    await choose(field(page, 'Asignatura'), subject.name)
    await field(page, 'Docente que la da').fill(`${name} Bis`)
    await page.getByRole('radio', { name: `${name} Bis` }).check()
    await page.getByRole('button', { name: 'Asociar docente' }).click()
    await outcome(page, 'Docente asociado a la asignatura.')
    await expect(row(page, `${name} Bis`)).toBeVisible()

    // Con asignaturas ya no se borra: se oculta.
    await section(page, 'docentes')
    await field(page, 'Buscar por nombre').fill(`${name} Bis`)
    await remove(page, row(page, `${name} Bis`))
    await expect(page.getByRole('dialog').getByRole('alert')).toBeVisible()
  })

  test('etiquetas: una en uso no se borra; retirada no se ofrece y sigue en su reseña', async ({
    page,
    make,
    guard,
  }) => {
    guard.allow(/409.*\/api\/review_tags/)
    const name = `Etiqueta ${letters(10)}`
    await section(page, 'etiquetas')
    await field(page, 'Etiqueta nueva').fill(name)
    await page.getByRole('button', { name: 'Añadir etiqueta' }).click()
    await outcome(page, `Etiqueta añadida: ${name}`)
    const tag = (await make.anonymous.list<Named>('/api/review_tags')).find((t) => t.name === name)!
    const { professor, link } = await make.course()
    const [review] = await make.fill(link, [8, 8, 8, 8, 8], { tags: [tag['@id']] })
    const [author] = await make.reviewers()

    await remove(page, row(page, name))
    await expect(page.getByRole('dialog').getByRole('alert')).toBeVisible()
    await page.getByRole('dialog').getByRole('button', { name: 'Cancelar' }).click()
    await action(row(page, name), 'Retirar').click()
    await outcome(page, 'deja de ofrecerse')

    const offered = await make.anonymous.list<Named>('/api/review_tags')
    expect(offered.map((t) => t.id)).not.toContain(tag.id)
    expect((await make.reviewsOf(professor))[0].tags.map((t) => t.name)).toEqual([name])
    // Quien la llevaba puede conservarla al editar; nadie más puede añadirla.
    const body = reviewBody(link, { tags: [tag['@id']] })
    await author.api.json('PUT', `/api/reviews/${review.id}`, body)
    const other = await make.student()
    expect((await other.api.raw('POST', '/api/reviews', body)).status()).toBe(422)
  })

  test('etiquetas: crear, renombrar y borrar una sin usar; sin repetir nombre', async ({ page, guard }) => {
    guard.allow(/4(09|22).*\/api\/review_tags/)
    const name = `Etiqueta ${letters(10)}`
    await section(page, 'etiquetas')
    const add = async () => {
      await field(page, 'Etiqueta nueva').fill(name)
      await page.getByRole('button', { name: 'Añadir etiqueta' }).click()
    }
    await add()
    await expect(row(page, name)).toBeVisible()
    await add()
    await expect(page.getByRole('main').getByRole('alert')).toBeVisible()
    await action(row(page, name), 'Editar').click()
    await field(page, 'Nombre de la etiqueta').fill(`${name} bis`)
    await save(row(page, name))
    await remove(page, row(page, `${name} bis`))
    await outcome(page, `Borrado: ${name} bis`)
    await expect(row(page, `${name} bis`)).toHaveCount(0)
  })
})
