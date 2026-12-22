import { flushPromises, type DOMWrapper } from '@vue/test-utils'
import type { Account, AdminReview, DataRequest } from '../../src/types/admin'
import { dataRequest as base, ownReview } from './fixtures'
import { button, click, page } from './mount'

export const adminReview = (o: Partial<AdminReview> = {}): AdminReview => ({
  ...ownReview(), author: { id: 'a1', reviewCount: 4, isBanned: false }, ...o,
})
export const account = (o: Partial<Account> = {}): Account => ({
  id: 'a1', university: { name: 'Universidad de Prueba', acronym: 'UDP' }, isVerified: true, isBanned: false, reviewCount: 4, ...o,
})
export const request = (o: Partial<DataRequest> = {}): DataRequest => ({ ...base(), createdAt: '2026-05-31T12:00:00+00:00', ...o })

/** La fila (li) con ese nombre accesible. */
export function row(name: string): DOMWrapper<Element> {
  const found = page().findAll('li').find((l) => l.attributes('aria-label') === name)
  if (!found) throw new Error(`No hay fila "${name}"`)
  return found
}
export const dialog = () => page().find('[role=dialog]')
export const outcome = () => page().findAll('[role=status]').map((e) => e.text()).join(' ')
export const labels = (root: DOMWrapper<Element>) => root.findAll('button').map((b) => b.text())

/** Pulsa y, si pregunta, confirma con el mismo botón dentro del diálogo. */
export async function confirmed(root: DOMWrapper<Element>, name: string): Promise<string> {
  await click(root, name)
  const text = dialog().text()
  await button(dialog(), name).trigger('click')
  await flushPromises()
  await flushPromises()
  return text
}

/** jsdom no trae ResizeObserver ni scrollIntoView, que usa Reka en los diálogos. */
export function stubDialogs(): void {
  globalThis.ResizeObserver = class { observe() {} unobserve() {} disconnect() {} }
  Element.prototype.scrollIntoView = () => {}
}
