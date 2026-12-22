interface ApiFailure {
  response?: {
    status?: number
    data?: { detail?: string; violations?: { message: string }[] }
  }
}

// En los demás códigos el detalle es el genérico del framework, en inglés.
const EXPLAINED = [400, 409, 422, 429]

export function errorStatus(e: unknown): number | undefined {
  return (e as ApiFailure)?.response?.status
}

/** Motivo que da la API si es para el usuario; si no, `fallback`. */
export function errorMessage(e: unknown, fallback: string): string {
  if (!EXPLAINED.includes(errorStatus(e) ?? 0)) return fallback
  const data = (e as ApiFailure).response?.data
  return data?.violations?.map((v) => v.message).join(' ') || data?.detail || fallback
}
