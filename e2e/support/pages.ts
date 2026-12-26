import type { Page } from '@playwright/test'
import { expect, type Seed } from './fixtures'
import { ADMIN } from './env'
import type { Resource } from './api'
import { action, choose, field, menu, open, openAs, row } from './ui'

export interface AppPage {
  id: string
  visit: (page: Page, seed: Seed) => Promise<void>
  /** Errores de consola que la propia página provoca. */
  allow?: RegExp[]
}

type Role = 'visitor' | 'reader' | 'author' | 'admin'
type Then = (page: Page, seed: Seed) => Promise<unknown>

/** Página o estado al que se llega abriendo `path` y, si hace falta, haciendo algo más. */
const at = (
  id: string,
  role: Role,
  path: string | ((seed: Seed) => string),
  heading: string | ((seed: Seed) => string),
  then?: Then,
  allow?: RegExp[],
): AppPage => ({
  id,
  allow,
  visit: async (page, seed) => {
    const to = typeof path === 'string' ? path : path(seed)
    if (role === 'visitor') await open(page, to)
    else await openAs(page, role === 'admin' ? ADMIN : seed[role], to)
    const name = typeof heading === 'string' ? heading : heading(seed)
    await expect(page.getByRole('heading', { level: 1, name })).toBeVisible()
    await then?.(page, seed)
    await page.waitForLoadState('networkidle')
  },
})

const professor = (p: Resource, pair?: string) => `/professors/${p.id}${pair ? `?asignatura=${pair}` : ''}`
const NIL = '00000000-0000-7000-8000-000000000000'
const button = (page: Page, name: string | RegExp) => page.getByRole('button', { name }).first()

export const INFO = [
  { path: '/para-docentes', title: 'Para docentes' },
  { path: '/tus-datos', title: 'Tus datos' },
  { path: '/como-calculamos', title: 'Cómo calculamos la nota' },
  { path: '/como-moderamos', title: 'Cómo moderamos' },
  { path: '/normas', title: 'Normas' },
  { path: '/contacto', title: 'Contacto' },
  { path: '/privacidad', title: 'Privacidad' },
  { path: '/aviso-legal', title: 'Aviso legal' },
]

const CATALOG = ['universidades', 'grados', 'asignaturas', 'docentes', 'vinculos', 'etiquetas']

/** Todas las pantallas y sus estados principales. */
export const PAGES: AppPage[] = [
  at('inicio', 'visitor', '/', 'Cómo da clase quien te va a dar clase'),
  at('inicio-sugerencias', 'visitor', '/', 'Cómo da clase quien te va a dar clase', async (page, seed) => {
    await page.getByRole('search').getByRole('combobox').fill(seed.course.professor.fullName)
    await expect(page.getByRole('option', { name: seed.course.professor.fullName })).toBeVisible()
  }),
  at('inicio-menu', 'reader', '/', 'Cómo da clase quien te va a dar clase', (page) => menu(page)),
  at(
    'buscar',
    'visitor',
    ({ course }) => `/buscar?q=${encodeURIComponent(course.professor.fullName)}`,
    'Resultados de',
  ),
  at('buscar-nada', 'visitor', '/buscar?q=9876543210', 'Resultados de'),
  at('explorar', 'visitor', '/browse', 'Explorar'),
  at(
    'explorar-universidad',
    'visitor',
    (s) => `/browse?universidad=${s.course.university.id}`,
    (s) => s.course.university.name,
  ),
  at(
    'explorar-grado',
    'visitor',
    (s) => `/browse?universidad=${s.course.university.id}&grado=${s.course.degree.id}`,
    (s) => s.course.degree.name,
  ),
  at(
    'explorar-asignatura',
    'visitor',
    (s) =>
      `/browse?universidad=${s.course.university.id}&grado=${s.course.degree.id}&asignatura=${s.course.subject.id}`,
    (s) => s.course.subject.name,
  ),

  at(
    'ficha',
    'visitor',
    (s) => professor(s.course.professor),
    (s) => s.course.professor.fullName,
    (page) => expect(page.getByRole('button', { name: 'Denunciar' })).toHaveCount(5),
  ),
  at(
    'ficha-respuestas',
    'visitor',
    (s) => professor(s.course.professor, s.second.link.id),
    (s) => s.course.professor.fullName,
    async (page) => {
      // En móvil los grupos se abren al tocarlos.
      for (const closed of await page.locator('h3 > button[aria-expanded=false]').all()) {
        if (await closed.isVisible()) await closed.click()
      }
      await expect(page.getByText('dicen que el examen es tipo test')).toBeVisible()
    },
  ),
  at(
    'ficha-pocas',
    'visitor',
    (s) => professor(s.course.professor, s.short.link.id),
    (s) => s.course.professor.fullName,
    (page) => expect(page.getByText(/Solo hay 2\s+reseñas/)).toBeVisible(),
  ),
  at(
    'ficha-conjunto',
    'visitor',
    (s) => professor(s.course.professor, 'conjunto'),
    (s) => s.course.professor.fullName,
    (page) => expect(page.getByRole('heading', { name: 'En conjunto' })).toBeVisible(),
  ),
  at(
    'ficha-denunciada',
    'visitor',
    (s) => professor(s.reported.professor),
    (s) => s.reported.professor.fullName,
    (page) => expect(page.getByText('Alguien ha denunciado este contenido')).toHaveCount(3),
  ),
  at(
    'ficha-estudiante',
    'author',
    (s) => professor(s.course.professor),
    (s) => s.course.professor.fullName,
    (page) => expect(page.getByText('Tu reseña', { exact: true })).toBeVisible(),
  ),
  at(
    'ficha-avisar',
    'visitor',
    (s) => professor(s.course.professor),
    (s) => s.course.professor.fullName,
    async (page) => {
      await button(page, 'Avísanos').click()
      await button(page, 'Enviar aviso').click()
      await expect(page.getByRole('dialog')).toContainText('Elige un motivo.')
    },
  ),
  at(
    'ficha-calculo',
    'visitor',
    (s) => professor(s.course.professor),
    (s) => s.course.professor.fullName,
    async (page) => {
      await button(page, '¿De dónde salen estos números?').click()
      await expect(page.getByRole('dialog', { name: 'De dónde sale cada número' })).toBeVisible()
    },
  ),
  at(
    'ficha-pendiente',
    'author',
    (s) => professor(s.pending.professor),
    (s) => s.pending.professor.fullName,
    (page) => expect(page.getByText('Pendiente de aprobar').first()).toBeVisible(),
    [/404/],
  ),
  at('ficha-no-disponible', 'visitor', `/professors/${NIL}`, 'Docente no disponible', undefined, [/404/]),

  at('entrar', 'visitor', '/login?redirect=/mis-resenas', 'Entrar'),
  at('registro', 'visitor', '/register', 'Crear cuenta'),
  at('verificar-sin-token', 'visitor', '/verify-email', 'El enlace ya no sirve'),
  at('confirmar-solicitud', 'visitor', '/confirmar-solicitud', 'El enlace no es válido'),
  at('recuperar', 'visitor', '/reset-password', 'Recuperar la contraseña'),
  at('recuperar-token', 'visitor', '/reset-password?token=x', 'Elige otra contraseña'),

  ...INFO.map(({ path, title }) => at(path.slice(1), 'visitor', path, title)),
  at(
    'para-docentes-ficha',
    'visitor',
    (s) => `/para-docentes?docente=${s.course.professor.id}`,
    'Para docentes',
    async (page, seed) => {
      await expect(page.getByText(`Sobre la ficha de ${seed.course.professor.fullName}`)).toBeVisible()
      await button(page, 'Enviar solicitud').click()
      await expect(page.getByText('Elige qué necesitas.')).toBeVisible()
    },
  ),
  at('403', 'visitor', '/403', 'Esta zona es del equipo de moderación'),
  at('404', 'visitor', '/no-existe', 'Esta aula está vacía'),

  at(
    'resenar',
    'reader',
    (s) => `/resenar/${s.course.link.id}`,
    'Tu reseña',
    async (page) => {
      await button(page, 'Publicar reseña').click()
      await expect(page.getByText('Elige una nota de dificultad.')).toBeVisible()
    },
  ),
  at(
    'resenar-editar',
    'author',
    (s) => `/mis-resenas/${s.course.reviews[0].id}/editar`,
    'Editar tu reseña',
    (page) => expect(page.getByRole('button', { name: 'Guardar cambios' })).toBeVisible(),
  ),
  at('resenar-no-disponible', 'reader', `/resenar/${NIL}`, 'No se puede reseñar', undefined, [/404/]),
  at('mis-resenas', 'author', '/mis-resenas', 'Mis reseñas', async (page, seed) => {
    await page.getByRole('button', { name: `Borrar la reseña de ${seed.course.subject.name}` }).click()
    await expect(page.getByRole('dialog')).toBeVisible()
  }),
  at('mis-resenas-vacia', 'reader', '/mis-resenas', 'Mis reseñas', (page) =>
    expect(page.getByRole('link', { name: 'Buscar una asignatura' })).toBeVisible(),
  ),
  at('proponer', 'author', '/contribute', 'Propón lo que falta', async (page) => {
    await choose(field(page, 'Grado'), 'No está en la lista')
    await field(page, 'Docente').fill('Nadie Conocido')
    await expect(page.getByRole('radiogroup', { name: '¿Quién es?' })).toBeVisible()
    await button(page, 'Enviar propuesta').click()
    await expect(page.getByText('Escribe el nombre del grado.')).toBeVisible()
  }),
  at('cuenta', 'reader', '/settings', 'Mi cuenta'),

  at('admin-moderacion', 'admin', '/admin/moderation', 'Moderación', (page, seed) =>
    expect(row(page, `Docente: ${seed.reported.professor.fullName}`)).toBeVisible(),
  ),
  at('admin-moderacion-confirmar', 'admin', '/admin/moderation', 'Moderación', async (page, seed) => {
    await action(row(page, `Docente: ${seed.pending.professor.fullName}`), 'Rechazar').click()
    await expect(page.getByRole('dialog')).toBeVisible()
  }),
  at('admin-denuncias', 'admin', '/admin/reports', 'Denuncias', (page) =>
    expect(page.getByRole('heading', { name: 'Historial' })).toBeVisible(),
  ),
  at('admin-solicitudes', 'admin', '/admin/data-requests', 'Solicitudes de datos', (page) =>
    expect(page.getByRole('heading', { name: 'Abiertas' })).toBeVisible(),
  ),
  ...CATALOG.map((section) =>
    at(`admin-catalogo-${section}`, 'admin', `/admin/catalog?seccion=${section}`, 'Catálogo', async (page, seed) => {
      const steps = { grados: 1, docentes: 1, asignaturas: 2, vinculos: 3 }[section] ?? 0
      const { university, degree, subject } = seed.course
      if (steps > 0) await choose(field(page, 'Universidad'), university.name)
      if (steps > 1) await choose(field(page, 'Grado'), degree.name)
      if (steps > 2) await choose(field(page, 'Asignatura'), subject.name)
      if (section === 'universidades') await button(page, `Dominios de ${university.name}`).click()
      await expect(page.locator('main li').first()).toBeVisible()
    }),
  ),
  at(
    'admin-docente',
    'admin',
    (s) => `/admin/professors/${s.course.professor.id}`,
    (s) => s.course.professor.fullName,
    async (page, seed) => {
      await button(page, `Cambiar la respuesta: ${seed.course.subject.name}`).click()
      await expect(field(page, `Respuesta en ${seed.course.subject.name}`)).toBeVisible()
    },
  ),
  at('admin-personas', 'admin', '/admin/people', 'Personas', (page) =>
    expect(page.getByText(/^\d+\s+cuentas$/)).toBeVisible(),
  ),
]
