/** Lleva el foco al primer campo con error. En un grupo de opciones, a la primera. */
export function focusFirstError(form: HTMLElement | null | undefined): void {
  const field = form?.querySelector<HTMLElement>('[aria-invalid="true"]')
  const target = field?.matches('input, select, textarea') ? field : field?.querySelector<HTMLElement>('input')
  target?.focus()
}
