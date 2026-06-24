import { http, type JsonLdCollection } from './http'
import type { Professor, ProfessorSearchResult, ProfessorSubject, Subject, University } from '../types/api'

// Verificado contra el servidor real: aunque el provider devuelve un array
// plano y paginationEnabled es false, API Platform sigue envolviendo la
// respuesta en una colección JSON-LD con 'member' — no es una excepción.
export async function searchProfessors(name: string): Promise<ProfessorSearchResult[]> {
  const { data } = await http.get<JsonLdCollection<ProfessorSearchResult>>('/professors/search', {
    params: { name },
  })
  return data.member
}

export async function getProfessor(id: string): Promise<Professor> {
  const { data } = await http.get<Professor>(`/professors/${id}`)
  return data
}

export async function listUniversities(): Promise<University[]> {
  const { data } = await http.get<JsonLdCollection<University>>('/universities')
  return data.member
}

export async function listProfessorSubjects(professorId: string): Promise<ProfessorSubject[]> {
  const { data } = await http.get<JsonLdCollection<ProfessorSubject>>('/professor_subjects', {
    params: { professor: professorId },
  })
  return data.member
}

export async function getSubject(iri: string): Promise<Subject> {
  const { data } = await http.get<Subject>(iri)
  return data
}
