import { getAll, http, type JsonLdCollection } from './http'
import type { ProfessorSummary } from '../types/ratings'
import type { Degree, Professor, ProfessorSearchResult, ProfessorSubject, Subject, University } from '../types/api'

// Verificado contra el servidor real: aunque el provider devuelve un array
// plano y paginationEnabled es false, API Platform sigue envolviendo la
// respuesta en una colección JSON-LD con 'member' — no es una excepción.
// Solo por nombre: al proponer un docente, avisa de si ya está.
export async function searchProfessors(name: string): Promise<ProfessorSearchResult[]> {
  const { data } = await http.get<JsonLdCollection<ProfessorSearchResult>>('/api/professors/search', {
    params: { name },
  })
  return data.member
}

/** El buscador de la web: docentes por su nombre, sus asignaturas o su universidad. Hasta 20. */
export async function searchEverywhere(q: string): Promise<ProfessorSearchResult[]> {
  const { data } = await http.get<JsonLdCollection<ProfessorSearchResult>>('/api/professors/search', { params: { q } })
  return data.member
}

export async function getProfessor(id: string): Promise<Professor> {
  const { data } = await http.get<Professor>(`/api/professors/${id}`)
  return data
}

export function listUniversities(): Promise<University[]> {
  return getAll<University>('/api/universities')
}

export function listProfessorSubjects(professorId: string): Promise<ProfessorSubject[]> {
  return getAll<ProfessorSubject>('/api/professor_subjects', { professor: professorId })
}

export async function getProfessorSummary(id: string): Promise<ProfessorSummary> {
  const { data } = await http.get<ProfessorSummary>(`/api/professors/${id}/summary`)
  return data
}

/** Cualquier elemento del catálogo por su IRI. */
export async function getByIri<T extends Degree | Subject | ProfessorSubject>(iri: string): Promise<T> {
  const { data } = await http.get<T>(iri)
  return data
}

export function listDegreesByUniversity(universityId: string): Promise<Degree[]> {
  return getAll<Degree>('/api/degrees', { university: universityId })
}

export function listSubjectsByDegree(degreeId: string): Promise<Subject[]> {
  return getAll<Subject>('/api/subjects', { degree: degreeId })
}

export function listProfessorSubjectsBySubject(subjectId: string): Promise<ProfessorSubject[]> {
  return getAll<ProfessorSubject>('/api/professor_subjects', { subject: subjectId })
}

export async function createUniversity(payload: { name: string; acronym: string }): Promise<University> {
  const { data } = await http.post<University>('/api/universities', payload)
  return data
}

export async function updateUniversity(id: string, payload: { name?: string; acronym?: string }): Promise<University> {
  const { data } = await http.put<University>(`/api/universities/${id}`, payload)
  return data
}

export async function deleteUniversity(id: string): Promise<void> {
  await http.delete(`/api/universities/${id}`)
}

export async function createDegree(payload: { name: string; university: string }): Promise<Degree> {
  const { data } = await http.post<Degree>('/api/degrees', payload)
  return data
}

export async function updateDegree(iri: string, payload: { name: string }): Promise<Degree> {
  const { data } = await http.put<Degree>(iri, payload)
  return data
}

export async function deleteDegree(iri: string): Promise<void> {
  await http.delete(iri)
}

export async function createSubject(payload: { name: string; year: number; degree: string }): Promise<Subject> {
  const { data } = await http.post<Subject>('/api/subjects', payload)
  return data
}

export async function updateSubject(iri: string, payload: { name: string; year: number }): Promise<Subject> {
  const { data } = await http.put<Subject>(iri, payload)
  return data
}

export async function deleteSubject(iri: string): Promise<void> {
  await http.delete(iri)
}

export async function deleteProfessorSubject(iri: string): Promise<void> {
  await http.delete(iri)
}

export function listProfessors(): Promise<Professor[]> {
  return getAll<Professor>('/api/professors')
}

export function listProfessorsByUniversity(universityIri: string): Promise<Professor[]> {
  return getAll<Professor>('/api/professors', { 'professorSubjects.subject.degree.university': universityIri })
}

export async function createProfessor(payload: { fullName: string }): Promise<Professor> {
  const { data } = await http.post<Professor>('/api/professors', payload)
  return data
}

export async function updateProfessor(id: string, payload: { fullName: string }): Promise<Professor> {
  const { data } = await http.put<Professor>(`/api/professors/${id}`, payload)
  return data
}

export async function deleteProfessor(id: string): Promise<void> {
  await http.delete(`/api/professors/${id}`)
}

export async function createProfessorSubject(payload: { professor: string; subject: string }): Promise<ProfessorSubject> {
  const { data } = await http.post<ProfessorSubject>('/api/professor_subjects', payload)
  return data
}
