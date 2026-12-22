import { onScopeDispose, ref, watch } from 'vue'
import { searchProfessors } from '../api/professors'
import { useLatest } from './useLatest'

const DEBOUNCE_MS = 250

/** Búsqueda mientras se escribe, por nombre si no se dice otra cosa. `searching` incluye la espera. */
export function useProfessorSearch(search = searchProfessors) {
  const query = ref('')
  const { items: results, loading: searching, error, load, clear } = useLatest(
    search, 'No se pudo buscar. Inténtalo de nuevo.',
  )
  let timer: ReturnType<typeof setTimeout> | undefined

  watch(query, (text) => {
    clearTimeout(timer)
    clear()
    const name = text.trim()
    if (!name) return
    searching.value = true
    timer = setTimeout(() => load(name), DEBOUNCE_MS)
  })
  onScopeDispose(() => clearTimeout(timer))

  return { query, results, searching, error }
}
