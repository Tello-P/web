/**
 * Lo que solo pueden rellenar el titular o un jurista. Con `null`, la web lo
 * enseña marcado como pendiente: no inventar nada aquí.
 */
export const legal: {
  /** Pasar a true solo cuando un jurista haya validado los textos: quita el aviso de borrador. */
  validated: boolean
  updatedAt: string
  ownerName: string | null
  ownerTaxId: string | null
  ownerAddress: string | null
  contactEmail: string | null
  /** Delegado de Protección de Datos, si hace falta nombrarlo. */
  dpoContact: string | null
  hostingProvider: string | null
  emailProvider: string | null
  transfersOutsideEea: string | null
  retentionReports: string | null
  retentionInactiveAccounts: string | null
  retentionLogsAndBackups: string | null
  /** Qué documentación se pide para acreditar la identidad y cuándo se destruye. */
  identityProof: string | null
  governingLaw: string | null
} = {
  validated: false,
  updatedAt: '2026-12-22',
  ownerName: null,
  ownerTaxId: null,
  ownerAddress: null,
  contactEmail: null,
  dpoContact: null,
  hostingProvider: null,
  emailProvider: null,
  transfersOutsideEea: null,
  retentionReports: null,
  retentionInactiveAccounts: null,
  retentionLogsAndBackups: null,
  identityProof: null,
  governingLaw: null,
}
