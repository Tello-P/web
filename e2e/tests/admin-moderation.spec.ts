import { test, expect } from '../support/fixtures'
import { ADMIN } from '../support/env'
import type { Resource } from '../support/api'
import { during, openAs, row } from '../support/ui'

const report = (target: Record<string, string>, extra: Record<string, string> = {}) => ({
  reason: 'spam',
  ...target,
  ...extra,
})

test.describe('Cola de moderación', () => {
  test('aprobar publica al profesor', async ({ page, make }) => {
    const professor = await make.professor((await make.student()).api)
    await openAs(page, ADMIN, '/admin/moderation')
    const item = row(page, professor.fullName)
    await expect(item).toContainText('pending')
    await item.getByRole('button', { name: 'Aprobar' }).click()
    await expect(page.getByText(professor.fullName)).toHaveCount(0)
    expect((await make.getProfessor(professor.id)).status).toBe('published')
  })

  test('rechazar lo deja fuera del público', async ({ page, make }) => {
    const professor = await make.professor((await make.student()).api)
    await openAs(page, ADMIN, '/admin/moderation')
    await row(page, professor.fullName).getByRole('button', { name: 'Rechazar' }).click()
    await expect(page.getByText(professor.fullName)).toHaveCount(0)
    expect((await make.getProfessor(professor.id)).status).toBe('rejected')
    expect((await make.anonymous.raw('GET', `/api/professors/${professor.id}`)).status()).toBe(404)
  })

  test('lo denunciado sale marcado y antes que lo pendiente', async ({ make }) => {
    const student = await make.student()
    const [reported, pending] = await Promise.all([make.professor(), make.professor(student.api)])
    await student.api.json('POST', '/api/reports', report({ professor: reported['@id'] }))
    const queue = await make.admin.list<{ id: string; reported: boolean }>('/api/admin/moderation')
    const ids = queue.map((i) => i.id)
    expect(queue.find((i) => i.id === reported.id)?.reported).toBe(true)
    expect(queue.find((i) => i.id === pending.id)?.reported).toBe(false)
    expect(ids.indexOf(reported.id)).toBeLessThan(ids.indexOf(pending.id))
  })

  test('confirmar (dismiss) un profesor denunciado lo mantiene publicado', async ({ page, make }) => {
    const professor = await make.professor()
    await (await make.student()).api.json('POST', '/api/reports', report({ professor: professor['@id'] }))
    await openAs(page, ADMIN, '/admin/moderation')
    const item = row(page, professor.fullName)
    await expect(item).toContainText('Denunciado')
    const res = await during(page, 'POST', /\/moderate$/, () => item.getByRole('button', { name: 'Confirmar' }).click())
    expect(res.status()).toBe(200)
    expect((await make.getProfessor(professor.id)).status).toBe('published')
  })

  test('un profesor denunciado y confirmado sale de la cola', async ({ page, make }) => {
    const professor = await make.professor()
    await (await make.student()).api.json('POST', '/api/reports', report({ professor: professor['@id'] }))
    await openAs(page, ADMIN, '/admin/moderation')
    await during(page, 'POST', /\/moderate$/, () =>
      row(page, professor.fullName).getByRole('button', { name: 'Confirmar' }).click(),
    )
    const queue = await make.admin.list<{ id: string }>('/api/admin/moderation')
    test.fail(true, 'BUG: moderar desde la cola no resuelve la denuncia; el elemento reaparece siempre')
    expect(queue.map((i) => i.id)).not.toContain(professor.id)
  })

  test('ocultar una reseña denunciada la retira de la media y restaurarla la devuelve', async ({ page, make }) => {
    const { professor, link } = await make.course()
    const [author, reporter] = await Promise.all([make.student(), make.student()])
    const review = await make.review(author, link)
    await reporter.api.json('POST', '/api/reports', report({ review: `/api/reviews/${review.id}` }))
    await openAs(page, ADMIN, '/admin/moderation')
    const item = row(page, `Reseña de ${author.username} sobre ${professor.fullName}`)

    await during(page, 'POST', /\/moderate$/, () => item.getByRole('button', { name: 'Ocultar' }).click())
    await expect(item).toContainText('hidden')
    expect(await make.reviewsOf(professor)).toEqual([])
    expect((await make.getProfessor(professor.id)).reviewCount).toBe(0)

    await during(page, 'POST', /\/moderate$/, () => item.getByRole('button', { name: 'Restaurar' }).click())
    await expect(item).toContainText('published')
    expect(await make.reviewsOf(professor)).toHaveLength(1)
    expect(await make.getProfessor(professor.id)).toMatchObject({ reviewCount: 1, globalRatingCache: 8 })
  })
})

test.describe('Denuncias', () => {
  test('confirmar oculta al profesor denunciado', async ({ page, make }) => {
    const professor = await make.professor()
    const student = await make.student()
    const created = await student.api.json<Resource>('POST', '/api/reports', report({ professor: professor['@id'] }))
    await openAs(page, ADMIN, '/admin/reports')
    const item = row(page, professor.id)
    await expect(item).toContainText('Pendiente')
    await item.getByRole('button', { name: 'Confirmar' }).click()
    await expect(page.locator('li').filter({ hasText: professor.id })).toContainText('Resuelto')
    expect((await make.getProfessor(professor.id)).status).toBe('hidden')
    expect((await make.anonymous.raw('GET', `/api/professors/${professor.id}`)).status()).toBe(404)
    // Estado final.
    const again = await make.admin.raw('POST', `/api/reports/${created.id}/resolve`, { action: 'dismiss' })
    expect(again.status()).toBe(409)
  })

  test('desestimar lo deja como estaba', async ({ page, make }) => {
    const { professor, link } = await make.course()
    const [author, reporter] = await Promise.all([make.student(), make.student()])
    const review = await make.review(author, link)
    await reporter.api.json(
      'POST',
      '/api/reports',
      report({ review: `/api/reviews/${review.id}` }, { reason: 'otro', reasonOtherText: `Nota ${review.id}` }),
    )
    await openAs(page, ADMIN, '/admin/reports')
    await row(page, `Nota ${review.id}`).getByRole('button', { name: 'Desestimar' }).click()
    await expect(page.locator('li').filter({ hasText: `Nota ${review.id}` })).toContainText('Desestimado')
    expect(await make.reviewsOf(professor)).toHaveLength(1)
  })
})
