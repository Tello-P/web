<script setup lang="ts">
import { ref, onMounted, useId } from 'vue'
import { http } from '../../api/http'
import { updateUsername } from '../../api/users'
import { changePassword, deleteAccount } from '../../api/auth'
import { useRouter } from 'vue-router'
import { useAuthStore } from '../../stores/auth'
import { errorMessage } from '../../utils/errors'
import type { User } from '../../types/api'

const uid = useId()

const auth = useAuthStore()
const router = useRouter()
const me = ref<User | null>(null)
const usernameForm = ref('')
const saving = ref(false)
const error = ref('')
const success = ref('')

const loadError = ref('')

async function loadMe() {
  loadError.value = ''
  try {
    const { data } = await http.get<User>('/api/me')
    me.value = data
    usernameForm.value = data.username
  } catch (e) {
    loadError.value = errorMessage(e, 'No se pudieron cargar los datos de tu cuenta.')
  }
}

onMounted(loadMe)

const currentPassword = ref('')
const newPassword = ref('')
const passwordSaving = ref(false)
const passwordError = ref('')
const passwordSuccess = ref('')

const deleteConfirm = ref('')
const deleting = ref(false)
const deleteError = ref('')

async function savePassword() {
  passwordError.value = ''
  passwordSuccess.value = ''
  passwordSaving.value = true
  try {
    await changePassword(currentPassword.value, newPassword.value)
    passwordSuccess.value = 'Contraseña actualizada.'
    currentPassword.value = ''
    newPassword.value = ''
  } catch (e: unknown) {
    const res = (e as { response?: { status?: number; data?: { errors?: Record<string, string> } } })?.response
    if (res?.status === 403) passwordError.value = 'La contraseña actual no es correcta.'
    else passwordError.value = res?.data?.errors
      ? Object.values(res.data.errors).join(' ')
      : 'No se pudo cambiar la contraseña.'
  } finally {
    passwordSaving.value = false
  }
}

async function confirmDelete() {
  if (!me.value) return
  deleteError.value = ''
  deleting.value = true
  try {
    await deleteAccount(me.value.id)
    await auth.logout()
    router.push({ name: 'search' })
  } catch {
    deleteError.value = 'No se pudo dar de baja la cuenta.'
  } finally {
    deleting.value = false
  }
}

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

    <p v-if="loadError" role="alert" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-600">
      {{ loadError }}
      <button type="button" class="font-medium underline" @click="loadMe">Reintentar</button>
    </p>

    <div class="rounded-xl border border-gray-200 bg-white shadow-sm p-6 space-y-4">
      <h2 class="text-base font-semibold text-gray-700">Nombre de usuario</h2>
      <p class="text-sm text-gray-500">Tu nombre de usuario es lo único que se muestra públicamente en tus reseñas.</p>

      <form class="space-y-3" @submit.prevent="saveUsername">
        <div class="space-y-1">
          <label :for="`${uid}-usernameForm`" class="block text-sm font-medium text-gray-700">Nombre de usuario</label>
          <input :id="`${uid}-usernameForm`"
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
          :disabled="!me || saving || !usernameForm.trim() || usernameForm === me?.username"
          class="rounded-lg bg-purple-700 px-5 py-2 text-sm text-white font-medium hover:bg-purple-800 transition disabled:opacity-50"
        >
          {{ saving ? 'Guardando…' : 'Guardar cambios' }}
        </button>
      </form>
    </div>

    <div class="rounded-xl border border-gray-200 bg-white shadow-sm p-6 space-y-4">
      <h2 class="text-base font-semibold text-gray-700">Contraseña</h2>

      <form class="space-y-3" @submit.prevent="savePassword">
        <div class="space-y-1">
          <label :for="`${uid}-currentPassword`" class="block text-sm font-medium text-gray-700">Contraseña actual</label>
          <input :id="`${uid}-currentPassword`"
            v-model="currentPassword"
            type="password"
            required
            autocomplete="current-password"
            class="w-full rounded-lg border border-gray-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-purple-500"
          />
        </div>

        <div class="space-y-1">
          <label :for="`${uid}-newPassword`" class="block text-sm font-medium text-gray-700">Contraseña nueva</label>
          <input :id="`${uid}-newPassword`"
            v-model="newPassword"
            type="password"
            required
            minlength="12"
            autocomplete="new-password"
            placeholder="Mínimo 12 caracteres"
            class="w-full rounded-lg border border-gray-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-purple-500"
          />
        </div>

        <p v-if="passwordError" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-600">{{ passwordError }}</p>
        <p v-if="passwordSuccess" class="rounded-lg bg-green-50 px-3 py-2 text-sm text-green-700">{{ passwordSuccess }}</p>

        <button
          type="submit"
          :disabled="passwordSaving || !currentPassword || !newPassword"
          class="rounded-lg bg-purple-700 px-5 py-2 text-sm text-white font-medium hover:bg-purple-800 transition disabled:opacity-50"
        >
          {{ passwordSaving ? 'Guardando…' : 'Cambiar contraseña' }}
        </button>
      </form>
    </div>

    <div class="rounded-xl border border-red-200 bg-red-50/50 p-6 space-y-3">
      <h2 class="text-base font-semibold text-red-800">Dar de baja la cuenta</h2>
      <p class="text-sm text-red-700">
        Tus reseñas dejan de mostrarse y de contar en la nota de los profesores, tus comentarios se
        borran y tu alias se sustituye. La baja es permanente y no se puede deshacer.
      </p>

      <div class="space-y-1">
        <label :for="`${uid}-deleteConfirm`" class="block text-sm font-medium text-red-800">
          Escribe <strong>BAJA</strong> para confirmar
        </label>
        <input :id="`${uid}-deleteConfirm`"
          v-model="deleteConfirm"
          type="text"
          placeholder="BAJA"
          class="w-full max-w-xs rounded-lg border border-red-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-red-400"
        />
      </div>

      <p v-if="deleteError" class="rounded-lg bg-red-100 px-3 py-2 text-sm text-red-700">{{ deleteError }}</p>

      <button
        type="button"
        :disabled="!me || deleting || deleteConfirm !== 'BAJA'"
        class="rounded-lg bg-red-700 px-5 py-2 text-sm text-white font-medium hover:bg-red-800 transition disabled:opacity-50"
        @click="confirmDelete"
      >
        {{ deleting ? 'Dando de baja…' : 'Dar de baja mi cuenta' }}
      </button>
    </div>
  </div>
</template>
