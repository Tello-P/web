<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { RouterView, useRoute, useRouter } from 'vue-router'
import AppShell from './components/layout/AppShell.vue'
import LoadingNote from './components/ui/LoadingNote.vue'
import { watchAppStatus } from './composables/useAppStatus'
import { useAuthStore } from './stores/auth'

const auth = useAuthStore()
const route = useRoute()
const router = useRouter()
const restoring = ref(true)
watchAppStatus()

// La sesión la restaura el guard del router; hasta la primera ruta resuelta no
// se sabe qué menú ni qué vista tocan.
onMounted(async () => {
  try {
    await router.isReady()
  } catch {
    // StatusBar explica por qué no ha cargado la página.
  } finally {
    restoring.value = false
  }
})

const role = computed(() => auth.hasRole('ROLE_ADMIN') ? 'admin' : auth.isAuthenticated ? 'student' : 'visitor')

async function leave() {
  // logout() limpia la sesión al momento; no se espera a la red para salir.
  const done = auth.logout()
  if (route.meta.requiresAuth) await router.push({ name: 'home' })
  await done
}
</script>

<template>
  <div v-if="restoring" class="dr page py-10"><LoadingNote /></div>
  <AppShell v-else :role="role" @leave="leave">
    <div v-if="route.meta.legacy" class="page py-10"><RouterView /></div>
    <RouterView v-else />
  </AppShell>
</template>
