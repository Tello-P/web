interface ApiFailure {
  response?: {
    status?: number
    data?: { detail?: string; reviewId?: string; message?: string; violations?: { message: string }[]; errors?: Record<string, string> }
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

/** Fallos por campo de las rutas fuera de /api: registro y contraseñas. */
export function fieldErrors(e: unknown): Record<string, string> {
  return (e as ApiFailure)?.response?.data?.errors ?? {}
}

/** 409 al reseñar algo ya reseñado: id de la reseña que existe. */
export function existingReviewId(e: unknown): string | undefined {
  return (e as ApiFailure)?.response?.data?.reviewId
}

/** Motivo del login cuando es sobre la cuenta (sin verificar, suspendida) y no sobre lo escrito. */
export function loginReason(e: unknown): string | undefined {
  const message = (e as ApiFailure)?.response?.data?.message
  return message && /cuenta/i.test(message) ? message : undefined
}
