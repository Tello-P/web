import { computed, ref, watch } from 'vue'
import { listUniversities, searchEverywhere } from '../api/professors'
import type { SearchGroup } from '../components/search/SearchBox.vue'
import type { ProfessorSearchResult, University } from '../types/api'
import { formatList } from '../utils/ratings'
import { useProfessorSearch } from './useProfessorSearch'

export const plain = (s: string) => s.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase().trim()

/**
 * Segunda línea de un resultado: «UDP: Cálculo I y Álgebra». Si lo buscado no
 * está en el nombre pero sí en una asignatura, dice cuál: «Imparte Cálculo I (UDP)».
 */
export function describeProfessor(p: ProfessorSearchResult, query = ''): string {
  const places = p.universityAcronyms.join(' y ')
  const text = plain(query)
  const matched = text && !plain(p.fullName).includes(text) ? p.subjectNames.filter((s) => plain(s).includes(text)) : []
  if (matched.length) return `Imparte ${formatList(matched.slice(0, 3))}${places && ` (${places})`}`
  const subjects = p.subjectNames.slice(0, 3).join(', ') + (p.subjectNames.length > 3 ? '…' : '')
  return [places, subjects].filter(Boolean).join(': ')
}

/** Docentes, por nombre, asignatura o universidad (API), y universidades, que son pocas y se filtran aquí. */
export function useSiteSearch() {
  const { query, results, searching, error } = useProfessorSearch(searchEverywhere)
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
          .map((p) => ({ id: p.id, text: p.fullName, detail: describeProfessor(p, query.value), to: `/professors/${p.id}` })),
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
