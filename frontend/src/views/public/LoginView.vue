<script setup lang="ts">
import { ref, useId } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { useAuthStore } from '../../stores/auth'
import { errorStatus } from '../../utils/errors'
import { internalPath } from '../../utils/redirect'

const uid = useId()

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
    router.push(internalPath(route.query.redirect))
  } catch (e) {
    const status = errorStatus(e)
    if (status === 429) error.value = 'Demasiados intentos. Espera un momento antes de volver a intentarlo.'
    else if (status === undefined || status >= 500) error.value = 'No se pudo iniciar sesión. Inténtalo de nuevo.'
    else error.value = 'Email o contraseña incorrectos, o la cuenta no está verificada.'
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <div class="mx-auto max-w-sm">
    <div class="rounded-xl border border-gray-200 bg-white shadow-sm p-8 space-y-5">
      <h1 class="text-2xl font-bold text-gray-800">Entrar</h1>

      <form class="space-y-4" @submit.prevent="submit">
        <div class="space-y-1">
          <label :for="`${uid}-email`" class="block text-sm font-medium text-gray-700">Email institucional</label>
          <input :id="`${uid}-email`"
            v-model="email"
            type="email"
            placeholder="tu@universidad.es"
            required
            class="w-full rounded-lg border border-gray-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-purple-500"
          />
        </div>

        <div class="space-y-1">
          <label :for="`${uid}-password`" class="block text-sm font-medium text-gray-700">Contraseña</label>
          <input :id="`${uid}-password`"
            v-model="password"
            type="password"
            placeholder="••••••••"
            required
            class="w-full rounded-lg border border-gray-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-purple-500"
          />
        </div>

        <p v-if="error" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-600">{{ error }}</p>

        <button
          type="submit"
          :disabled="loading"
          class="w-full rounded-lg bg-purple-700 py-2 text-white font-medium hover:bg-purple-800 transition disabled:opacity-50"
        >
          {{ loading ? 'Entrando…' : 'Entrar' }}
        </button>
      </form>

      <p class="text-center text-sm text-gray-500">
        <RouterLink to="/reset-password" class="text-purple-700 font-medium hover:underline">
          ¿Has olvidado tu contraseña?
        </RouterLink>
      </p>

      <p class="text-center text-sm text-gray-500">
        ¿No tienes cuenta?
        <RouterLink to="/register" class="text-purple-700 font-medium hover:underline">Regístrate</RouterLink>
      </p>
    </div>
  </div>
</template>
