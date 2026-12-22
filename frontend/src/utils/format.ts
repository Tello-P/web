const oneDecimal = new Intl.NumberFormat('es-ES', { minimumFractionDigits: 1, maximumFractionDigits: 1 })

/** null sin reseñas: la API devuelve 0, y un 0 parecería la peor nota posible. */
export function formatAverage(average: number, reviewCount: number): string | null {
  return reviewCount > 0 ? oneDecimal.format(average) : null
}

export function formatReviewCount(count: number): string {
  return `${count} ${count === 1 ? 'reseña' : 'reseñas'}`
}
