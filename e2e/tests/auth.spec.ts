import { test, expect } from '../support/fixtures'
import { PASSWORD } from '../support/env'
import type { Credentials } from '../support/api'
import { countMessages, waitForLink, waitForMail } from '../support/mailpit'
import { during, field, open } from '../support/ui'
import type { Page } from '@playwright/test'

const EMAIL = 'Correo de la universidad'

const submit = (page: Page, name: string) => page.getByRole('main').getByRole('button', { name, exact: true }).click()

async function register(page: Page, user: Credentials) {
  await open(page, '/register')
  await field(page, EMAIL).fill(user.email)
  await field(page, 'Contraseña').fill(user.password)
  await submit(page, 'Crear cuenta')
}

async function login(page: Page, email: string, password: string) {
  await field(page, EMAIL).fill(email)
  await field(page, 'Contraseña').fill(password)
  await submit(page, 'Entrar')
}

const loginStatus = async (make: { anonymous: { raw: Function } }, user: Credentials, password = user.password) =>
  (await make.anonymous.raw('POST', '/login', { email: user.email, password })).status()

const heading = (page: Page, name: string) => expect(page.getByRole('heading', { level: 1, name })).toBeVisible()

test.describe('Alta', () => {
  test('registro → correo → activación → sesión', async ({ page, make, request }) => {
    const user = await make.newCredentials()
    await register(page, user)
    await heading(page, 'Mira tu correo')
    await expect(page.getByRole('main')).toContainText(user.email)

    await open(page, await waitForLink(request, user.email, 'verify-email'))
    await heading(page, 'Cuenta activada')
    await page.getByRole('main').getByRole('link', { name: 'Entrar' }).click()
    await heading(page, 'Entrar')
    await login(page, user.email, user.password)
    await expect(page).toHaveURL('/')
    await open(page, '/settings')
    await expect(page.getByText(`Tu cuenta es de ${(await make.campus()).university.name}.`)).toBeVisible()
  })

  test('un antiguo alumno también puede', async ({ make }) => {
    const { alumni, university } = await make.campus()
    const user = await make.student(alumni)
    expect(await user.api.json('GET', '/api/me')).toMatchObject({ university: { id: university.id } })
  })

  test('un correo de docente se rechaza y lleva a su página', async ({ page, make, guard, request }) => {
    guard.allow(/422.*\/register/)
    const user = await make.newCredentials((await make.campus()).staff)
    await register(page, user)
    await expect(page.getByText('las cuentas son solo para estudiantes')).toBeVisible()
    await expect(field(page, EMAIL)).toHaveAttribute('aria-invalid', 'true')
    await page.getByRole('link', { name: 'Ir a Para docentes' }).click()
    await heading(page, 'Para docentes')
    expect(await countMessages(request, user.email, '')).toBe(0)
  })

  test('un correo que no es de una universidad se rechaza', async ({ page, make, guard, request }) => {
    guard.allow(/422.*\/register/)
    const user = await make.newCredentials('gmail.com')
    await register(page, user)
    await expect(page.getByText('El correo debe ser de una universidad registrada.')).toBeVisible()
    await expect(page.getByRole('link', { name: 'Mi universidad no está' })).toHaveAttribute('href', '/contacto')
    expect(await countMessages(request, user.email, '')).toBe(0)
  })

  test('contraseña de 12 caracteres como mínimo, en la web y en la API', async ({ page, make }) => {
    const user = { ...(await make.newCredentials()), password: 'corta-11-ca' }
    await register(page, user)
    await heading(page, 'Crear cuenta')
    await expect(field(page, 'Contraseña')).toBeFocused()
    const res = await make.anonymous.raw('POST', '/register', { email: user.email, plainPassword: user.password })
    expect(res.status()).toBe(422)
  })

  test('repetir el correo no revela que existe y no cambia la cuenta', async ({ make, request }) => {
    const user = await make.student()
    const post = (email: string) =>
      make.anonymous.raw('POST', '/register', { email, plainPassword: 'otra-clave-larga-e2e' })
    const fresh = await post((await make.newCredentials()).email)
    const repeated = await post(user.email.toUpperCase())
    expect(repeated.status()).toBe(fresh.status())
    expect(await repeated.json()).toEqual(await fresh.json())
    await waitForMail(request, user.email, 'Ya tienes una cuenta')
    expect(await loginStatus(make, user)).toBe(200)
    expect(await loginStatus(make, user, 'otra-clave-larga-e2e')).toBe(401)
  })

  test('sin activar no se entra, y se explica', async ({ page, make, guard }) => {
    guard.allow(/401.*\/login/)
    const user = await make.registerUnverified()
    await open(page, '/login')
    await login(page, user.email, user.password)
    await expect(page.getByRole('alert')).toContainText(/verificada/)
    await expect(page).toHaveURL('/login')
  })

  test('registrarse otra vez sin haber activado invalida el primer enlace', async ({ make, request }) => {
    const user = await make.registerUnverified()
    const token = (link: string) => new URLSearchParams(link.split('?')[1]).get('token')
    const first = await waitForLink(request, user.email, 'verify-email')
    await make.anonymous.json('POST', '/register', { email: user.email, plainPassword: user.password })
    await expect.poll(() => countMessages(request, user.email, 'Verifica tu cuenta')).toBe(2)
    const second = await waitForLink(request, user.email, 'verify-email')
    expect(second).not.toBe(first)
    expect((await make.anonymous.raw('POST', '/verify-email', { token: token(first) })).status()).toBe(400)
    await make.anonymous.json('POST', '/verify-email', { token: token(second) })
    expect(await loginStatus(make, user)).toBe(200)
  })

  test('el enlace de activación solo sirve una vez', async ({ page, make, request, guard }) => {
    guard.allow(/400.*\/verify-email/)
    const user = await make.registerUnverified()
    const link = await waitForLink(request, user.email, 'verify-email')
    await open(page, link)
    await heading(page, 'Cuenta activada')
    await open(page, link)
    await heading(page, 'El enlace ya no sirve')
  })
})

test.describe('Recuperar la contraseña', () => {
  test('por correo: la nueva funciona, la antigua no y el enlace se gasta', async ({ page, make, request, guard }) => {
    guard.allow(/4(00|22).*\/password\/reset/)
    const user = await make.student()
    const password = `${PASSWORD}-nueva`

    await open(page, '/login')
    await page.getByRole('link', { name: 'He olvidado mi contraseña' }).click()
    // El login tiene un campo con la misma etiqueta: esperar a la otra página.
    await heading(page, 'Recuperar la contraseña')
    await field(page, EMAIL).fill(user.email)
    await submit(page, 'Enviar enlace')
    await heading(page, 'Mira tu correo')

    const link = await waitForLink(request, user.email, 'reset-password')
    await open(page, link)
    await field(page, 'Contraseña nueva').fill(password)
    await submit(page, 'Guardar contraseña')
    await heading(page, 'Contraseña cambiada')
    expect(await loginStatus(make, user)).toBe(401)
    expect(await loginStatus(make, user, password)).toBe(200)

    await open(page, link)
    await field(page, 'Contraseña nueva').fill(`${password}-2`)
    await submit(page, 'Guardar contraseña')
    await heading(page, 'El enlace ha caducado')
    await page.getByRole('link', { name: 'Pedir otro enlace' }).click()
    await heading(page, 'Recuperar la contraseña')
  })

  test('no revela si el correo existe', async ({ page, make, request }) => {
    const { email } = await make.newCredentials()
    await open(page, '/reset-password')
    await field(page, EMAIL).fill(email)
    const res = await during(page, 'POST', /\/password\/reset-request$/, () => submit(page, 'Enviar enlace'))
    expect(res.status()).toBe(204)
    await heading(page, 'Mira tu correo')
    expect(await countMessages(request, email, '')).toBe(0)
  })
})

test.describe('Entrar', () => {
  test('contraseña incorrecta', async ({ page, make, guard }) => {
    guard.allow(/401.*\/login/)
    const user = await make.student()
    await open(page, '/login')
    await login(page, user.email, 'no-es-la-buena')
    await expect(page.getByRole('alert')).toHaveText('El correo o la contraseña no son correctos.')
  })

  test('las mayúsculas del correo dan igual', async ({ make }) => {
    const user = await make.student()
    expect(await loginStatus(make, { ...user, email: user.email.toUpperCase() })).toBe(200)
  })

  test('vuelve a la página protegida que se pidió', async ({ page, make }) => {
    const user = await make.student()
    await open(page, '/mis-resenas')
    await expect(page).toHaveURL('/login?redirect=/mis-resenas')
    await login(page, user.email, user.password)
    await expect(page).toHaveURL('/mis-resenas')
    await heading(page, 'Mis reseñas')
  })

  test('no redirige fuera del sitio', async ({ page, make }) => {
    const user = await make.student()
    await open(page, '/login?redirect=//example.com/robo')
    await login(page, user.email, user.password)
    await expect(page).toHaveURL('/')
  })
})
