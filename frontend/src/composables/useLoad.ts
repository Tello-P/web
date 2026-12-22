import { ref, type Ref } from 'vue'
import { adminError } from '../utils/admin'

/**
 * Datos de una página de administración. `reload` no lanza nunca ni vacía lo que
 * ya se ve: se llama al terminar una acción que ya se ha hecho.
 */
export function useLoad<T>(fetch: () => Promise<T>, failure: string) {
  const data = ref(null) as Ref<T | null>
  const loading = ref(false)
  const error = ref('')
  let run = 0

  async function reload(): Promise<void> {
    const id = ++run
    loading.value = true
    try {
      const found = await fetch()
      if (id !== run) return
      data.value = found
      error.value = ''
    } catch (e) {
      if (id === run) error.value = adminError(e, failure)
    } finally {
      if (id === run) loading.value = false
    }
  }

  return { data, loading, error, reload }
}
