import type { OwnReview } from '../types/api'

type Withdrawn = Exclude<OwnReview['availability'], 'public' | 'pending'>

/** Se retiró la ficha, el grado, la asignatura o quien la imparte: ya no se puede editar. */
export const isWithdrawn = (r: OwnReview): r is OwnReview & { availability: Withdrawn } => r.availability !== 'public' && r.availability !== 'pending'

/** De un docente no se dice por qué: sería un dato de esa persona. */
export const WITHDRAWN: Record<Withdrawn, string> = {
  professor: 'Hemos retirado la ficha de este docente. No podemos decirte por qué, porque afecta a otra persona.',
  degree: 'Hemos retirado el grado del catálogo, con todas sus asignaturas.',
  subject: 'Hemos retirado la asignatura del catálogo.',
  link: 'Este docente ya no figura en la asignatura.',
}
