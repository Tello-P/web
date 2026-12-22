import { describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import type { DOMWrapper } from '@vue/test-utils'
import AppShell from '../../src/components/layout/AppShell.vue'
import SiteHeader from '../../src/components/layout/SiteHeader.vue'
import ProfessorReport from '../../src/components/professor/ProfessorReport.vue'
import AnswerSummary from '../../src/components/ratings/AnswerSummary.vue'
import CalculationDialog from '../../src/components/ratings/CalculationDialog.vue'
import DotPlot from '../../src/components/ratings/DotPlot.vue'
import ProvenanceLine from '../../src/components/ratings/ProvenanceLine.vue'
import ReplyNote from '../../src/components/ratings/ReplyNote.vue'
import ReportedNotice from '../../src/components/ratings/ReportedNotice.vue'
import ReviewProgress from '../../src/components/ratings/ReviewProgress.vue'
import ReportDialog from '../../src/components/review/ReportDialog.vue'
import ReviewForm from '../../src/components/review/ReviewForm.vue'
import ReviewList from '../../src/components/review/ReviewList.vue'
import ReviewRow from '../../src/components/review/ReviewRow.vue'
import SearchBox from '../../src/components/search/SearchBox.vue'
import BaseButton from '../../src/components/ui/BaseButton.vue'
import ScaleField from '../../src/components/ui/ScaleField.vue'
import TagPicker from '../../src/components/ui/TagPicker.vue'
import TextField from '../../src/components/ui/TextField.vue'
import YesNoField from '../../src/components/ui/YesNoField.vue'
import type { ProfessorSummary, PublicReview } from '../../src/types/ratings'
import { reportedSummary, summary } from '../../src/dev/diseno/mock'
import { button, buttons, click, field, link, mountView, page, pageText } from '../support/mount'

const at = async (component: Parameters<typeof mountView>[0], props: Record<string, unknown> = {}) => (await mountView(component, { props })).wrapper
const squash = (s: string) => s.replace(/\s+/g, ' ').trim()
const NOTICE = 'Alguien ha denunciado este contenido. Puede contener errores.'
const review: PublicReview = {
  publicId: 'r1', professorSubject: 'ps1', subject: { id: 's1', name: 'Cálculo I' }, academicYear: 2025,
  scoreGlobal: 8, scoreDifficulty: 6, scoreWorkload: 7, explainsWell: true, gradesQuickly: false, hasPartialExams: null,
  attendance: 'counts', tags: [{ id: 't1', name: 'Teoría densa' }], likeCount: 4,
}

describe('escala del 1 al 10', () => {
  it('nace sin nada elegido y es un solo grupo de radios con nombre', async () => {
    const w = await at(ScaleField, { label: 'Dificultad', low: 'Muy fácil', high: 'Muy difícil' })
    const radios = w.findAll('input[type=radio]')
    expect(radios).toHaveLength(10)
    expect(radios.some((r) => (r.element as HTMLInputElement).checked)).toBe(false)
    expect(new Set(radios.map((r) => r.attributes('name'))).size).toBe(1)
    const group = w.find('[role=radiogroup]')
    expect(document.getElementById(group.attributes('aria-labelledby')!)?.textContent).toBe('Dificultad')
    expect(w.text()).toContain('Sin elegir')
  })
  it('emite un número y enlaza el error', async () => {
    const w = await at(ScaleField, { label: 'Dificultad', low: 'a', high: 'b', error: 'Elige una nota.' })
    await w.findAll('input')[7].setValue()
    expect(w.emitted('update:modelValue')).toEqual([[8]])
    const ids = w.find('[role=radiogroup]').attributes('aria-describedby')!.split(' ')
    expect(ids.map((i) => document.getElementById(i)?.textContent).join(' ')).toContain('Elige una nota.')
  })
})

describe('preguntas opcionales', () => {
  it('vacío se dice «Sin contestar» y la respuesta se puede quitar', async () => {
    const w = await at(YesNoField, { label: '¿Hay parciales?' })
    expect(w.text()).toContain('Sin contestar')
    await w.findAll('input')[1].setValue()
    await w.setProps({ modelValue: false })
    expect(w.text()).not.toContain('Sin contestar')
    await w.find('button').trigger('click')
    expect(w.emitted('update:modelValue')).toEqual([[false], [null]])
  })
  it('con cinco etiquetas las demás se bloquean y se explica', async () => {
    const options = Array.from({ length: 7 }, (_, i) => ({ id: `t${i}`, name: `Etiqueta ${i}` }))
    const w = await at(TagPicker, { label: 'Etiquetas', options, modelValue: ['t0', 't1', 't2', 't3', 't4'] })
    expect(w.findAll('input:disabled')).toHaveLength(2)
    expect(w.text()).toContain('Has elegido 5, el máximo.')
    await w.findAll('input')[0].setValue(false)
    expect(w.emitted('update:modelValue')![0]).toEqual([['t1', 't2', 't3', 't4']])
  })
})

describe('controles básicos', () => {
  it('un botón que está enviando no se pulsa dos veces', async () => {
    const onClick = vi.fn()
    const w = await at(BaseButton, { loading: true, onClick })
    await w.trigger('click')
    expect(onClick).not.toHaveBeenCalled()
    await w.setProps({ loading: false })
    await w.trigger('click')
    expect(onClick).toHaveBeenCalledOnce()
  })
  it('el campo enlaza etiqueta, ayuda y error', async () => {
    const w = await at(TextField, { label: 'Correo', hint: 'No se publica.', error: 'Usa el de la universidad.' })
    const input = field(w, 'Correo')
    await input.setValue('a@b.es')
    expect(w.emitted('update:modelValue')).toEqual([['a@b.es']])
    expect(input.attributes('aria-invalid')).toBe('true')
    expect(input.attributes('aria-describedby')!.split(' ').map((i) => document.getElementById(i)?.textContent?.trim())).toEqual(['No se publica.', 'Usa el de la universidad.'])
  })
})

describe('datos', () => {
  it('un punto por estudiante, y el reparto también en texto', async () => {
    const w = await at(DotPlot, { distribution: [0, 0, 0, 1, 1, 2, 3, 3, 1, 1], average: 7.1, low: 'Baja', high: 'Alta' })
    expect(w.findAll('.dot')).toHaveLength(12)
    expect(w.findAll('li').map((l) => squash(l.text()))).toEqual(['Nota 4: 1 estudiante', 'Nota 5: 1 estudiante', 'Nota 6: 2 estudiantes', 'Nota 7: 3 estudiantes', 'Nota 8: 3 estudiantes', 'Nota 9: 1 estudiante', 'Nota 10: 1 estudiante', 'Media: 7,1'])
  })
  it.each([[14, '14px'], [15, '12px'], [40, '8px']])('con %i en una columna el punto mide %s', async (n, size) => {
    const w = await at(DotPlot, { distribution: [0, 0, 0, 0, 0, 0, 0, n, 0, 0], low: 'a', high: 'b' })
    expect(w.find('[aria-hidden]').attributes('style')).toContain(size)
    expect(w.findAll('.dot')).toHaveLength(n)
  })
  it('procedencia: al sumar asignaturas cuenta reseñas', async () => {
    expect(squash((await at(ProvenanceLine, { count: 1, years: { from: 2025, to: 2025 } })).text())).toBe('1 estudiante verificado, curso 2025‑26')
    expect(squash((await at(ProvenanceLine, { count: 52, combined: true })).text())).toBe('52 reseñas de estudiantes verificados')
  })
  it.each([
    [{ yes: 8, no: 2 }, '8 de 10 dicen que explica bien'], [{ yes: 1, no: 6 }, '1 de 7 dice que explica bien'],
    [{ yes: 2, no: 0 }, 'Explica bien: solo 2 respuestas, aún no se resume'], [{ yes: 0, no: 0 }, 'Explica bien: nadie ha contestado'],
  ])('respuestas %j', async (n, text) => {
    expect(squash((await at(AnswerSummary, { answer: { key: 'explainsWell', ...n } })).text())).toBe(text)
  })
  it.each([[0, '0 de 5: faltan 5'], [3, '3 de 5: faltan 2'], [4, '4 de 5: falta 1'], [5, '5 de 5']])('camino a cinco con %i', async (count, text) => {
    const w = await at(ReviewProgress, { count, mine: count > 0 })
    expect(squash(w.text())).toBe(text)
    expect(w.findAll('.dot-missing')).toHaveLength(5 - count)
    expect(w.findAll('.dot-you')).toHaveLength(count ? 1 : 0)
  })
})

describe('de dónde salen los números', () => {
  it('se explica y se cierra', async () => {
    const w = await at(CalculationDialog, { min: 5 })
    await click(w, '¿De dónde salen estos números?')
    expect(page().find('[role=dialog]').text()).toContain('Hasta que una asignatura reúne 5 reseñas')
    await page().find('[aria-label=Cerrar]').trigger('click')
    await flushPromises()
    expect(page().find('[role=dialog]').exists()).toBe(false)
  })
})

describe('respuesta del docente', () => {
  it('es texto plano, con fecha e identidad', async () => {
    const w = await at(ReplyNote, { reply: { text: 'Hola.\n\n<b>Adiós</b>', date: '2026-12-02' }, professor: 'Ana Gil' })
    expect(w.text()).toContain('Respuesta de Ana Gil')
    expect(w.text()).toContain('Identidad comprobada')
    expect(w.text()).toContain('2 de diciembre de 2026')
    expect(w.text()).toContain('<b>Adiós</b>')
    expect(w.find('b').exists()).toBe(false)
    expect(w.find('button').exists()).toBe(false)
  })
  it('solo se pliega si es muy larga', async () => {
    const w = await at(ReplyNote, { reply: { text: 'a '.repeat(400), date: '2026-12-02' }, professor: 'Ana Gil' })
    await click(w, 'Leer la respuesta completa')
    expect(button(w, 'Mostrar menos').attributes('aria-expanded')).toBe('true')
  })
})

describe('reseña', () => {
  it('enseña curso, notas y solo lo contestado, sin autor ni fecha', async () => {
    const w = await at(ReviewRow, { review })
    const text = squash(w.text())
    expect(text).toContain('Curso 2025‑26')
    expect(w.findAll('.sr-only').map((s) => s.element.parentElement!.textContent)).toEqual(['8 de 10', '6 de 10', '7 de 10'])
    expect(w.find('dl').text().replace(/\s+/g, '')).toBe('SíexplicacionesclarasNocorreccionesrápidasAsistenciacuentaparalanota')
    expect(text).not.toContain('parciales')
    expect(text).not.toContain(NOTICE)
    expect(w.find('time').exists()).toBe(false)
  })
  it('sin respuestas no deja huecos', async () => {
    const w = await at(ReviewRow, { review: { ...review, explainsWell: null, gradesQuickly: undefined, attendance: null, tags: [], likeCount: 0 }, showSubject: true })
    expect(w.find('dl').exists()).toBe(false)
    expect(w.text()).toContain('Cálculo I')
    expect(squash(button(w, 'Útil').text())).toBe('Útil')
  })
  it('útil y denunciar', async () => {
    const w = await at(ReviewRow, { review: { ...review, likedByMe: true, reported: true } })
    const useful = button(w, /^Útil/)
    expect(useful.attributes('aria-pressed')).toBe('true')
    await useful.trigger('click')
    await click(w, 'Denunciar')
    expect(Object.keys(w.emitted())).toEqual(expect.arrayContaining(['useful', 'report']))
    expect(w.text()).toContain(NOTICE)
  })
  it('la propia se edita, y ni se vota ni se denuncia', async () => {
    const w = await at(ReviewRow, { review: { ...review, mine: true } })
    expect(buttons(w, /./).map((b) => b.text())).toEqual(['Editar'])
    expect(w.text()).toContain('Tu reseña')
    await click(w, 'Editar')
    expect(w.emitted('edit')).toHaveLength(1)
  })
  it('en la vista previa no hay acciones', async () => {
    expect((await at(ReviewRow, { review, preview: true })).findAll('button')).toHaveLength(0)
  })
})

describe('lista de reseñas', () => {
  const some = (n: number) => Array.from({ length: n }, (_, i) => ({ ...review, publicId: `r${i}` }))
  it('al ampliar, el foco pasa a la primera nueva', async () => {
    const w = await at(ReviewList, { reviews: some(2), total: 4 })
    expect(w.text()).toContain('Ves 2 de 4')
    await button(w, 'Ver 2 más').trigger('click')
    await w.setProps({ reviews: some(4) })
    await flushPromises()
    expect(w.emitted('more')).toHaveLength(1)
    expect(w.text()).toContain('Has visto las 4')
    expect(document.activeElement).toBe(w.findAll('ol > li')[2].element)
  })
  it('ordena, filtra por asignatura y avisa de cada acción', async () => {
    const mine = { ...review, publicId: 'mine', mine: true }
    const w = await at(ReviewList, { reviews: [...some(1), mine], total: 2, subjects: [{ id: 's1', name: 'Cálculo I' }, { id: 's2', name: 'Álgebra' }] })
    await field(w, 'Ordenar por').setValue('recent')
    await field(w, 'Asignatura').setValue('s2')
    await button(w, /^Útil/).trigger('click')
    await click(w, 'Denunciar')
    await click(w, 'Editar')
    expect(w.emitted('update:sort')).toEqual([['recent']])
    expect(w.emitted('update:subject')).toEqual([['s2']])
    expect(w.emitted('edit')).toEqual([[mine]])
    expect([w.emitted('useful'), w.emitted('report')].map((e) => (e![0] as [PublicReview])[0].publicId)).toEqual(['r0', 'r0'])
  })
})

describe('contenido denunciado', () => {
  it.each(['page', 'subject', 'review'])('nivel %s: mismo aviso, con icono y sin hablar del docente', async (level) => {
    const w = await at(ReportedNotice, { level })
    expect(w.text()).toContain(NOTICE)
    expect(w.find('svg').exists()).toBe(true)
    expect(w.text()).not.toMatch(/docente|profesor/)
    expect(w.html()).not.toContain('fault')
  })
})

describe('denunciar', () => {
  it('pide motivo, y texto y correo cuando es ilegal', async () => {
    const w = await at(ReportDialog, { open: true, about: 'la ficha' })
    await button(page(), 'Enviar aviso').trigger('submit')
    expect(pageText()).toContain('Elige un motivo.')
    await page().find('input[value=illegal]').setValue()
    expect(pageText()).toContain('Cuéntanos qué has visto')
    expect(pageText()).toContain('Escribe un correo')
    await field(page(), 'Qué has visto').setValue(' Una cosa ')
    await field(page(), 'Tu correo').setValue('ana@b.es')
    await button(page(), 'Enviar aviso').trigger('submit')
    expect(w.emitted('submit')).toEqual([[{ reason: 'illegal', honeypot: '', reasonOtherText: 'Una cosa', contactEmail: 'ana@b.es' }, null]])
  })
  it('para un dato equivocado basta el motivo; luego confirma y se cierra', async () => {
    const w = await at(ReportDialog, { open: false, about: 'una reseña' })
    await w.setProps({ open: true })
    await page().find('input[value=wrong_data]').setValue()
    await button(page(), 'Enviar aviso').trigger('submit')
    expect(w.emitted('submit')).toEqual([[{ reason: 'wrong_data', honeypot: '' }, null]])
    await w.setProps({ status: 'error' })
    expect(page().find('[role=alert]').text()).toContain('Lo que has escrito sigue aquí')
    await w.setProps({ status: 'done' })
    expect(pageText()).toContain('Recibido, lo estamos revisando')
    await click(page(), 'Volver a la ficha')
    expect(w.emitted('update:open')).toEqual([[false]])
  })
})

describe('ficha', () => {
  const professor = { id: 'p1', fullName: 'Elena Vidal Montoro' }
  const mount = async (data: ProfessorSummary) => (await mountView(ProfessorReport, { props: { professor, summary: data, reviewTo: () => '/' } })).wrapper
  const panel = (w: DOMWrapper<Element> | Awaited<ReturnType<typeof mount>>) => w.find('[role=tabpanel][data-state=active]')

  it('abre la asignatura con más reseñas y deja el conjunto al final', async () => {
    const w = await mount(summary)
    expect(w.findAll('[role=tab]').map((t) => t.find('span').text())).toEqual(['Cálculo I', 'Métodos numéricos', 'Geometría diferencial', 'En conjunto'])
    expect(panel(w).find('h2').text()).toBe('Cálculo I')
    expect(panel(w).text()).toContain('Grado en Matemáticas, primer curso')
    expect(w.text()).not.toContain(NOTICE)
  })
  it('por debajo de cinco no hay nota ni respuestas, pero sí réplica', async () => {
    const w = await mount(reportedSummary)
    await w.findAll('[role=tab]')[2].trigger('mousedown', { button: 0 })
    await flushPromises()
    const p = panel(w)
    expect(p.text()).toContain('3 de 5: faltan 2')
    expect(p.find('figure').exists()).toBe(false)
    expect(p.text()).toContain('Respuesta de Elena Vidal Montoro')
    expect(w.emitted('update:tab')).toEqual([['/api/professor_subjects/ps3']])
  })
  it('avisa de denuncias en la página y en la asignatura', async () => {
    const w = await mount(reportedSummary)
    expect(squash(w.text()).split(NOTICE)).toHaveLength(3)
  })
  it('en móvil «En clase» sale abierto y lo demás se despliega', async () => {
    const w = await mount(summary)
    const toggles = panel(w).findAll('h3 button[aria-expanded]')
    expect(toggles.map((t) => [t.text(), t.attributes('aria-expanded')])).toEqual([['En clase', 'true'], ['En la evaluación', 'false'], ['Ir a clase', 'false']])
    for (const t of toggles) {
      await t.trigger('click')
      expect(document.getElementById(t.attributes('aria-controls')!)?.tagName).toBe('UL')
    }
    expect(toggles.map((t) => t.attributes('aria-expanded'))).toEqual(['false', 'true', 'true'])
  })
  it('de las etiquetas, solo las seis que más se repiten', async () => {
    const s = summary.subjects[0]
    if (!s.published) throw new Error('mock')
    const w = await mount({ minReviews: 5, subjects: [{ ...s, tags: Array.from({ length: 9 }, (_, i) => ({ id: `t${i}`, name: `Etiqueta ${i}`, count: 9 - i })) }] })
    expect(w.findAll('li').filter((l) => l.text().startsWith('Etiqueta'))).toHaveLength(6)
  })
  it('siempre se puede avisar de un error', async () => {
    const w = await mount(summary)
    await click(w, 'Avísanos')
    expect(w.emitted('report')).toHaveLength(1)
  })
  it('sin asignaturas lo dice; con una publicada no hay conjunto', async () => {
    expect((await mount({ minReviews: 5, subjects: [] })).text()).toContain('Aún no tiene asignaturas')
    const one = await mount({ ...summary, subjects: summary.subjects.slice(0, 1) })
    expect(one.findAll('[role=tab]')).toHaveLength(1)
  })
  it('sin respuestas ni etiquetas suficientes, esas secciones no salen', async () => {
    const s = summary.subjects[0]
    if (!s.published) throw new Error('mock')
    const w = await mount({ minReviews: 5, subjects: [{ ...s, degree: { id: 'd', name: 'Física' }, subject: { id: 's', name: 'Óptica' }, questions: [], tags: [], attendance: { essential: 1, counts: 0, optional: 0 } }] })
    expect(w.findAll('h3').map((h) => h.text())).toEqual(['Valoración global', 'Dificultad', 'Carga de trabajo', 'Respuesta de Elena Vidal Montoro'])
    expect(panel(w).find('header p').text()).toBe('Física')
  })
})

describe('formulario de reseña', () => {
  const props = { professorSubject: 'ps1', subject: review.subject, tags: [{ id: 't1', name: 'Teoría densa' }] }
  const group = (w: Awaited<ReturnType<typeof at>>, name: string) =>
    w.findAll('[role=radiogroup]').find((g) => document.getElementById(g.attributes('aria-labelledby')!)?.textContent?.trim() === name)!
  const pick = (w: Awaited<ReturnType<typeof at>>, name: string, n: number) => group(w, name).findAll('input')[n].setValue()

  it('sin lo obligatorio no envía, explica qué falta y lleva el foco al primer fallo', async () => {
    const w = await at(ReviewForm, props)
    expect(w.text()).toContain('Falta: 3 notas, el curso y la declaración.')
    await w.trigger('submit')
    await flushPromises()
    expect(w.emitted('submit')).toBeUndefined()
    expect(w.text()).toContain('Elige una nota de dificultad.')
    expect(document.activeElement).toBe(group(w, 'Valoración global').find('input').element)
  })
  it('con tres notas, curso y declaración ya se publica, y lo no contestado va como null', async () => {
    const w = await at(ReviewForm, props)
    await pick(w, 'Valoración global', 7)
    await pick(w, 'Dificultad', 5)
    expect(w.text()).toContain('Falta: la carga, el curso')
    await pick(w, 'Carga de trabajo', 6)
    await pick(w, '¿Qué curso la hiciste?', 1)
    await w.find('input[type=checkbox]').setValue()
    expect(w.text()).toContain('Ya puedes publicar.')
    expect(w.find('aside').text()).toContain('Estudiante verificado')
    await w.trigger('submit')
    await pick(w, '¿Hace falta ir a clase?', 0)
    await w.findAll('input[type=checkbox]')[1].setValue()
    expect(w.find('aside').text()).toContain('Teoría densa')
    await w.trigger('submit')
    const [more] = w.emitted('submit')![1] as [Record<string, unknown>]
    expect(more).toMatchObject({ attendance: 'essential', tags: ['t1'] })
    const [sent] = w.emitted('submit')![0] as [Record<string, unknown>]
    expect(sent).toMatchObject({ professorSubject: 'ps1', scoreGlobal: 8, scoreDifficulty: 6, scoreWorkload: 7, attested: true, explainsWell: null, wrongAnswerPenalty: null, attendance: null, tags: [] })
  })
  it('la penalización solo se pregunta si es tipo test y se olvida al cambiar', async () => {
    const w = await at(ReviewForm, props)
    expect(group(w, '¿Los fallos del test restan?')).toBeUndefined()
    await pick(w, '¿El examen es tipo test?', 0)
    await pick(w, '¿Los fallos del test restan?', 0)
    await pick(w, '¿El examen es tipo test?', 1)
    await pick(w, '¿El examen es tipo test?', 0)
    expect(group(w, '¿Los fallos del test restan?').text()).toContain('Sin contestar')
  })
  it('enseña el error del servidor sin borrar nada', async () => {
    const w = await at(ReviewForm, { ...props, error: 'Ya reseñaste esta asignatura.', sending: true })
    expect(w.find('[role=alert]').text()).toContain('Ya reseñaste esta asignatura.')
    expect(button(w, 'Publicando').attributes('aria-disabled')).toBe('true')
  })
})

describe('buscador', () => {
  const hit = { id: 'p1', text: 'Elena Vidal', detail: 'Cálculo I', to: '/professors/p1' }
  const groups = [{ title: 'Docentes', hits: [hit] }, { title: 'Asignaturas', hits: [] }]
  it('lista por grupos, elige y no enseña notas', async () => {
    const w = await at(SearchBox, { label: 'Docente, asignatura o universidad', groups })
    await w.find('input').setValue('vid')
    await flushPromises()
    expect(w.findAll('[role=group]')).toHaveLength(1)
    expect(w.find('[role=status]').text()).toBe('1 resultado')
    await w.find('[role=option]').trigger('click')
    expect(w.emitted('select')).toEqual([[hit]])
  })
  it('sin resultados propone qué probar; cargando lo dice; vacío no envía', async () => {
    const w = await at(SearchBox, { label: 'Docente, asignatura o universidad', groups: [] })
    await w.trigger('submit')
    await w.find('input').setValue('zzz')
    await flushPromises()
    expect(w.text()).toContain('No hay nada con «zzz»')
    await w.setProps({ loading: true })
    expect(w.find('[role=status]').text()).toBe('Buscando…')
    await w.trigger('submit')
    expect(w.emitted('submit')).toEqual([['zzz']])
  })
})

describe('marco', () => {
  it('salta al contenido y avisa al salir', async () => {
    const w = await at(AppShell, { role: 'student' })
    expect(w.find(link(w, 'Saltar al contenido').attributes('href')!).element.tagName).toBe('MAIN')
    await click(w, 'Salir')
    expect(w.emitted('leave')).toHaveLength(1)
  })
})

describe('cabecera', () => {
  it('el menú móvil se abre y se cierra al navegar', async () => {
    const { wrapper, router } = await mountView(SiteHeader)
    await click(wrapper, 'Menú')
    const dialog = page().find('[role=dialog]')
    expect(link(dialog, 'Crear cuenta').attributes('href')).toBe('/register')
    await router.push('/browse')
    await flushPromises()
    expect(page().find('[role=dialog]').exists()).toBe(false)
  })
  it('con sesión ofrece salir', async () => {
    const w = await at(SiteHeader, { role: 'student' })
    await click(w, 'Salir')
    await click(w, 'Menú')
    await click(page().find('[role=dialog]'), 'Salir')
    expect(w.emitted('leave')).toHaveLength(2)
    expect(w.text()).not.toContain('Crear cuenta')
  })
})
