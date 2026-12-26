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
  }
}

const admin = { requiresAuth: true, requiresRole: 'ROLE_ADMIN', noindex: true }
const mine = { requiresAuth: true, noindex: true }

// Hoja de componentes y ficha con datos inventados. En producción la rama desaparece.
const designRoutes = import.meta.env.DEV ? (await import('../dev/diseno/routes')).designRoutes : []

const router = createRouter({
  history: createWebHistory(),
  routes: [
    { path: '/', name: 'home', component: () => import('../views/public/HomeView.vue') },
    { path: '/buscar', name: 'search', component: () => import('../views/public/SearchView.vue'), meta: { title: 'Buscar', noindex: true } },
    { path: '/browse', name: 'browse', component: () => import('../views/public/BrowseView.vue'), meta: { title: 'Explorar' } },
    { path: '/professors/:id', name: 'professor-detail', component: () => import('../views/public/ProfessorView.vue'), props: true, meta: { title: 'Ficha de docente', noindex: true } },

    { path: '/login', name: 'login', component: () => import('../views/public/LoginView.vue'), meta: { title: 'Entrar', noindex: true } },
    { path: '/register', name: 'register', component: () => import('../views/public/RegisterView.vue'), meta: { title: 'Crear cuenta' } },
    { path: '/verify-email', name: 'verify-email', component: () => import('../views/public/VerifyEmailView.vue'), meta: { title: 'Activar la cuenta', noindex: true } },
    { path: '/reset-password', name: 'reset-password', component: () => import('../views/public/ResetPasswordView.vue'), meta: { title: 'Recuperar la contraseña', noindex: true } },

    { path: '/resenar/:pairId', name: 'review-new', component: () => import('../views/user/ReviewFormView.vue'), props: true, meta: { ...mine, title: 'Tu reseña' } },
    { path: '/mis-resenas', name: 'my-reviews', component: () => import('../views/user/MyReviewsView.vue'), meta: { ...mine, title: 'Mis reseñas' } },
    { path: '/mis-resenas/:id/editar', name: 'review-edit', component: () => import('../views/user/ReviewFormView.vue'), props: (r) => ({ reviewId: r.params.id }), meta: { ...mine, title: 'Editar tu reseña' } },
    { path: '/contribute', name: 'contribute', component: () => import('../views/user/ContributeView.vue'), meta: { ...mine, title: 'Proponer' } },
    { path: '/settings', name: 'settings', component: () => import('../views/user/SettingsView.vue'), meta: { ...mine, title: 'Mi cuenta' } },

    { path: '/para-docentes', name: 'teachers', component: () => import('../views/info/TeachersView.vue'), meta: { title: 'Para docentes' } },
    { path: '/tus-datos', name: 'your-data', component: () => import('../views/info/YourDataView.vue'), meta: { title: 'Tus datos' } },
    { path: '/confirmar-solicitud', name: 'confirm-request', component: () => import('../views/info/ConfirmRequestView.vue'), meta: { title: 'Confirmar la solicitud', noindex: true } },
    { path: '/como-calculamos', name: 'calculation', component: () => import('../views/info/CalculationView.vue'), meta: { title: 'Cómo calculamos la nota' } },
    { path: '/como-moderamos', name: 'moderation-policy', component: () => import('../views/info/ModerationView.vue'), meta: { title: 'Cómo moderamos' } },
    { path: '/normas', name: 'rules', component: () => import('../views/info/RulesView.vue'), meta: { title: 'Normas' } },
    { path: '/contacto', name: 'contact', component: () => import('../views/info/ContactView.vue'), meta: { title: 'Contacto' } },
    { path: '/privacidad', name: 'privacy', component: () => import('../views/info/PrivacyView.vue'), meta: { title: 'Privacidad' } },
    { path: '/aviso-legal', name: 'legal-notice', component: () => import('../views/info/LegalNoticeView.vue'), meta: { title: 'Aviso legal' } },

    { path: '/admin/catalog', name: 'admin-catalog', component: () => import('../views/admin/CatalogView.vue'), meta: { ...admin, title: 'Catálogo' } },
    { path: '/admin/moderation', name: 'admin-moderation', component: () => import('../views/admin/ModerationQueueView.vue'), meta: { ...admin, title: 'Moderación' } },
    { path: '/admin/reports', name: 'admin-reports', component: () => import('../views/admin/ReportsView.vue'), meta: { ...admin, title: 'Denuncias' } },
    { path: '/admin/data-requests', name: 'admin-data-requests', component: () => import('../views/admin/DataRequestsView.vue'), meta: { ...admin, title: 'Solicitudes de datos' } },
    { path: '/admin/professors/:id', name: 'admin-professor', component: () => import('../views/admin/ProfessorView.vue'), props: true, meta: { ...admin, title: 'Docente' } },
    { path: '/admin/people', name: 'admin-people', component: () => import('../views/admin/PeopleView.vue'), meta: { ...admin, title: 'Personas' } },
    { path: '/403', name: 'forbidden', component: () => import('../views/public/ForbiddenView.vue'), meta: { title: 'Sin acceso', noindex: true } },
    ...designRoutes,
    { path: '/:pathMatch(.*)*', name: 'not-found', component: () => import('../views/public/NotFoundView.vue'), meta: { title: 'Página no encontrada', noindex: true } },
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
