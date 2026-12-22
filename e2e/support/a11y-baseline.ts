/**
 * Deuda de accesibilidad conocida (diciembre de 2026), por página.
 *
 * Reglas de axe con impacto serious/critical que el diseño actual incumple y
 * que el rediseño debe eliminar. Solo se borran entradas: una regla que no
 * esté aquí hace fallar a11y.spec.ts, que además anota en el informe las que
 * ya no aparecen.
 *
 * color-contrast: texto gris claro (text-gray-300/400) y etiquetas de estado.
 */
export const A11Y_BASELINE: Record<string, string[]> = {
  'inicio-resultados': ['color-contrast'],
  'verificar-sin-token': ['color-contrast'],
  'ficha-visitante': ['color-contrast'],
  'ficha-derechos': ['color-contrast'],
  'ficha-estudiante': ['color-contrast'],
  'ficha-denuncia': ['color-contrast'],
  ajustes: ['color-contrast'],
  'catalogo-grados': ['color-contrast'],
  'catalogo-asignaturas': ['color-contrast'],
  'catalogo-profesores': ['color-contrast'],
  moderacion: ['color-contrast'],
  denuncias: ['color-contrast'],
  rgpd: ['color-contrast'],
}
