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
  <form class="mx-auto max-w-sm space-y-4" @submit.prevent="submit">
    <h1 class="text-xl font-semibold">Crear cuenta</h1>
    <input v-model="email" type="email" placeholder="Email institucional" required
      class="w-full rounded border px-3 py-2" />
    <input v-model="username" type="text" placeholder="Nombre de usuario público" required minlength="3"
      class="w-full rounded border px-3 py-2" />
    <input v-model="plainPassword" type="password" placeholder="Contraseña (mín. 8 caracteres)" required minlength="8"
      class="w-full rounded border px-3 py-2" />
    <p v-if="error" class="text-sm text-red-600">{{ error }}</p>
    <button type="submit" :disabled="loading" class="w-full rounded bg-purple-700 py-2 text-white disabled:opacity-50">
      {{ loading ? 'Creando…' : 'Crear cuenta' }}
    </button>
  </form>

</template>
