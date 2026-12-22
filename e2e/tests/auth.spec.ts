import { test, expect } from '../support/fixtures'
import { PASSWORD, STUDENT } from '../support/env'
import { countMessages, waitForLink } from '../support/mailpit'
import { during, field, open } from '../support/ui'
import type { Page } from '@playwright/test'

async function register(page: Page, user: { email: string; username: string; password: string }) {
  await open(page, '/register')
  await field(page, 'Email institucional').fill(user.email)
  await field(page, 'Nombre de usuario público').fill(user.username)
  await field(page, 'Contraseña').fill(user.password)
  await page.getByRole('main').getByRole('button', { name: 'Crear cuenta' }).click()
}

async function login(page: Page, email: string, password: string) {
  await field(page, 'Email institucional').fill(email)
  await field(page, 'Contraseña').fill(password)
  await page.getByRole('main').getByRole('button', { name: 'Entrar' }).click()
}

const LOGIN_ERROR = 'Email o contraseña incorrectos, o la cuenta no está verificada.'

test.describe('Alta', () => {
  test('registro → correo → verificación → sesión', async ({ page, make, request }) => {
    const user = make.newCredentials()
    await register(page, user)
    await expect(page.getByRole('heading', { name: 'Revisa tu correo' })).toBeVisible()
    await expect(page.getByText(user.email)).toBeVisible()

    await open(page, await waitForLink(request, user.email, 'verify-email'))
    await expect(page.getByRole('heading', { name: '¡Cuenta verificada!' })).toBeVisible()
    await page.getByRole('link', { name: 'Ir a iniciar sesión' }).click()

    await login(page, user.email, user.password)
    await expect(page).toHaveURL('/')
    await expect(page.getByRole('button', { name: 'Salir' })).toBeVisible()
    await expect(page.getByRole('link', { name: 'Contribuir' })).toBeVisible()
  })

  test('rechaza un dominio que no es de una universidad', async ({ page, make, guard, request }) => {
    guard.allow(/422.*\/register/)
    const user = make.newCredentials()
    const email = `${user.username}@gmail.com`
    await register(page, { ...user, email })
    await expect(page.getByText('El correo debe ser de una universidad registrada.')).toBeVisible()
    expect(await countMessages(request, email, 'Verifica')).toBe(0)
  })

  test('no envía una contraseña de menos de 12 caracteres, y la API tampoco la acepta', async ({ page, make }) => {
    const user = make.newCredentials()
    await register(page, { ...user, password: 'corta-11-ca' })
    await expect(page.getByRole('heading', { name: 'Crear cuenta' })).toBeVisible()
    expect(await field(page, 'Contraseña').evaluate((e: HTMLInputElement) => e.validity.tooShort)).toBe(true)
    const res = await make.anonymous.raw('POST', '/register', {
      email: user.email,
      username: user.username,
      plainPassword: 'corta-11-ca',
    })
    expect(res.status()).toBe(422)
  })

  test('sin verificar no se puede entrar', async ({ page, make, guard }) => {
    guard.allow(/401.*\/login/)
    const user = await make.registerUnverified()
    await open(page, '/login')
    await login(page, user.email, user.password)
    await expect(page.getByText(LOGIN_ERROR)).toBeVisible()
    await expect(page.getByRole('button', { name: 'Salir' })).toHaveCount(0)
  })

  test('el enlace de verificación solo sirve una vez', async ({ page, make, request, guard }) => {
    guard.allow(/400.*\/verify-email/)
    const user = await make.registerUnverified()
    const link = await waitForLink(request, user.email, 'verify-email')
    await open(page, link)
    await expect(page.getByRole('heading', { name: '¡Cuenta verificada!' })).toBeVisible()
    await open(page, link)
    await expect(page.getByRole('heading', { name: 'Token inválido o expirado' })).toBeVisible()
  })

  for (const repeated of ['email', 'username'] as const) {
    test(`un ${repeated === 'email' ? 'correo' : 'alias'} repetido no provoca un error 500`, async ({ make }) => {
      const taken = await make.registerUnverified()
      const user = { ...make.newCredentials(), [repeated]: taken[repeated] }
      const res = await make.anonymous.raw('POST', '/register', {
        email: user.email,
        username: user.username,
        plainPassword: user.password,
      })
      // Cuenta sin verificar: el alta se rehace. El alias, en cambio, está cogido.
      expect(res.status()).toBe(repeated === 'email' ? 201 : 422)
    })
  }
})

test.describe('Recuperar contraseña', () => {
  test('por correo: la nueva funciona, la antigua no y el enlace se gasta', async ({ page, make, request, guard }) => {
    guard.allow(/401.*\/login/, /400.*\/password\/reset/)
    const user = await make.student()
    const newPassword = `${PASSWORD}-nueva`

    await open(page, '/login')
    await page.getByRole('link', { name: '¿Has olvidado tu contraseña?' }).click()
    // El login tiene un campo con la misma etiqueta: esperar a la otra página.
    await expect(page.getByRole('heading', { name: 'Recuperar contraseña' })).toBeVisible()
    await field(page, 'Email institucional').fill(user.email)
    await page.getByRole('button', { name: 'Enviarme el enlace' }).click()
    await expect(page.getByText('Si esa dirección tiene una cuenta')).toBeVisible()

    const link = await waitForLink(request, user.email, 'reset-password')
    await open(page, link)
    await field(page, 'Contraseña nueva').fill(newPassword)
    await page.getByRole('button', { name: 'Guardar contraseña' }).click()
    await expect(page.getByText('Contraseña actualizada.')).toBeVisible()
    await expect(page).toHaveURL('/login')

    await login(page, user.email, user.password)
    await expect(page.getByText(LOGIN_ERROR)).toBeVisible()
    await login(page, user.email, newPassword)
    await expect(page.getByRole('button', { name: 'Salir' })).toBeVisible()

    await open(page, link)
    await field(page, 'Contraseña nueva').fill(`${newPassword}-2`)
    await page.getByRole('button', { name: 'Guardar contraseña' }).click()
    await expect(page.getByText('Enlace inválido o caducado.')).toBeVisible()
  })

  test('no revela si el correo existe', async ({ page, make, request }) => {
    const { email } = make.newCredentials()
    await open(page, '/reset-password')
    await field(page, 'Email institucional').fill(email)
    const res = await during(page, 'POST', /\/password\/reset-request$/, () =>
      page.getByRole('button', { name: 'Enviarme el enlace' }).click(),
    )
    expect(res.status()).toBe(204)
    await expect(page.getByText('Si esa dirección tiene una cuenta')).toBeVisible()
    expect(await countMessages(request, email, 'Recupera')).toBe(0)
  })
})

test.describe('Entrar', () => {
  test('contraseña incorrecta', async ({ page, guard }) => {
    guard.allow(/401.*\/login/)
    await open(page, '/login')
    await login(page, STUDENT.email, 'no-es-la-buena')
    await expect(page.getByText(LOGIN_ERROR)).toBeVisible()
    await expect(page).toHaveURL('/login')
  })

  test('vuelve a la página que se quería abrir', async ({ page }) => {
    await open(page, '/contribute')
    await expect(page).toHaveURL('/login?redirect=/contribute')
    await login(page, STUDENT.email, STUDENT.password)
    await expect(page).toHaveURL('/contribute')
    await expect(page.getByRole('heading', { name: 'Contribuir', exact: true })).toBeVisible()
  })
})
