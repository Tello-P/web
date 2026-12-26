export type Role = 'visitor' | 'student' | 'admin'
export interface NavLink { text: string; to: string }

const student: NavLink[] = [
  { text: 'Explorar', to: '/browse' },
  { text: 'Mis reseñas', to: '/mis-resenas' },
  { text: 'Proponer', to: '/contribute' },
  { text: 'Mi cuenta', to: '/settings' },
]

export const mainLinks: Record<Role, NavLink[]> = {
  visitor: [{ text: 'Explorar', to: '/browse' }, { text: 'Soy docente', to: '/para-docentes' }],
  student,
  admin: student,
}

export const adminLinks: NavLink[] = [
  { text: 'Moderación', to: '/admin/moderation' },
  { text: 'Denuncias', to: '/admin/reports' },
  { text: 'Solicitudes de datos', to: '/admin/data-requests' },
  { text: 'Catálogo', to: '/admin/catalog' },
  { text: 'Personas', to: '/admin/people' },
]

export const footerLinks: { title: string; links: NavLink[] }[] = [
  {
    title: 'Cómo funciona',
    links: [
      { text: 'Cómo calculamos la nota', to: '/como-calculamos' },
      { text: 'Cómo moderamos', to: '/como-moderamos' },
      { text: 'Normas', to: '/normas' },
    ],
  },
  {
    title: 'Para docentes y tus datos',
    links: [
      { text: 'Soy docente', to: '/para-docentes' },
      { text: 'Tus datos', to: '/tus-datos' },
      { text: 'Privacidad', to: '/privacidad' },
      { text: 'Aviso legal', to: '/aviso-legal' },
      { text: 'Contacto', to: '/contacto' },
    ],
  },
]
