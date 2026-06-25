<script setup lang="ts">
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { register } from '../../api/auth'

const router = useRouter()
const email = ref('')
const username = ref('')
const plainPassword = ref('')
const error = ref<string | null>(null)
const loading = ref(false)

async function submit() {
  error.value = null
  loading.value = true
  try {
    await register({ email: email.value, username: username.value, plainPassword: plainPassword.value })
    router.push({ name: 'login' })
  } catch (e: unknown) {
    const detail = (e as { response?: { data?: { errors?: Record<string, string> } } })?.response?.data?.errors
    error.value = detail ? Object.values(detail).join(' ') : 'No se pudo registrar.'
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <div class="mx-auto max-w-sm">
    <div class="rounded-xl border border-gray-200 bg-white shadow-sm p-8 space-y-5">
      <h1 class="text-2xl font-bold text-gray-800">Crear cuenta</h1>

      <form class="space-y-4" @submit.prevent="submit">
        <div class="space-y-1">
          <label class="block text-sm font-medium text-gray-700">Email institucional</label>
          <input
            v-model="email"
            type="email"
            placeholder="tu@universidad.es"
            required
            class="w-full rounded-lg border border-gray-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-purple-500"
          />
        </div>

        <div class="space-y-1">
          <label class="block text-sm font-medium text-gray-700">Nombre de usuario público</label>
          <input
            v-model="username"
            type="text"
            placeholder="miusuario"
            required
            minlength="3"
            class="w-full rounded-lg border border-gray-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-purple-500"
          />
        </div>

        <div class="space-y-1">
          <label class="block text-sm font-medium text-gray-700">Contraseña</label>
          <input
            v-model="plainPassword"
            type="password"
            placeholder="Mínimo 8 caracteres"
            required
            minlength="8"
            class="w-full rounded-lg border border-gray-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-purple-500"
          />
        </div>

        <p v-if="error" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-600">{{ error }}</p>

        <button
          type="submit"
          :disabled="loading"
          class="w-full rounded-lg bg-purple-700 py-2 text-white font-medium hover:bg-purple-800 transition disabled:opacity-50"
        >
          {{ loading ? 'Creando…' : 'Crear cuenta' }}
        </button>
      </form>

      <p class="text-center text-sm text-gray-500">
        ¿Ya tienes cuenta?
        <RouterLink to="/login" class="text-purple-700 font-medium hover:underline">Entra</RouterLink>
      </p>
    </div>
  </div>
</template>
