<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { RouterLink, RouterView, useRoute, useRouter } from 'vue-router'
import { useAuthStore } from './stores/auth'

const auth = useAuthStore()
const route = useRoute()
const router = useRouter()
const restoring = ref(true)

// La sesión la restaura el guard del router; hasta la primera ruta resuelta no
// se sabe qué menú ni qué vista tocan.
onMounted(async () => {
  try {
    await router.isReady()
  } finally {
    restoring.value = false
  }
})

async function leave() {
  // logout() limpia la sesión al momento; no se espera a la red para salir.
  const done = auth.logout()
  if (route.meta.requiresAuth) await router.push({ name: 'search' })
  await done
}
</script>

<template>
  <div v-if="restoring" class="flex h-screen items-center justify-center text-gray-500">
    Cargando…
  </div>
  <!-- Las páginas del rediseño traen su propio marco (AppShell). -->
  <RouterView v-else-if="route.meta.bare" />
  <div v-else class="min-h-screen bg-gray-50">
    <header class="flex flex-wrap items-center justify-between gap-y-2 border-b bg-white px-6 py-3 shadow-sm">
      <RouterLink to="/" class="text-xl font-bold tracking-tight text-purple-700">DocentRate</RouterLink>
      <nav class="flex min-w-0 flex-wrap items-center gap-x-4 gap-y-2 text-sm">
        <RouterLink
          to="/browse"
          :class="['text-gray-600 hover:text-purple-700 transition', { 'text-purple-700 font-semibold': $route.path === '/browse' }]"
        >Explorar</RouterLink>
        <RouterLink
          v-if="auth.isAuthenticated"
          to="/contribute"
          :class="['text-gray-600 hover:text-purple-700 transition', { 'text-purple-700 font-semibold': $route.path === '/contribute' }]"
        >Contribuir</RouterLink>
        <RouterLink
          v-if="auth.hasRole('ROLE_ADMIN')"
          to="/admin/catalog"
          :class="['text-gray-600 hover:text-purple-700 transition', { 'text-purple-700 font-semibold': $route.path === '/admin/catalog' }]"
        >Catálogo</RouterLink>
        <RouterLink
          v-if="auth.hasRole('ROLE_ADMIN')"
          to="/admin/moderation"
          :class="['text-gray-600 hover:text-purple-700 transition', { 'text-purple-700 font-semibold': $route.path === '/admin/moderation' }]"
        >Moderación</RouterLink>
        <RouterLink
          v-if="auth.hasRole('ROLE_ADMIN')"
          to="/admin/reports"
          :class="['text-gray-600 hover:text-purple-700 transition', { 'text-purple-700 font-semibold': $route.path === '/admin/reports' }]"
        >Denuncias</RouterLink>
        <RouterLink
          v-if="auth.hasRole('ROLE_ADMIN')"
          to="/admin/data-requests"
          :class="['text-gray-600 hover:text-purple-700 transition', { 'text-purple-700 font-semibold': $route.path === '/admin/data-requests' }]"
        >RGPD</RouterLink>
        <RouterLink
          v-if="auth.isAuthenticated"
          to="/settings"
          :class="['max-w-[160px] truncate text-gray-600 hover:text-purple-700 transition', { 'text-purple-700 font-semibold': $route.path === '/settings' }]"
        >{{ auth.userIdentifier }}</RouterLink>
        <button
          v-if="auth.isAuthenticated"
          class="rounded-lg border border-purple-700 px-3 py-1 text-purple-700 hover:bg-purple-50 transition"
          @click="leave"
        >Salir</button>
        <template v-if="!auth.isAuthenticated">
          <RouterLink
            to="/register"
            :class="['text-gray-600 hover:text-purple-700 transition', { 'text-purple-700 font-semibold': $route.path === '/register' }]"
          >Crear cuenta</RouterLink>
          <RouterLink
            to="/login"
            class="rounded-lg bg-purple-700 px-3 py-1.5 text-white hover:bg-purple-800 transition"
          >Entrar</RouterLink>
        </template>
      </nav>
    </header>
    <main class="mx-auto max-w-4xl p-6">
      <RouterView />
    </main>
  </div>
</template>
