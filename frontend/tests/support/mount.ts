import type { Component } from 'vue'
import { getActivePinia, type Pinia } from 'pinia'
import { createMemoryHistory, createRouter, type RouteRecordRaw } from 'vue-router'
import { DOMWrapper, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import appRouter from '../../src/router'
import { signIn, type Session } from './session'

/** Rutas reales (path y nombre) con vistas vacías y sin guards. */
export function stubRouter() {
  const routes = appRouter.getRoutes().map((r) => ({
    path: r.path, name: r.name, component: { render: () => null },
  })) as RouteRecordRaw[]
  return createRouter({ history: createMemoryHistory(), routes })
}

export async function mountView(
  view: Component,
  { path = '/', session = 'anon', props = {} }: { path?: string; session?: Session; props?: Record<string, unknown> } = {},
) {
  signIn(session)
  const router = stubRouter()
  await router.push(path)
  // attachTo: sin estar en el documento, pulsar un submit no envía el formulario.
  const wrapper = mount(view, {
    props,
    attachTo: document.body,
    global: { plugins: [getActivePinia() as Pinia, router] },
  })
  await flushPromises()
  return { wrapper, router }
}

type Root = VueWrapper | DOMWrapper<Element>
type Matcher = string | RegExp

const matches = (text: string, m: Matcher) => (typeof m === 'string' ? text === m : m.test(text))
const clean = (s: string) => s.replace(/\s+/g, ' ').trim()

/** Lo que se ve en toda la página, incluidos los diálogos teletransportados. */
export const page = () => new DOMWrapper(document.body)
export const pageText = () => clean(document.body.textContent ?? '')

export function buttons(root: Root, name: Matcher) {
  return root.findAll('button').filter((b) => matches(clean(b.text()), name))
}

export function button(root: Root, name: Matcher) {
  const found = buttons(root, name)
  if (found.length === 0) throw new Error(`No hay botón "${name}"`)
  return found[0]
}

export function link(root: Root, name: Matcher) {
  const found = root.findAll('a').find((a) => matches(clean(a.text()), name))
  if (!found) throw new Error(`No hay enlace "${name}"`)
  return found
}

/**
 * Control asociado a una etiqueta. Usa la asociación HTML si existe; si no,
 * el control que comparte contenedor con el <label>.
 */
export function field(root: Root, label: Matcher, index = 0) {
  const labels = root.findAll('label').filter((l) => matches(clean(l.text()).replace(/ \*$/, ''), label))
  const el = labels[index]?.element as HTMLLabelElement | undefined
  const control = el?.control ?? el?.parentElement?.querySelector('input, select, textarea')
  if (!control) throw new Error(`No hay campo "${label}"`)
  return new DOMWrapper(control as HTMLInputElement)
}

export function options(select: DOMWrapper<Element>): string[] {
  return select.findAll('option').map((o) => clean(o.text()))
}

export async function click(root: Root, name: Matcher): Promise<void> {
  await button(root, name).trigger('click')
  await flushPromises()
}

export async function fill(root: Root, label: Matcher, value: string | number, index = 0): Promise<void> {
  await field(root, label, index).setValue(value)
  await flushPromises()
}

/** Botón `name` más cercano al texto `question` (preguntas Sí/No, notas 1-10). */
export function answerButton(root: Root, question: string, name: string) {
  const caption = root.findAll('span, p, legend, label')
    .find((e) => clean(e.text()).replace(/ \*$/, '') === question)
  if (!caption) throw new Error(`No hay pregunta "${question}"`)
  for (let el = caption.element.parentElement; el; el = el.parentElement) {
    const found = buttons(new DOMWrapper(el), name)
    if (found.length > 0) return found[0]
  }
  throw new Error(`"${question}" no tiene botón "${name}"`)
}

export async function answer(root: Root, question: string, name: string): Promise<void> {
  await answerButton(root, question, name).trigger('click')
}
