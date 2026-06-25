<script setup lang="ts">
import { ref, onMounted } from 'vue'
import { http } from '../../api/http'
import { updateUsername } from '../../api/users'
import { useAuthStore } from '../../stores/auth'
import type { User } from '../../types/api'

const auth = useAuthStore()
const me = ref<User | null>(null)
const usernameForm = ref('')
const saving = ref(false)
const error = ref('')
const success = ref('')

onMounted(async () => {
  const { data } = await http.get<User>('/api/me')
  me.value = data
  usernameForm.value = data.username
})

async function saveUsername() {
  if (!me.value) return
  error.value = ''
  success.value = ''
  saving.value = true
  try {
    const updated = await updateUsername(me.value.id, usernameForm.value)
    me.value = updated
    success.value = 'Nombre de usuario actualizado correctamente.'
  } catch (e: unknown) {
    const data = (e as { response?: { data?: { detail?: string; violations?: { message: string }[] } } })?.response?.data
    error.value = data?.violations?.[0]?.message ?? data?.detail ?? 'No se pudo actualizar el nombre de usuario.'
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <div class="max-w-lg space-y-6">
    <div>
      <h1 class="text-2xl font-bold text-gray-800">Configuración de cuenta</h1>
      <p class="mt-1 text-sm text-gray-500">Gestiona los datos de tu perfil.</p>
    </div>

    <div class="rounded-xl border border-gray-200 bg-white shadow-sm p-6 space-y-4">
      <h2 class="text-base font-semibold text-gray-700">Nombre de usuario</h2>
      <p class="text-sm text-gray-500">Tu nombre de usuario es lo único que se muestra públicamente en tus reseñas.</p>

      <form class="space-y-3" @submit.prevent="saveUsername">
        <div class="space-y-1">
          <label class="block text-sm font-medium text-gray-700">Nombre de usuario</label>
          <input
            v-model="usernameForm"
            type="text"
            minlength="3"
            maxlength="30"
            required
            placeholder="tu_usuario"
            class="w-full rounded-lg border border-gray-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-purple-500"
          />
          <p class="text-xs text-gray-400">Letras, números, guiones, puntos y guiones bajos. 3–30 caracteres.</p>
        </div>

        <p v-if="error" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-600">{{ error }}</p>
        <p v-if="success" class="rounded-lg bg-green-50 px-3 py-2 text-sm text-green-700">{{ success }}</p>

        <button
          type="submit"
          :disabled="saving || !usernameForm.trim() || usernameForm === me?.username"
          class="rounded-lg bg-purple-700 px-5 py-2 text-sm text-white font-medium hover:bg-purple-800 transition disabled:opacity-50"
        >
          {{ saving ? 'Guardando…' : 'Guardar cambios' }}
        </button>
      </form>
    </div>

    <div class="rounded-xl border border-gray-100 bg-gray-50 p-5">
      <p class="text-sm text-gray-500">
        Para cambiar tu email o contraseña, contacta con soporte en
        <a href="mailto:soporte@docentrate.es" class="text-purple-700 underline">soporte@docentrate.es</a>.
      </p>
    </div>
  </div>
</template>
