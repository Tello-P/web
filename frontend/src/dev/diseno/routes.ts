import type { RouteRecordRaw } from 'vue-router'

/** Solo en desarrollo: el router las importa detrás de import.meta.env.DEV. */
export const designRoutes: RouteRecordRaw[] = [
  { path: '/_diseno', redirect: '/_diseno/componentes' },
  { path: '/_diseno/componentes', component: () => import('./ComponentsPage.vue') },
  { path: '/_diseno/docente', component: () => import('./ProfessorPage.vue') },
]
