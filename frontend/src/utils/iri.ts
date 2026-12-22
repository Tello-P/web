/** `/api/subjects/abc` → `abc`. */
export const idOf = (iri: string): string => iri.slice(iri.lastIndexOf('/') + 1)
