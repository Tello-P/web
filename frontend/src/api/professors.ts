import { http, type JsonLdCollection } from './http'
import type { Degree, Professor, ProfessorSearchResult, ProfessorSubject, Subject, University } from '../types/api'

// Verificado contra el servidor real: aunque el provider devuelve un array
// plano y paginationEnabled es false, API Platform sigue envolviendo la
// respuesta en una colección JSON-LD con 'member' — no es una excepción.
export async function searchProfessors(name: string): Promise<ProfessorSearchResult[]> {
  const { data } = await http.get<JsonLdCollection<ProfessorSearchResult>>('/api/professors/search', {
    params: { name },
  })
  return data.member
}

export async function getProfessor(id: string): Promise<Professor> {
  const { data } = await http.get<Professor>(`/api/professors/${id}`)
  return data
}

export async function listUniversities(): Promise<University[]> {
  const { data } = await http.get<JsonLdCollection<University>>('/api/universities')
  return data.member
}

export async function listProfessorSubjects(professorId: string): Promise<ProfessorSubject[]> {
  const { data } = await http.get<JsonLdCollection<ProfessorSubject>>('/api/professor_subjects', {
    params: { professor: professorId },
  })
  return data.member
}

export async function getSubject(iri: string): Promise<Subject> {
  const { data } = await http.get<Subject>(iri)
  return data
}

export async function listDegreesByUniversity(universityId: string): Promise<Degree[]> {
  const { data } = await http.get<JsonLdCollection<Degree>>('/api/degrees', {
    params: { university: universityId },
  })
  return data.member
}

export async function listSubjectsByDegree(degreeId: string): Promise<Subject[]> {
  const { data } = await http.get<JsonLdCollection<Subject>>('/api/subjects', {
    params: { degree: degreeId },
  })
  return data.member
}

export async function listProfessorSubjectsBySubject(subjectId: string): Promise<ProfessorSubject[]> {
  const { data } = await http.get<JsonLdCollection<ProfessorSubject>>('/api/professor_subjects', {
    params: { subject: subjectId },
  })
  return data.member
}

export async function createUniversity(payload: { name: string; acronym: string; emailDomain: string }): Promise<University> {
  const { data } = await http.post<University>('/api/universities', payload)
  return data
}

export async function updateUniversity(id: string, payload: { name?: string; acronym?: string; emailDomain?: string }): Promise<University> {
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

export async function listProfessors(): Promise<Professor[]> {
  const { data } = await http.get<JsonLdCollection<Professor>>('/api/professors')
  return data.member
}

export async function listProfessorsByUniversity(universityIri: string): Promise<Professor[]> {
  const { data } = await http.get<JsonLdCollection<Professor>>('/api/professors', {
    params: { 'professorSubjects.subject.degree.university': universityIri },
  })
  return data.member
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
