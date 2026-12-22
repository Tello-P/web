import { test, expect } from '../support/fixtures'
import { choose, field, menu, open, openAs } from '../support/ui'
import { letters } from '../support/unique'
import type { Page } from '@playwright/test'

const box = (page: Page) => page.getByRole('search').getByRole('combobox')
const option = (page: Page, name: string) => page.getByRole('option', { name })
const NIL = '00000000-0000-7000-8000-000000000000'

test.describe('Buscar', () => {
  test('por docente: la sugerencia dice dónde da clase y abre la ficha', async ({ page, make }) => {
    const { professor, subject, university } = await make.course()
    await open(page, '/')
    await box(page).fill(professor.fullName)
    await expect(option(page, professor.fullName)).toContainText(subject.name)
    await expect(option(page, professor.fullName)).toContainText(university.acronym)
    await option(page, professor.fullName).click()
    await expect(page).toHaveURL(new RegExp(`/professors/${professor.id}$`))
    await expect(page.getByRole('heading', { level: 1, name: professor.fullName })).toBeVisible()
  })

  test('por asignatura', async ({ page, make }) => {
    const { professor, subject } = await make.course()
    await open(page, '/')
    await box(page).fill(subject.name)
    await expect(option(page, professor.fullName)).toContainText(subject.name)
  })

  test('por universidad: lleva a explorarla', async ({ page, make }) => {
    const { professor, university } = await make.course()
    await open(page, '/')
    await box(page).fill(university.name)
    await expect(page.getByRole('group', { name: 'Universidades' })).toContainText(university.name)
    await page.getByRole('group', { name: 'Universidades' }).getByRole('option').click()
    await expect(page.getByRole('heading', { level: 1, name: university.name })).toBeVisible()
    await expect(page.getByRole('link', { name: professor.fullName })).toBeVisible()
  })

  test('ignora acentos y mayúsculas', async ({ page, make }) => {
    const word = letters(10)
    const professor = await make.professor(make.admin, `Ángeles Muñoz-Güell ${word}`)
    await open(page, '/')
    await box(page).fill(`ANGELES munoz-guell ${word.toUpperCase()}`)
    await expect(option(page, professor.fullName)).toBeVisible()
  })

  test('tolera una errata', async ({ page, make }) => {
    const professor = await make.professor()
    const surname = professor.fullName.split(' ')[1]
    // Una letra de menos en mitad de la palabra: ya no es subcadena.
    const typo = surname.slice(0, 6) + surname.slice(7)
    await open(page, '/')
    await box(page).fill(typo)
    await expect(option(page, professor.fullName)).toBeVisible()
  })

  test('con teclado: flecha y Entrar abren la primera sugerencia; Entrar a secas busca', async ({ page, make }) => {
    const { professor } = await make.course()
    await open(page, '/')
    await box(page).pressSequentially(professor.fullName)
    await expect(option(page, professor.fullName)).toBeVisible()
    await box(page).press('Enter')
    await expect(page).toHaveURL(/\/buscar\?q=/)

    await open(page, '/')
    await box(page).pressSequentially(professor.fullName)
    await expect(option(page, professor.fullName)).toBeVisible()
    await box(page).press('ArrowDown')
    await expect(option(page, professor.fullName)).toHaveAttribute('data-highlighted')
    await box(page).press('Enter')
    await expect(page).toHaveURL(new RegExp(`/professors/${professor.id}$`))
  })

  test('página de resultados compartible, sin notas', async ({ page, make }) => {
    const { professor } = await make.published()
    await open(page, '/')
    await box(page).fill(professor.fullName)
    await page.getByRole('search').getByRole('button', { name: 'Buscar' }).click()
    await expect(page).toHaveURL(
      (url) => url.pathname === '/buscar' && url.searchParams.get('q') === professor.fullName,
    )
    const result = page.getByRole('main').getByRole('link', { name: professor.fullName })
    await expect(result).toContainText(/5\s+reseñas/)
    // La nota solo se enseña con su reparto, en la ficha.
    await expect(result).not.toContainText(/8,0|\/\s*10/)
    await page.reload()
    await expect(result).toBeVisible()
  })

  test('sin resultados propone alternativas', async ({ page }) => {
    // Cifras: ningún nombre las contiene.
    await open(page, '/buscar?q=9876543210')
    await expect(page.getByText(/No hay ningún docente/)).toBeVisible()
    await expect(page.getByRole('main').getByRole('link', { name: 'propón que lo añadamos' })).toHaveAttribute(
      'href',
      '/contribute',
    )
  })
})

test.describe('Explorar', () => {
  test('de universidad a docente con enlaces, y atrás recupera cada paso', async ({ page, make }) => {
    const { university, degree, subject, professor } = await make.course()
    await open(page, '/browse')
    const main = page.getByRole('main')
    const title = page.getByRole('heading', { level: 1 })
    await main.getByRole('link', { name: university.name }).click()
    await expect(title).toHaveText(university.name)
    await choose(field(page, 'Grado'), degree.name)
    await expect(title).toHaveText(degree.name)
    await expect(page.getByRole('heading', { name: 'Segundo curso' })).toBeVisible()
    await main.getByRole('link', { name: subject.name }).click()
    await expect(title).toHaveText(subject.name)
    await expect(main.getByRole('link', { name: professor.fullName })).toContainText('Aún sin resumen')

    await page.goBack()
    await expect(title).toHaveText(degree.name)
    await page.goBack()
    await expect(title).toHaveText(university.name)
    await page.goForward()
    await page.reload()
    await expect(title).toHaveText(degree.name)
    await expect(field(page, 'Grado')).toHaveValue(degree.id)
  })

  test('con los desplegables, en cascada', async ({ page, make }) => {
    const { university, degree, subject, professor } = await make.course()
    await open(page, '/browse')
    await expect(field(page, 'Grado')).toBeDisabled()
    await expect(field(page, 'Asignatura')).toBeDisabled()
    await choose(field(page, 'Universidad'), university.name)
    await choose(field(page, 'Grado'), degree.name)
    await choose(field(page, 'Asignatura'), subject.name)
    await page.getByRole('main').getByRole('link', { name: professor.fullName }).click()
    await expect(page.getByRole('heading', { level: 1, name: professor.fullName })).toBeVisible()
  })

  test('dice si un grado o una asignatura están vacíos', async ({ page, make }) => {
    const degree = await make.degree()
    const { university } = await make.campus()
    await open(page, `/browse?universidad=${university.id}&grado=${degree.id}`)
    await expect(page.getByText('Este grado aún no tiene asignaturas.')).toBeVisible()
    const subject = await make.subject(degree)
    await open(page, `/browse?universidad=${university.id}&grado=${degree.id}&asignatura=${subject.id}`)
    await expect(page.getByText('Aún no hay ninguno.')).toBeVisible()
  })

  test('lista las 42 asignaturas de un grado aunque la API pagine de 30 en 30', async ({ page }) => {
    await open(page, '/browse')
    await choose(field(page, 'Universidad'), 'Universidad Europea Miguel de Cervantes')
    await choose(field(page, 'Grado'), 'Grado en Ingeniería Informática')
    await expect(field(page, 'Asignatura').locator('option')).toHaveCount(43)
  })
})

test.describe('Páginas que no están', () => {
  test('una ruta desconocida ofrece buscar', async ({ page, make }) => {
    const professor = await make.professor()
    await open(page, '/no/existe?x=1')
    await expect(page.getByRole('heading', { name: 'Esta aula está vacía' })).toBeVisible()
    await expect(page).toHaveURL('/no/existe?x=1')
    await box(page).fill(professor.fullName)
    await option(page, professor.fullName).click()
    await expect(page.getByRole('heading', { level: 1, name: professor.fullName })).toBeVisible()
  })

  test('pendiente, oculto, rechazado e inexistente: la misma página y el mismo 404', async ({ page, make, guard }) => {
    guard.allow(/404/)
    const author = await make.student()
    const [pending, hidden, rejected] = await Promise.all([
      make.professor(author.api),
      make.professor(),
      make.professor(),
    ])
    await make.moderate('professors', hidden.id, 'hide')
    await make.moderate('professors', rejected.id, 'reject')

    const seen = new Set<string>()
    const texts = new Set<string>()
    for (const id of [pending.id, hidden.id, rejected.id, NIL]) {
      const res = await make.anonymous.raw('GET', `/api/professors/${id}`)
      expect(res.status()).toBe(404)
      seen.add((await res.text()).replaceAll(id, '{id}'))
      await open(page, `/professors/${id}`)
      await expect(page.getByRole('heading', { name: 'Docente no disponible' })).toBeVisible()
      texts.add(await page.getByRole('main').innerText())
    }
    expect([...seen]).toHaveLength(1)
    expect([...texts]).toHaveLength(1)
  })
})

test('el menú lleva a cada sección según la cuenta', async ({ page, make }) => {
  await open(page, '/')
  const visitor = await menu(page)
  await expect(visitor.getByRole('link')).toHaveText(['Explorar', 'Soy docente', 'Entrar', 'Crear cuenta'])
  await visitor.getByRole('link', { name: 'Soy docente' }).click()
  await expect(page).toHaveURL('/para-docentes')
  // Al navegar, el menú del móvil se cierra solo.
  await expect(page.getByRole('dialog')).toHaveCount(0)

  await openAs(page, await make.student(), '/')
  const student = await menu(page)
  await expect(student.getByRole('link')).toHaveText(['Explorar', 'Mis reseñas', 'Proponer', 'Mi cuenta'])
  await expect(student.getByRole('button', { name: 'Salir' })).toBeVisible()
})

test('el teclado puede saltar al contenido', async ({ page }) => {
  await open(page, '/browse')
  const skip = page.getByRole('link', { name: 'Saltar al contenido' })
  await skip.focus()
  await expect(skip).toBeInViewport()
  await skip.press('Enter')
  await expect(page.getByRole('main')).toBeFocused()
})

test('sin conexión, avisa y conserva lo abierto', async ({ page, context, seed, guard }) => {
  guard.allow(/ERR_INTERNET_DISCONNECTED/)
  await open(page, `/professors/${seed.course.professor.id}`)
  await context.setOffline(true)
  await expect(page.getByText('No tienes conexión.')).toBeVisible()
  await expect(page.getByRole('heading', { level: 1, name: seed.course.professor.fullName })).toBeVisible()
  await context.setOffline(false)
  await expect(page.getByText('No tienes conexión.')).toHaveCount(0)
})
