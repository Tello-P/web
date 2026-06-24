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
    <header class="flex items-center justify-between border-b bg-white px-6 py-3">
      <RouterLink to="/" class="text-lg font-semibold text-purple-700">DocentRate</RouterLink>
      <nav class="flex items-center gap-4 text-sm">
        <RouterLink v-if="auth.hasRole('ROLE_ADMIN')" to="/admin/moderation">Moderación</RouterLink>
        <RouterLink v-if="auth.hasRole('ROLE_ADMIN')" to="/admin/reports">Denuncias</RouterLink>
        <RouterLink v-if="auth.hasRole('ROLE_ADMIN')" to="/admin/data-requests">RGPD</RouterLink>
        <span v-if="auth.isAuthenticated">{{ auth.userIdentifier }}</span>
        <button v-if="auth.isAuthenticated" class="text-purple-700" @click="auth.logout()">Salir</button>
        <template v-if="!auth.isAuthenticated">
          <RouterLink to="/register">Crear cuenta</RouterLink>
          <RouterLink to="/login">Entrar</RouterLink>
        </template>
      </nav>
    </header>
    <main class="mx-auto max-w-4xl p-6">
      <RouterView />
    </main>
  </div>
</template>
