import { nextTick } from 'vue'
import { createRouter, createWebHistory, type RouteLocationNormalized } from 'vue-router'
import { rememberDestination } from '../composables/useAppStatus'
import { focusHeading, setNoIndex, setPageTitle, whenTall } from '../composables/usePage'
import { useAuthStore } from '../stores/auth'

declare module 'vue-router' {
  interface RouteMeta {
    /** Título de la pestaña, sin el nombre del sitio. */
    title?: string
    requiresAuth?: boolean
    requiresRole?: string
    /** Fuera de los buscadores: fichas de personas y pantallas de uso personal. */
    noindex?: boolean
    /** Vista aún sin migrar: App.vue le pone el margen que ella no trae. */
    legacy?: boolean
  }
}

const admin = { requiresAuth: true, requiresRole: 'ROLE_ADMIN', noindex: true }
const pending = () => import('../views/PendingView.vue')

// Hoja de componentes y ficha con datos inventados. En producción la rama desaparece.
const designRoutes = import.meta.env.DEV ? (await import('../dev/diseno/routes')).designRoutes : []

const router = createRouter({
  history: createWebHistory(),
  routes: [
    { path: '/', name: 'home', component: pending },
    { path: '/admin/catalog', name: 'admin-catalog', component: () => import('../views/admin/CatalogView.vue'), meta: { ...admin, title: 'Catálogo' } },
    { path: '/admin/moderation', name: 'admin-moderation', component: () => import('../views/admin/ModerationQueueView.vue'), meta: { ...admin, title: 'Moderación' } },
    { path: '/admin/reports', name: 'admin-reports', component: () => import('../views/admin/ReportsView.vue'), meta: { ...admin, title: 'Denuncias' } },
    { path: '/admin/data-requests', name: 'admin-data-requests', component: () => import('../views/admin/DataRequestsView.vue'), meta: { ...admin, title: 'Solicitudes de datos' } },
    { path: '/admin/professors/:id', name: 'admin-professor', component: () => import('../views/admin/ProfessorView.vue'), props: true, meta: { ...admin, title: 'Docente' } },
    { path: '/admin/people', name: 'admin-people', component: () => import('../views/admin/PeopleView.vue'), meta: { ...admin, title: 'Personas' } },
    { path: '/login', name: 'login', component: pending },
    { path: '/403', name: 'forbidden', component: pending },
    ...designRoutes,
    { path: '/:pathMatch(.*)*', name: 'not-found', component: pending },
  ],

  // Atrás y adelante vuelven a donde se estaba; cambiar filtros no mueve la página.
  async scrollBehavior(to, from, saved) {
    if (saved) {
      await whenTall(saved.top)
      return saved
    }
    if (to.hash) return { el: to.hash }
    return to.path === from.path ? false : { top: 0 }
  },
})

// El access token vive en memoria: tras recargar hay que recuperarlo antes de
// decidir si una ruta privada es accesible. Una sola vez por carga de página:
// el refresh token es de un solo uso.
let restored: Promise<void> | null = null

// Defensa en profundidad solo de UX: evita el parpadeo de una vista admin
// antes del 403 real, que ya impone el backend en cada ApiResource
// (security: "is_granted('ROLE_ADMIN')"). Este guard nunca es la barrera de
// seguridad de verdad.
router.beforeEach(async (to) => {
  const auth = useAuthStore()
  restored ??= auth.tryRestoreSession()
  await restored

  if (to.meta.requiresAuth && !auth.isAuthenticated) {
    return { name: 'login', query: { redirect: to.fullPath } }
  }

  if (to.meta.requiresRole && !auth.hasRole(to.meta.requiresRole)) {
    return { name: 'forbidden' }
  }

  return true
})

const isSamePage = (a: RouteLocationNormalized, b: RouteLocationNormalized) => a.path === b.path

router.afterEach(async (to, from, failure) => {
  if (failure) return
  const first = from.matched.length === 0
  if (isSamePage(to, from) && !first) return
  setPageTitle(to.meta.title)
  setNoIndex(to.meta.noindex ?? false)
  // En la primera carga manda el navegador.
  if (first) return
  await nextTick()
  focusHeading()
})

router.onError((_error, to) => rememberDestination(to.fullPath))

export default router
