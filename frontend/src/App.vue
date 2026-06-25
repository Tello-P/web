<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { RouterLink, RouterView } from 'vue-router'
import { useAuthStore } from './stores/auth'

const auth = useAuthStore()
const restoring = ref(true)

// Refresh silencioso al arrancar: el access token en memoria se pierde en
// cualquier recarga de página, pero la cookie HttpOnly de refresh sigue
// viva. Sin esto, un F5 se percibe como un logout aunque no lo sea.
onMounted(async () => {
  await auth.tryRestoreSession()
  restoring.value = false
})
</script>

<template>
  <div v-if="restoring" class="flex h-screen items-center justify-center text-gray-500">
    Cargando…
  </div>
  <div v-else class="min-h-screen bg-gray-50">
    <header class="flex items-center justify-between border-b bg-white px-6 py-3 shadow-sm">
      <RouterLink to="/" class="text-xl font-bold tracking-tight text-purple-700">DocentRate</RouterLink>
      <nav class="flex items-center gap-4 text-sm">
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
          @click="auth.logout()"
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
