<script setup lang="ts">
import { ref } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { useAuthStore } from '../../stores/auth'

const router = useRouter()
const route = useRoute()
const auth = useAuthStore()

const email = ref('')
const password = ref('')
const error = ref<string | null>(null)
const loading = ref(false)

async function submit() {
  error.value = null
  loading.value = true
  try {
    await auth.login({ email: email.value, password: password.value })
    const redirect = (route.query.redirect as string) || '/'
    router.push(redirect)
  } catch {
    error.value = 'Email o contraseña incorrectos, o la cuenta no está verificada.'
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <form class="mx-auto max-w-sm space-y-4" @submit.prevent="submit">
    <h1 class="text-xl font-semibold">Entrar</h1>
    <input v-model="email" type="email" placeholder="Email institucional" required
      class="w-full rounded border px-3 py-2" />
    <input v-model="password" type="password" placeholder="Contraseña" required
      class="w-full rounded border px-3 py-2" />
    <p v-if="error" class="text-sm text-red-600">{{ error }}</p>
    <button type="submit" :disabled="loading" class="w-full rounded bg-purple-700 py-2 text-white disabled:opacity-50">
      {{ loading ? 'Entrando…' : 'Entrar' }}
    </button>
  </form>
</template>
