import type { Page } from '@playwright/test'
import { expect, type Seed } from './fixtures'
import { ADMIN } from './env'
import { choose, field, open, openAs } from './ui'

export interface AppPage {
  /** Clave estable: la usa la lista de accesibilidad pendiente. */
  id: string
  visit: (page: Page, seed: Seed) => Promise<void>
}

const heading = (page: Page, name: string) =>
  expect(page.getByRole('heading', { name, exact: true }).first()).toBeVisible()

const visitor = (id: string, path: string, title: string): AppPage => ({
  id,
  visit: async (page) => {
    await open(page, path)
    await heading(page, title)
  },
})

const professor = (seed: Seed) => `/professors/${seed.course.professor.id}`

const contribute = (id: string, tab: string, title: string): AppPage => ({
  id,
  visit: async (page, seed) => {
    await openAs(page, seed.reader, '/contribute')
    await page.getByRole('button', { name: tab, exact: true }).click()
    await heading(page, title)
  },
})

const catalog = (id: string, tab: string, title: string): AppPage => ({
  id,
  visit: async (page) => {
    await openAs(page, ADMIN, '/admin/catalog')
    await page.getByRole('button', { name: tab, exact: true }).click()
    await heading(page, title)
    await page.waitForLoadState('networkidle')
  },
})

const admin = (id: string, path: string, title: string): AppPage => ({
  id,
  visit: async (page) => {
    await openAs(page, ADMIN, path)
    await heading(page, title)
    await expect(page.getByText('Cargando…')).toHaveCount(0)
  },
})

/** Todas las pantallas (y sus estados principales) para los barridos. */
export const PAGES: AppPage[] = [
  visitor('inicio', '/', 'Descubre cómo son tus profes'),
  {
    id: 'inicio-resultados',
    visit: async (page, seed) => {
      await open(page, '/')
      await page.getByPlaceholder('Nombre del profesor…').fill(seed.course.professor.fullName)
      await expect(page.getByRole('link', { name: seed.course.professor.fullName })).toBeVisible()
    },
  },
  {
    id: 'explorar',
    visit: async (page, seed) => {
      await open(page, '/browse')
      await choose(field(page, 'Universidad'), seed.course.university.name)
      await choose(field(page, 'Grado'), seed.course.degree.name)
      await choose(field(page, 'Asignatura'), seed.course.subject.name)
      await expect(page.getByRole('link', { name: seed.course.professor.fullName })).toBeVisible()
    },
  },
  visitor('login', '/login', 'Entrar'),
  visitor('registro', '/register', 'Crear cuenta'),
  visitor('recuperar', '/reset-password', 'Recuperar contraseña'),
  visitor('recuperar-token', '/reset-password?token=x', 'Recuperar contraseña'),
  visitor('verificar-sin-token', '/verify-email', 'Token inválido o expirado'),
  visitor('403', '/403', 'Acceso denegado'),
  visitor('404', '/no-existe', 'Página no encontrada'),
  {
    id: 'ficha-visitante',
    visit: async (page, seed) => {
      await open(page, professor(seed))
      await expect(page.getByText(seed.author.username)).toBeVisible()
    },
  },
  {
    id: 'ficha-derechos',
    visit: async (page, seed) => {
      await open(page, professor(seed))
      await page.getByRole('button', { name: 'Soy este profesor' }).click()
      await expect(page.getByRole('button', { name: 'Enviar solicitud' })).toBeVisible()
    },
  },
  {
    id: 'ficha-estudiante',
    visit: async (page, seed) => {
      await openAs(page, seed.reader, professor(seed))
      await page.getByRole('button', { name: 'Añadir más detalles (opcional)' }).click()
      await page.getByRole('button', { name: 'Añadir asignatura a este profesor' }).click()
      await expect(page.getByText('¿Explica bien / claro?')).toBeVisible()
      await expect(page.getByRole('group', { name: /^Etiquetas/ })).toBeVisible()
    },
  },
  {
    id: 'ficha-denuncia',
    visit: async (page, seed) => {
      await openAs(page, seed.reader, professor(seed))
      await page.getByRole('button', { name: 'Reportar', exact: true }).click()
      await choose(field(page, 'Motivo'), 'Otro')
      await expect(field(page, 'Explica el motivo')).toBeVisible()
    },
  },
  contribute('contribuir-profesor', 'Crear profesor', 'Añadir un profesor a una asignatura'),
  contribute('contribuir-vincular', 'Asignatura → Profesor', 'Vincular una asignatura con un profesor'),
  contribute('contribuir-asignatura', 'Nueva asignatura', 'Añadir una asignatura'),
  contribute('contribuir-grado', 'Nuevo grado', 'Añadir un grado'),
  {
    id: 'ajustes',
    visit: async (page, seed) => {
      await openAs(page, seed.reader, '/settings')
      await expect(field(page, 'Nombre de usuario')).toHaveValue(seed.reader.username)
    },
  },
  catalog('catalogo-universidades', 'Universidades', 'Nueva universidad'),
  catalog('catalogo-grados', 'Grados', 'Nuevo grado'),
  catalog('catalogo-asignaturas', 'Asignaturas', 'Nueva asignatura'),
  catalog('catalogo-profesores', 'Profesores', 'Nuevo profesor'),
  catalog('catalogo-etiquetas', 'Etiquetas', 'Nueva etiqueta'),
  admin('moderacion', '/admin/moderation', 'Cola de moderación'),
  admin('denuncias', '/admin/reports', 'Denuncias'),
  admin('rgpd', '/admin/data-requests', 'Solicitudes RGPD'),
]
