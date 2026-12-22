<script setup lang="ts">
import { ref, onMounted } from 'vue'
import { useRoute } from 'vue-router'
import { verifyEmail } from '../../api/auth'
import { errorStatus } from '../../utils/errors'

const route = useRoute()
const status = ref<'pending' | 'ok' | 'invalid' | 'failed'>('pending')

async function verify() {
  const token = route.query.token as string | undefined
  if (!token) {
    status.value = 'invalid'
    return
  }
  status.value = 'pending'
  try {
    await verifyEmail(token)
    status.value = 'ok'
  } catch (e) {
    const code = errorStatus(e)
    // Sin respuesta o con un 5xx no se sabe nada del enlace: puede ser bueno.
    status.value = code === undefined || code >= 500 ? 'failed' : 'invalid'
  }
}

onMounted(verify)
</script>

<template>
  <div class="mx-auto max-w-sm text-center space-y-6 py-12">

    <template v-if="status === 'pending'">
      <div class="text-4xl text-gray-400">⏳</div>
      <p class="text-gray-500 text-lg">Verificando tu cuenta…</p>
    </template>

    <template v-else-if="status === 'ok'">
      <div class="rounded-xl border border-green-200 bg-green-50 p-8 space-y-4">
        <svg class="mx-auto h-14 w-14 text-green-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
          <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
        </svg>
        <h1 class="text-xl font-bold text-green-800">¡Cuenta verificada!</h1>
        <p class="text-green-700">Ya puedes iniciar sesión en DocentRate.</p>
        <RouterLink
          to="/login"
          class="inline-block rounded-lg bg-purple-700 px-6 py-2 text-white font-medium hover:bg-purple-800 transition"
        >
          Ir a iniciar sesión
        </RouterLink>
      </div>
    </template>

    <template v-else-if="status === 'failed'">
      <div class="rounded-xl border border-red-200 bg-red-50 p-8 space-y-4" role="alert">
        <h1 class="text-xl font-bold text-red-800">No se pudo verificar la cuenta</h1>
        <p class="text-red-600">Ha habido un problema al comprobar el enlace. Puede que siga siendo válido.</p>
        <button
          type="button"
          class="rounded-lg bg-purple-700 px-6 py-2 text-white font-medium hover:bg-purple-800 transition"
          @click="verify"
        >
          Reintentar
        </button>
      </div>
    </template>

    <template v-else>
      <div class="rounded-xl border border-red-200 bg-red-50 p-8 space-y-4">
        <svg class="mx-auto h-14 w-14 text-red-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
          <path stroke-linecap="round" stroke-linejoin="round" d="M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z" />
        </svg>
        <h1 class="text-xl font-bold text-red-800">Token inválido o expirado</h1>
        <p class="text-red-600">El enlace de verificación ya no es válido. Intenta registrarte de nuevo.</p>
        <RouterLink
          to="/"
          class="inline-block rounded-lg border border-gray-300 px-6 py-2 text-gray-700 font-medium hover:bg-gray-50 transition"
        >
          Volver al inicio
        </RouterLink>
      </div>
    </template>

  </div>
</template>
