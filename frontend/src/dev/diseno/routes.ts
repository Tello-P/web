import type { RouteRecordRaw } from 'vue-router'

/** Solo en desarrollo: el router las importa detrás de import.meta.env.DEV. */
export const designRoutes: RouteRecordRaw[] = [
  { path: '/_diseno', redirect: '/_diseno/componentes' },
  { path: '/_diseno/componentes', component: () => import('./ComponentsPage.vue'), meta: { bare: true } },
  { path: '/_diseno/portada', component: () => import('./HomePage.vue'), meta: { bare: true } },
  { path: '/_diseno/docente', component: () => import('./ProfessorPage.vue'), meta: { bare: true } },
  { path: '/_diseno/resena', component: () => import('./ReviewPage.vue'), meta: { bare: true } },
  { path: '/_diseno/404', component: () => import('./NotFoundPage.vue'), meta: { bare: true } },
]
