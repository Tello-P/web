import { ref, type Ref } from 'vue'
import { errorMessage } from '../utils/errors'

/**
 * Lista que se recarga según una clave. Si la clave cambia con una petición en
 * curso, la respuesta atrasada se descarta.
 */
export function useLatest<K, T>(fetch: (key: K) => Promise<T[]>, failure: string) {
  const items = ref([]) as Ref<T[]>
  const loading = ref(false)
  const error = ref('')
  let run = 0

  function clear(): void {
    run++
    items.value = []
    loading.value = false
    error.value = ''
  }

  async function load(key: K): Promise<void> {
    clear()
    const id = run
    loading.value = true
    try {
      const found = await fetch(key)
      if (id === run) items.value = found
    } catch (e) {
      if (id === run) error.value = errorMessage(e, failure)
    } finally {
      if (id === run) loading.value = false
    }
  }

  return { items, loading, error, load, clear }
}
