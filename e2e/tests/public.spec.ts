import { test, expect } from '../support/fixtures'
import { choose, during, field, open } from '../support/ui'
import { letters, professorName } from '../support/unique'

const SEARCH = 'Nombre del profesor…'

test.describe('Búsqueda', () => {
  test('encuentra por nombre completo y abre la ficha', async ({ page, make }) => {
    const { professor, subject } = await make.course()
    await open(page, '/')
    await page.getByPlaceholder(SEARCH).fill(professor.fullName)
    const result = page.getByRole('link', { name: professor.fullName })
    await expect(result).toContainText(subject.name)
    await result.click()
    await expect(page).toHaveURL(new RegExp(`/professors/${professor.id}$`))
    await expect(page.getByRole('heading', { level: 1, name: professor.fullName })).toBeVisible()
  })

  test('ignora acentos y mayúsculas', async ({ page, make }) => {
    const word = letters(10)
    const professor = await make.professor(make.admin, `Ángeles Muñoz-Güell ${word}`)
    await open(page, '/')
    await page.getByPlaceholder(SEARCH).fill(`ANGELES munoz-guell ${word.toUpperCase()}`)
    await expect(page.getByRole('link', { name: professor.fullName })).toBeVisible()
  })

  test('tolera una errata', async ({ page, make }) => {
    const professor = await make.professor(make.admin, professorName('Profe'))
    const surname = professor.fullName.split(' ')[1]
    // Una letra de menos en mitad de la palabra: ya no es subcadena.
    const typo = surname.slice(0, 6) + surname.slice(7)
    await open(page, '/')
    await page.getByPlaceholder(SEARCH).fill(typo)
    await expect(page.getByRole('link', { name: professor.fullName })).toBeVisible()
  })

  test('sin resultados invita a iniciar sesión y conserva el destino', async ({ page }) => {
    await open(page, '/')
    // Cifras: ningún nombre de profesor las contiene.
    await page.getByPlaceholder(SEARCH).fill('9876543210')
    await expect(page.getByText('No encontramos a')).toBeVisible()
    await page.getByRole('link', { name: 'Inicia sesión para añadirlo' }).click()
    await expect(page).toHaveURL(/\/login\?redirect=\/contribute$/)
  })

  test('no muestra profesores pendientes', async ({ page, make }) => {
    const student = await make.student()
    const pending = await make.professor(student.api)
    await open(page, '/')
    const res = await during(page, 'GET', /\/api\/professors\/search$/, () =>
      page.getByPlaceholder(SEARCH).fill(pending.fullName),
    )
    expect(res.ok()).toBe(true)
    await expect(page.getByText('Buscando…')).toHaveCount(0)
    await expect(page.getByRole('link', { name: pending.fullName })).toHaveCount(0)
  })

  test('la API pública de búsqueda no devuelve profesores pendientes', async ({ make }) => {
    const student = await make.student()
    const pending = await make.professor(student.api)
    const results = await make.anonymous.list<{ id: string }>(
      `/api/professors/search?name=${encodeURIComponent(pending.fullName)}`,
    )
    test.fail(true, 'BUG: ProfessorSearchProvider no filtra por estado; el nombre pendiente es público en la API')
    expect(results.map((r) => r.id)).not.toContain(pending.id)
  })
})

test.describe('Explorar', () => {
  test('cascada universidad → grado → asignatura → profesor', async ({ page, make }) => {
    const { university, degree, subject, professor } = await make.course()
    await open(page, '/browse')
    await expect(field(page, 'Grado')).toBeDisabled()
    await expect(field(page, 'Asignatura')).toBeDisabled()
    await choose(field(page, 'Universidad'), university.name)
    await choose(field(page, 'Grado'), degree.name)
    await choose(field(page, 'Asignatura'), subject.name)
    const card = page.getByRole('link', { name: professor.fullName })
    await expect(card).toContainText('0 reseñas')
    await card.click()
    await expect(page.getByRole('heading', { level: 1, name: professor.fullName })).toBeVisible()
  })

  test('avisa si el grado no tiene asignaturas o la asignatura no tiene profesores', async ({ page, make }) => {
    const { university, degree } = await make.degree()
    await open(page, '/browse')
    await choose(field(page, 'Universidad'), university.name)
    await choose(field(page, 'Grado'), degree.name)
    await expect(page.getByText('No hay asignaturas registradas para este grado.')).toBeVisible()

    const subject = await make.subject(degree)
    await page.reload()
    await choose(field(page, 'Universidad'), university.name)
    await choose(field(page, 'Grado'), degree.name)
    await choose(field(page, 'Asignatura'), subject.name)
    await expect(page.getByText('No hay profesores registrados para esta asignatura aún.')).toBeVisible()
  })

  test('un profesor pendiente no oculta a los publicados de su asignatura', async ({ page, make, guard }) => {
    guard.allow(/404.*\/api\/professors\//)
    const { university, degree, subject, professor } = await make.course()
    const student = await make.student()
    await make.link(await make.professor(student.api), subject, student.api)
    await open(page, '/browse')
    await choose(field(page, 'Universidad'), university.name)
    await choose(field(page, 'Grado'), degree.name)
    await choose(field(page, 'Asignatura'), subject.name)
    await expect(page.getByRole('link', { name: professor.fullName })).toBeVisible()
  })
})

test.describe('Ficha de profesor', () => {
  test('muestra media, reseñas y respuestas al visitante', async ({ page, seed }) => {
    await open(page, `/professors/${seed.course.professor.id}`)
    await expect(page.getByRole('heading', { level: 1, name: seed.course.professor.fullName })).toBeVisible()
    await expect(page.getByText('8.0', { exact: true })).toBeVisible()
    await expect(page.getByText('(1 reseñas)')).toBeVisible()
    await expect(page.getByText(seed.author.username)).toBeVisible()
    await expect(page.getByText('Los fallos restan (1/3)')).toBeVisible()
    await expect(page.getByText('Pasa lista (a veces)')).toBeVisible()
    await expect(page.getByText('Explica bien')).toBeVisible()
  })

  test('el visitante no puede escribir, votar ni denunciar', async ({ page, seed }) => {
    await open(page, `/professors/${seed.course.professor.id}`)
    await expect(page.getByText('Inicia sesión o crea una cuenta para escribir una reseña.')).toBeVisible()
    await expect(page.getByRole('button', { name: 'Enviar reseña' })).toHaveCount(0)
    await expect(page.getByRole('button', { name: /^Útil/ })).toHaveCount(0)
    await expect(page.getByRole('button', { name: 'Reportar' })).toHaveCount(0)
  })

  test('filtra las reseñas por asignatura', async ({ page, make }) => {
    const { professor, degree, subject, link } = await make.course()
    const other = await make.subject(degree)
    const [first, second] = await Promise.all([make.student(), make.student()])
    await make.review(first, link)
    await make.review(second, await make.link(professor, other))
    await open(page, `/professors/${professor.id}`)
    await expect(page.getByText(first.username)).toBeVisible()
    await expect(page.getByText(second.username)).toBeVisible()
    await choose(field(page, 'Filtrar por asignatura:'), other.name)
    await expect(page.getByText(second.username)).toBeVisible()
    await expect(page.getByText(first.username)).toHaveCount(0)
    await choose(field(page, 'Filtrar por asignatura:'), subject.name)
    await expect(page.getByText(first.username)).toBeVisible()
  })

  test('un pendiente no se puede abrir con el enlace directo', async ({ page, make, guard }) => {
    guard.allow(/404/)
    const student = await make.student()
    const pending = await make.professor(student.api)
    expect((await make.anonymous.raw('GET', `/api/professors/${pending.id}`)).status()).toBe(404)
    const response = page.waitForResponse((r) => r.url().endsWith(`/api/professors/${pending.id}`))
    await open(page, `/professors/${pending.id}`)
    expect((await response).status()).toBe(404)
    await expect(page.getByRole('alert')).toContainText('no está disponible')
    await expect(page.getByText(pending.fullName)).toHaveCount(0)
  })
})

test.describe('Enlaces que no llevan a nada', () => {
  test('página 403', async ({ page }) => {
    await open(page, '/403')
    await expect(page.getByRole('heading', { name: 'Acceso denegado' })).toBeVisible()
    await page.getByRole('link', { name: 'Volver al inicio' }).click()
    await expect(page).toHaveURL('/')
  })

  test('un profesor inexistente muestra un aviso', async ({ page, guard }) => {
    guard.allow(/404/)
    await open(page, '/professors/00000000-0000-7000-8000-000000000000')
    await expect(page.getByRole('alert')).toContainText('Este profesor no existe o su ficha no está disponible.')
    await page.getByRole('link', { name: 'Volver al inicio' }).click()
    await expect(page).toHaveURL('/')
  })

  test('una ruta desconocida muestra la página 404', async ({ page }) => {
    await open(page, '/no/existe?x=1')
    await expect(page).toHaveURL('/no/existe?x=1')
    await expect(page.getByRole('heading', { name: 'Página no encontrada' })).toBeVisible()
    await page.getByRole('link', { name: 'Volver al inicio' }).click()
    await expect(page).toHaveURL('/')
  })
})

test('el documento declara idioma español y título propio', async ({ page }) => {
  await open(page, '/')
  await expect(page.locator('html')).toHaveAttribute('lang', /^es/)
  await expect(page).toHaveTitle(/DocentRate/)
})
