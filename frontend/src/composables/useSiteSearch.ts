import { computed, ref, watch } from 'vue'
import { listUniversities } from '../api/professors'
import type { SearchGroup } from '../components/search/SearchBox.vue'
import type { ProfessorSearchResult, University } from '../types/api'
import { useProfessorSearch } from './useProfessorSearch'

export const plain = (s: string) => s.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase().trim()

/** «UDP: Cálculo I y Álgebra»: distingue a dos docentes con el mismo nombre. */
export function describeProfessor(p: ProfessorSearchResult): string {
  const places = p.universityAcronyms.join(' y ')
  const subjects = p.subjectNames.slice(0, 3).join(', ') + (p.subjectNames.length > 3 ? '…' : '')
  return [places, subjects].filter(Boolean).join(': ')
}

/**
 * Docentes y universidades. La API solo busca docentes por nombre; las
 * universidades, que son pocas, se filtran aquí. Las asignaturas no se pueden
 * buscar todavía, y la etiqueta del buscador lo dice.
 */
export function useSiteSearch() {
  const { query, results, searching, error } = useProfessorSearch()
  const universities = ref<University[]>([])
  let asked = false

  async function loadUniversities(): Promise<void> {
    if (asked) return
    asked = true
    // Si falla, se sigue buscando por docente.
    universities.value = await listUniversities().catch(() => { asked = false; return [] })
  }
  watch(query, loadUniversities, { once: true })

  const groups = computed<SearchGroup[]>(() => {
    const text = plain(query.value)
    if (!text) return []
    return [
      {
        title: 'Docentes',
        hits: results.value.filter((p) => p.status === 'published')
          .map((p) => ({ id: p.id, text: p.fullName, detail: describeProfessor(p), to: `/professors/${p.id}` })),
      },
      {
        title: 'Universidades',
        hits: universities.value.filter((u) => plain(u.name).includes(text) || plain(u.acronym) === text).slice(0, 5)
          .map((u) => ({ id: u.id, text: u.name, detail: u.acronym, to: `/browse?universidad=${u.id}` })),
      },
    ]
  })

  return { query, groups, searching, failed: computed(() => error.value !== ''), universities, loadUniversities }
}
