const SITE = 'DocentRate'

/** Título de la pestaña. Las vistas con datos lo afinan al cargarlos. */
export function setPageTitle(title?: string): void {
  document.title = title ? `${title} · ${SITE}` : SITE
}

/** `noindex` mientras dure la página: fichas de personas y pantallas privadas. */
export function setNoIndex(on: boolean): void {
  let tag = document.head.querySelector<HTMLMetaElement>('meta[name=robots]')
  if (!on) return tag?.remove()
  if (!tag) {
    tag = document.createElement('meta')
    tag.name = 'robots'
    document.head.append(tag)
  }
  tag.content = 'noindex, nofollow'
}

/** Lleva el foco al título: sin recargar, un lector de pantalla no sabría que ha cambiado la página. */
export function focusHeading(): void {
  const target = document.querySelector<HTMLElement>('main h1') ?? document.querySelector<HTMLElement>('main')
  if (!target) return
  if (!target.hasAttribute('tabindex')) target.setAttribute('tabindex', '-1')
  target.focus({ preventScroll: true })
}

/** Espera a que la página, que se carga por partes, tenga altura para volver a `top`. */
export function whenTall(top: number, patience = 1500): Promise<void> {
  return new Promise((resolve) => {
    const start = performance.now()
    const check = () => {
      const enough = document.documentElement.scrollHeight >= top + window.innerHeight
      if (enough || performance.now() - start > patience) resolve()
      else setTimeout(check, 50)
    }
    check()
  })
}
