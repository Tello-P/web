import { createRouter, createWebHistory } from 'vue-router'
import { useAuthStore } from '../stores/auth'

// Hoja de componentes y pantallas del rediseño. En producción la rama desaparece.
const designRoutes = import.meta.env.DEV ? (await import('../dev/diseno/routes')).designRoutes : []

const router = createRouter({
  history: createWebHistory(),
  routes: [
    { path: '/', name: 'search', component: () => import('../views/public/SearchView.vue') },
    { path: '/browse', name: 'browse', component: () => import('../views/public/BrowseView.vue') },
    { path: '/login', name: 'login', component: () => import('../views/public/LoginView.vue') },
    { path: '/register', name: 'register', component: () => import('../views/public/RegisterView.vue') },
    {
      path: '/reset-password',
      name: 'reset-password',
      component: () => import('../views/public/ResetPasswordView.vue'),
    },
    {
      path: '/verify-email',
      name: 'verify-email',
      component: () => import('../views/public/VerifyEmailView.vue'),
    },
    {
      path: '/professors/:id',
      name: 'professor-detail',
      component: () => import('../views/public/ProfessorDetailView.vue'),
      props: true,
    },
    {
      path: '/contribute',
      name: 'contribute',
      component: () => import('../views/user/ContributeView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/settings',
      name: 'settings',
      component: () => import('../views/user/SettingsView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/admin/catalog',
      name: 'admin-catalog',
      component: () => import('../views/admin/CatalogView.vue'),
      meta: { requiresAuth: true, requiresRole: 'ROLE_ADMIN' },
    },
    {
      path: '/admin/moderation',
      name: 'admin-moderation',
      component: () => import('../views/admin/ModerationQueueView.vue'),
      meta: { requiresAuth: true, requiresRole: 'ROLE_ADMIN' },
    },
    {
      path: '/admin/reports',
      name: 'admin-reports',
      component: () => import('../views/admin/ReportsView.vue'),
      meta: { requiresAuth: true, requiresRole: 'ROLE_ADMIN' },
    },
    {
      path: '/admin/data-requests',
      name: 'admin-data-requests',
      component: () => import('../views/admin/DataRequestsView.vue'),
      meta: { requiresAuth: true, requiresRole: 'ROLE_ADMIN' },
    },
    { path: '/403', name: 'forbidden', component: () => import('../views/public/ForbiddenView.vue') },
    ...designRoutes,
    { path: '/:pathMatch(.*)*', name: 'not-found', component: () => import('../views/public/NotFoundView.vue') },
  ],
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

  const requiredRole = to.meta.requiresRole as string | undefined
  if (requiredRole && !auth.hasRole(requiredRole)) {
    return { name: 'forbidden' }
  }

  return true
})

export default router
