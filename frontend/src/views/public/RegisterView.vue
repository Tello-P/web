<script setup lang="ts">
import { ref, useId } from 'vue'
import { register } from '../../api/auth'

const uid = useId()

const email = ref('')
const username = ref('')
const plainPassword = ref('')
const error = ref<string | null>(null)
const loading = ref(false)
// La cuenta nace sin verificar y el login la rechaza hasta que se abre el
// enlace del correo, así que mandar a /login tras registrarse solo producía
// un "cuenta no verificada" sin explicación.
const registeredEmail = ref<string | null>(null)

async function submit() {
  error.value = null
  loading.value = true
  try {
    await register({ email: email.value, username: username.value, plainPassword: plainPassword.value })
    registeredEmail.value = email.value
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
    <div v-if="registeredEmail" class="rounded-xl border border-green-200 bg-green-50 p-8 space-y-3 text-center">
      <h1 class="text-xl font-bold text-green-800">Revisa tu correo</h1>
      <p class="text-green-700">
        Hemos enviado un enlace de verificación a <strong>{{ registeredEmail }}</strong>. Ábrelo para
        activar tu cuenta; caduca en 24 horas.
      </p>
      <p class="text-sm text-green-700">Hasta entonces no podrás iniciar sesión.</p>
    </div>

    <div v-else class="rounded-xl border border-gray-200 bg-white shadow-sm p-8 space-y-5">
      <h1 class="text-2xl font-bold text-gray-800">Crear cuenta</h1>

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
          <label :for="`${uid}-username`" class="block text-sm font-medium text-gray-700">Nombre de usuario público</label>
          <input :id="`${uid}-username`"
            v-model="username"
            type="text"
            placeholder="miusuario"
            required
            minlength="3"
            maxlength="30"
            class="w-full rounded-lg border border-gray-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-purple-500"
          />
        </div>

        <div class="space-y-1">
          <label :for="`${uid}-plainPassword`" class="block text-sm font-medium text-gray-700">Contraseña</label>
          <input :id="`${uid}-plainPassword`"
            v-model="plainPassword"
            type="password"
            placeholder="Mínimo 12 caracteres"
            required
            minlength="12"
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
