import { test, expect } from '../support/fixtures'
import { ADMIN } from '../support/env'
import { choose, field, open, openAs } from '../support/ui'
import type { Resource } from '../support/api'

// La API pagina de 30 en 30; el frontend debe leer todas las páginas.

test('explorar ofrece todas las asignaturas de un grado', async ({ page }) => {
  await open(page, '/browse')
  await choose(field(page, 'Universidad'), 'Universidad Europea Miguel de Cervantes')
  await choose(field(page, 'Grado'), 'Grado en Ingeniería Informática')
  // 42 asignaturas en AppFixtures; más la opción vacía.
  await expect(field(page, 'Asignatura').locator('option')).toHaveCount(43)
})

test('el panel de denuncias muestra todas las pendientes', async ({ page, make }) => {
  test.slow()
  const student = await make.student()
  const professors = await Promise.all(Array.from({ length: 31 }, () => make.professor()))
  const reports = await Promise.all(
    professors.map((p) => student.api.json<Resource>('POST', '/api/reports', { reason: 'spam', professor: p['@id'] })),
  )
  try {
    await openAs(page, ADMIN, '/admin/reports')
    await expect(page.getByText('Cargando…')).toHaveCount(0)
    for (const [i, p] of professors.entries()) {
      await expect(page.getByText(p.id), `denuncia ${reports[i].id}`).toBeVisible()
    }
  } finally {
    // Sin esto, cada pasada dejaría 31 elementos en la cola de moderación.
    await Promise.all(
      reports.map((r) => make.admin.json('POST', `/api/reports/${r.id}/resolve`, { action: 'dismiss' })),
    )
  }
})
