import { onScopeDispose, ref, watch } from 'vue'
import { searchProfessors } from '../api/professors'
import { useLatest } from './useLatest'

const DEBOUNCE_MS = 250

/** Búsqueda por nombre mientras se escribe. `searching` incluye la espera. */
export function useProfessorSearch() {
  const query = ref('')
  const { items: results, loading: searching, error, load, clear } = useLatest(
    searchProfessors, 'No se pudo buscar. Inténtalo de nuevo.',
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
