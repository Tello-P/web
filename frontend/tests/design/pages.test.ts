import { describe, expect, it } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import ComponentsPage from '../../src/dev/diseno/ComponentsPage.vue'
import ProfessorPage from '../../src/dev/diseno/ProfessorPage.vue'
import { designRoutes } from '../../src/dev/diseno/routes'
import { button, click, field, mountView, page, pageText } from '../support/mount'

describe('/_diseno', () => {
  it('cada ruta carga su pantalla', async () => {
    const views = designRoutes.filter((r) => r.component)
    for (const r of views) expect(await (r.component as () => Promise<{ default: unknown }>)()).toHaveProperty('default')
    expect(views).toHaveLength(2)
  })

  it('ficha: ampliar, votar, filtrar y denunciar', async () => {
    const { wrapper } = await mountView(ProfessorPage, { path: '/_diseno/docente?asignatura=ps2&denuncias' })
    const panel = () => wrapper.find('[role=tabpanel][data-state=active]')
    expect(panel().find('h2').text()).toBe('Métodos numéricos')
    await click(panel(), /^Ver 7/)
    expect(panel().text()).toContain('Has visto las 12')
    const useful = panel().find('[aria-pressed=false]')
    const before = useful.text()
    await useful.trigger('click')
    expect(panel().find('[aria-pressed=true]').text()).not.toBe(before)
    await panel().find('[aria-pressed=true]').trigger('click')
    await field(panel(), 'Ordenar por').setValue('recent')
    await wrapper.findAll('[role=tab]')[3].trigger('mousedown', { button: 0 })
    await flushPromises()
    await field(panel(), 'Asignatura').setValue('s2')
    expect(panel().text()).toContain('Ves 5 de 12')
    await click(panel(), 'Denunciar')
    expect(pageText()).toContain('Sobre una reseña.')
    await page().find('input[value=other]').setValue()
    await field(page(), 'Qué has visto').setValue('Repetida')
    await button(page(), 'Enviar aviso').trigger('submit')
    expect(pageText()).toContain('Recibido, lo estamos revisando')
    await click(page(), 'Volver a la ficha')
    await click(wrapper, 'Avísanos')
    expect(pageText()).toContain('Sobre la ficha de Elena Vidal Montoro.')
  })

  it('hoja de componentes completa, con sus diálogos', async () => {
    const { wrapper } = await mountView(ComponentsPage)
    expect(wrapper.findAll('section > h2').length).toBeGreaterThan(14)
    await click(wrapper, 'Fallo al enviar')
    expect(page().find('[role=dialog] [role=alert]').exists()).toBe(true)
    await page().find('[role=dialog] input[value=wrong_data]').setValue()
    await button(page(), 'Enviar aviso').trigger('submit')
    await click(page(), 'Volver a la ficha')
    await click(wrapper, 'Confirmación')
    await click(page(), 'Volver a la ficha')
    await click(wrapper, 'Avisar de un error')
    expect(pageText()).toContain('¿Qué está mal?')
  })
})
