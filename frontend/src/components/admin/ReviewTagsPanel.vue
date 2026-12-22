<script setup lang="ts">
import { ref, onMounted } from 'vue'
import { listReviewTags, createReviewTag, updateReviewTag, deleteReviewTag } from '../../api/reviewTags'
import type { ReviewTag } from '../../types/api'

const tags = ref<ReviewTag[]>([])
const newName = ref('')
const editIri = ref<string | null>(null)
const editName = ref('')
const saving = ref(false)
const error = ref('')

function errorMessage(e: unknown, conflict: string): string {
  const response = (e as { response?: { status?: number; data?: { detail?: string; violations?: { message: string }[] } } })?.response
  if (response?.status === 409) return conflict
  return response?.data?.violations?.map(v => v.message).join(' ') || response?.data?.detail || 'No se pudo guardar el cambio.'
}

async function run(action: () => Promise<unknown>, conflict: string): Promise<boolean> {
  error.value = ''
  saving.value = true
  try {
    await action()
    tags.value = await listReviewTags()
    return true
  } catch (e) {
    error.value = errorMessage(e, conflict)
    return false
  } finally {
    saving.value = false
  }
}

const DUPLICATED = 'Ya existe una etiqueta con ese nombre.'

async function add() {
  if (await run(() => createReviewTag(newName.value.trim()), DUPLICATED)) newName.value = ''
}

function startEdit(t: ReviewTag) { editIri.value = t['@id']; editName.value = t.name; error.value = '' }

async function saveEdit(t: ReviewTag) {
  if (await run(() => updateReviewTag(t['@id'], { name: editName.value.trim(), active: t.active }), DUPLICATED)) editIri.value = null
}

function toggle(t: ReviewTag) {
  return run(() => updateReviewTag(t['@id'], { name: t.name, active: !t.active }), DUPLICATED)
}

function remove(t: ReviewTag) {
  if (!confirm(`¿Eliminar la etiqueta "${t.name}"?`)) return
  return run(() => deleteReviewTag(t['@id']), 'Hay reseñas que usan esta etiqueta. Retírala en lugar de eliminarla.')
}

onMounted(async () => {
  try { tags.value = await listReviewTags() }
  catch { error.value = 'No se pudieron cargar las etiquetas.' }
})
</script>

<template>
  <div class="space-y-6">
    <div class="rounded-xl border border-gray-200 bg-white shadow-sm p-6 space-y-4">
      <h2 class="text-base font-semibold text-gray-700">Nueva etiqueta</h2>
      <form class="flex gap-3 items-end" @submit.prevent="add">
        <div class="flex-1 space-y-1">
          <label for="new-tag" class="block text-sm font-medium text-gray-700">Nombre</label>
          <input id="new-tag" v-model="newName" required maxlength="100" placeholder="Describe la docencia, no a la persona"
            class="w-full rounded-lg border border-gray-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-purple-500" />
        </div>
        <button type="submit" :disabled="saving || !newName.trim()"
          class="rounded-lg bg-purple-700 px-4 py-2 text-sm text-white font-medium hover:bg-purple-800 transition disabled:opacity-50">Añadir</button>
      </form>
      <p class="text-xs text-gray-500">Una etiqueta retirada deja de ofrecerse, pero sigue visible en las reseñas que ya la llevan.</p>
      <p v-if="error" role="alert" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-600">{{ error }}</p>
    </div>

    <div class="rounded-xl border border-gray-200 bg-white shadow-sm overflow-hidden">
      <table class="w-full text-sm">
        <thead class="bg-gray-50 text-left text-xs font-medium text-gray-500 uppercase tracking-wide">
          <tr><th class="px-4 py-3">Nombre</th><th class="px-4 py-3">Estado</th><th class="px-4 py-3"></th></tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
          <template v-for="t in tags" :key="t.id">
            <tr v-if="editIri !== t['@id']" class="hover:bg-gray-50">
              <td class="px-4 py-3 text-gray-800">{{ t.name }}</td>
              <td class="px-4 py-3">
                <span :class="['rounded-full px-2 py-0.5 text-xs font-medium', t.active ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-600']">
                  {{ t.active ? 'Activa' : 'Retirada' }}
                </span>
              </td>
              <td class="px-4 py-3 text-right space-x-2">
                <button :disabled="saving" @click="startEdit(t)"
                  class="rounded-lg border border-gray-300 px-3 py-1 text-xs text-gray-600 hover:border-purple-400 hover:text-purple-700 transition">Editar</button>
                <button :disabled="saving" @click="toggle(t)"
                  class="rounded-lg border border-gray-300 px-3 py-1 text-xs text-gray-600 hover:border-purple-400 hover:text-purple-700 transition">{{ t.active ? 'Retirar' : 'Reactivar' }}</button>
                <button :disabled="saving" @click="remove(t)"
                  class="rounded-lg border border-red-200 px-3 py-1 text-xs text-red-600 hover:bg-red-50 transition">Eliminar</button>
              </td>
            </tr>
            <tr v-else class="bg-purple-50">
              <td class="px-4 py-3" colspan="3">
                <form class="flex items-center gap-3" @submit.prevent="saveEdit(t)">
                  <input v-model="editName" required maxlength="100" aria-label="Nombre de la etiqueta"
                    class="flex-1 rounded-lg border border-purple-300 px-3 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-purple-500" />
                  <button type="submit" :disabled="saving || !editName.trim()"
                    class="rounded-lg bg-purple-700 px-3 py-1.5 text-xs text-white hover:bg-purple-800 transition disabled:opacity-50">Guardar</button>
                  <button type="button" @click="editIri = null"
                    class="rounded-lg border border-gray-300 px-3 py-1.5 text-xs text-gray-600 hover:bg-gray-100 transition">Cancelar</button>
                </form>
              </td>
            </tr>
          </template>
          <tr v-if="tags.length === 0">
            <td colspan="3" class="px-4 py-6 text-center text-gray-400">Sin etiquetas.</td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>
</template>
