import { beforeEach, expect, it } from 'vitest'
import MyReviewsView from '../../../src/views/user/MyReviewsView.vue'
import { collection, networkError, reply } from '../../support/server'
import { server } from '../../support/context'
import { ownReview } from '../../support/fixtures'
import { click, link, mountView, page, pageText } from '../../support/mount'

const LIST = 'GET /api/me/reviews'
const open = () => mountView(MyReviewsView, { session: 'user' })
beforeEach(() => {
  server.on(LIST, reply(collection([ownReview(), ownReview({ id: 'r2', status: 'hidden', subject: { id: 's2', name: 'Física' } })])))
})

it('enseña cada una con su estado y cómo editarla', async () => {
  await open()
  expect(pageText()).toContain('Curso 2025‑26. Última edición, 1 de mayo de 2026.')
  expect(pageText().match(/Retirada por moderación/g)).toHaveLength(1)
  expect(page().find('[aria-label="Editar la reseña de Cálculo"]').attributes('href')).toBe('/mis-resenas/r1/editar')
  expect(link(page(), 'Cálculo').attributes('href')).toBe('/professors/p1?asignatura=ps1')
})

it('borrar pide confirmación, y si falla se dice', async () => {
  await open()
  server.on('DELETE /api/reviews/r1', reply(null, 500))
  await page().find('[aria-label="Borrar la reseña de Cálculo"]').trigger('click')
  expect(pageText()).toContain('podrás escribir otra')
  await click(page(), 'Conservarla')
  expect(server.callsTo('DELETE /api/reviews/r1')).toHaveLength(0)
  await page().find('[aria-label="Borrar la reseña de Cálculo"]').trigger('click')
  await click(page(), 'Borrar reseña')
  expect(pageText()).toContain('No se ha podido borrar.')
  server.on('DELETE /api/reviews/r1', reply(null, 204))
  await click(page(), 'Borrar reseña')
  expect(pageText()).toContain('Tu reseña de Cálculo está borrada')
  expect(page().findAll('h2').map((h) => h.text())).toEqual(['Física'])
  expect(document.activeElement?.tagName).toBe('H1')
})

it('de una retirada no se promete poder escribir otra', async () => {
  await open()
  await page().find('[aria-label="Borrar la reseña de Física"]').trigger('click')
  expect(pageText()).toContain('no podrás escribir otra')
  await page().find('[aria-label=Cerrar]').trigger('click')
})

it('vacía y con fallo', async () => {
  server.on(LIST, networkError())
  await open()
  server.on(LIST, reply(collection([])))
  await click(page(), 'Volver a intentarlo')
  expect(pageText()).toContain('Todavía no hay ninguna')
})
