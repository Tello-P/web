import { inject, ref, type InjectionKey, type Ref } from 'vue'

export const OUTCOME: InjectionKey<Ref<string>> = Symbol('outcome')

/** En qué ha quedado la última acción: lo enseña AdminPage y borra los errores de las anteriores. */
export const useOutcome = () => inject(OUTCOME, () => ref(''), true)
