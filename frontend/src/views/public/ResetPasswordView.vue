<script setup lang="ts">
import { onUnmounted, ref, useId } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { requestPasswordReset, resetPassword } from '../../api/auth'

const uid = useId()

const route = useRoute()
const router = useRouter()

// Una sola vista para los dos pasos: sin token en la URL pide el correo, con
// token pide la contraseña nueva. Es el mismo enlace del email en ambos casos.
const token = ref((route.query.token as string | undefined) ?? '')

const email = ref('')
const newPassword = ref('')
const sending = ref(false)
const requested = ref(false)
const done = ref(false)
const error = ref<string | null>(null)

let redirectTimer: ReturnType<typeof setTimeout> | undefined
onUnmounted(() => clearTimeout(redirectTimer))

async function submitRequest() {
  sending.value = true
  error.value = null
  try {
    await requestPasswordReset(email.value)
    requested.value = true
  } catch (e: unknown) {
    const status = (e as { response?: { status?: number } })?.response?.status
    error.value = status === 429
      ? 'Demasiadas solicitudes. Espera un momento antes de volver a intentarlo.'
      : 'No se pudo enviar la solicitud.'
  } finally {
    sending.value = false
  }
}

async function submitReset() {
  sending.value = true
  error.value = null
  try {
    await resetPassword(token.value, newPassword.value)
    done.value = true
    redirectTimer = setTimeout(() => router.push({ name: 'login' }), 1500)
  } catch (e: unknown) {
    const data = (e as { response?: { data?: { errors?: Record<string, string> } } })?.response?.data
    error.value = data?.errors ? Object.values(data.errors).join(' ') : 'El enlace no es válido o ha caducado.'
  } finally {
    sending.value = false
  }
}
</script>

<template>
  <div class="mx-auto max-w-sm">
    <div class="rounded-xl border border-gray-200 bg-white shadow-sm p-8 space-y-5">
      <h1 class="text-2xl font-bold text-gray-800">Recuperar contraseña</h1>

      <div v-if="done" class="rounded-lg bg-green-50 px-3 py-2 text-sm text-green-700">
        Contraseña actualizada. Te llevamos a iniciar sesión…
      </div>

      <div v-else-if="requested" class="rounded-lg bg-green-50 px-3 py-2 text-sm text-green-700">
        Si esa dirección tiene una cuenta, te hemos enviado un enlace para elegir una contraseña
        nueva. Caduca en una hora.
      </div>

      <form v-else-if="token" class="space-y-4" @submit.prevent="submitReset">
        <div class="space-y-1">
          <label :for="`${uid}-newPassword`" class="block text-sm font-medium text-gray-700">Contraseña nueva</label>
          <input :id="`${uid}-newPassword`"
            v-model="newPassword"
            type="password"
            required
            minlength="12"
            placeholder="Mínimo 12 caracteres"
            class="w-full rounded-lg border border-gray-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-purple-500"
          />
        </div>

        <p v-if="error" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-600">{{ error }}</p>

        <button
          type="submit"
          :disabled="sending"
          class="w-full rounded-lg bg-purple-700 py-2 text-white font-medium hover:bg-purple-800 transition disabled:opacity-50"
        >
          {{ sending ? 'Guardando…' : 'Guardar contraseña' }}
        </button>
      </form>

      <form v-else class="space-y-4" @submit.prevent="submitRequest">
        <div class="space-y-1">
          <label :for="`${uid}-email`" class="block text-sm font-medium text-gray-700">Email institucional</label>
          <input :id="`${uid}-email`"
            v-model="email"
            type="email"
            required
            placeholder="tu@universidad.es"
            class="w-full rounded-lg border border-gray-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-purple-500"
          />
        </div>

        <p v-if="error" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-600">{{ error }}</p>

        <button
          type="submit"
          :disabled="sending"
          class="w-full rounded-lg bg-purple-700 py-2 text-white font-medium hover:bg-purple-800 transition disabled:opacity-50"
        >
          {{ sending ? 'Enviando…' : 'Enviarme el enlace' }}
        </button>
      </form>

      <p class="text-center text-sm text-gray-500">
        <RouterLink to="/login" class="text-purple-700 font-medium hover:underline">Volver a iniciar sesión</RouterLink>
      </p>
    </div>
  </div>
</template>
