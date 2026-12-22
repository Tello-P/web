<script setup lang="ts">
import { ref, onMounted } from 'vue'
import { listModerationQueue, moderateProfessor, moderateReview } from '../../api/moderation'
import { errorMessage } from '../../utils/errors'
import type { ModerationQueueItem } from '../../types/api'

const items = ref<ModerationQueueItem[]>([])
const loading = ref(true)
const loadError = ref('')
const acting = ref(false)
const actionError = ref<{ key: string; message: string } | null>(null)

const keyOf = (item: ModerationQueueItem) => `${item.type}-${item.id}`

async function load() {
  loading.value = true
  loadError.value = ''
  try {
    items.value = await listModerationQueue()
  } catch (e) {
    loadError.value = errorMessage(e, 'No se pudo cargar la cola de moderación.')
  } finally {
    loading.value = false
  }
}

onMounted(load)

async function act(item: ModerationQueueItem, action: 'approve' | 'reject' | 'hide' | 'restore' | 'dismiss') {
  actionError.value = null
  acting.value = true
  try {
    if (item.type === 'professor') {
      await moderateProfessor(item.id, action)
    } else if (action === 'hide' || action === 'restore') {
      await moderateReview(item.id, action)
    }
    await load()
  } catch (e) {
    actionError.value = { key: keyOf(item), message: errorMessage(e, 'No se pudo completar la acción.') }
  } finally {
    acting.value = false
  }
}
</script>

<template>
  <div class="space-y-6">
    <h1 class="text-2xl font-bold text-gray-800">Cola de moderación</h1>

    <p v-if="loading" class="text-center text-gray-500 py-8">Cargando…</p>

    <p v-else-if="loadError" role="alert" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-600">
      {{ loadError }}
      <button type="button" class="font-medium underline" @click="load">Reintentar</button>
    </p>

    <div v-else-if="items.length === 0" class="rounded-xl border border-gray-200 bg-white shadow-sm p-10 text-center text-gray-400">
      Cola vacía. No hay elementos pendientes de moderación.
    </div>

    <div v-else class="space-y-3">
      <div
        v-for="item in items"
        :key="keyOf(item)"
        class="rounded-xl border border-gray-200 bg-white shadow-sm p-5 flex items-start justify-between gap-4"
      >
        <div class="space-y-1 min-w-0">
          <div class="flex items-center gap-2 flex-wrap">
            <span
              v-if="item.reported"
              class="rounded-full bg-red-100 px-2 py-0.5 text-xs font-medium text-red-700"
            >Denunciado</span>
            <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-500">
              {{ item.type === 'professor' ? 'Profesor' : 'Reseña' }}
            </span>
            <span class="rounded-full bg-yellow-100 px-2 py-0.5 text-xs text-yellow-700">
              {{ item.status }}
            </span>
          </div>
          <p class="font-medium text-gray-800 truncate">{{ item.summary }}</p>
          <p v-if="actionError?.key === keyOf(item)" role="alert" class="text-sm text-red-600">{{ actionError.message }}</p>
        </div>

        <div class="flex gap-2 shrink-0">
          <template v-if="item.type === 'professor'">
            <!-- Profesor published+needsReview: confirmar (queda activo) o rechazar -->
            <template v-if="item.status === 'published'">
              <button
                :disabled="acting"
                class="rounded-lg bg-green-600 px-3 py-1.5 text-sm text-white hover:bg-green-700 transition disabled:opacity-50"
                @click="act(item, 'dismiss')"
              >Confirmar</button>
              <button
                :disabled="acting"
                class="rounded-lg bg-red-600 px-3 py-1.5 text-sm text-white hover:bg-red-700 transition disabled:opacity-50"
                @click="act(item, 'reject')"
              >Rechazar</button>
            </template>
            <!-- Profesor pending: aprobar o rechazar -->
            <template v-else-if="item.status === 'pending'">
              <button
                :disabled="acting"
                class="rounded-lg bg-green-600 px-3 py-1.5 text-sm text-white hover:bg-green-700 transition disabled:opacity-50"
                @click="act(item, 'approve')"
              >Aprobar</button>
              <button
                :disabled="acting"
                class="rounded-lg bg-red-600 px-3 py-1.5 text-sm text-white hover:bg-red-700 transition disabled:opacity-50"
                @click="act(item, 'reject')"
              >Rechazar</button>
            </template>
            <button
              v-else-if="item.status === 'hidden'"
              :disabled="acting"
              class="rounded-lg bg-green-600 px-3 py-1.5 text-sm text-white hover:bg-green-700 transition disabled:opacity-50"
              @click="act(item, 'restore')"
            >Restaurar</button>
          </template>
          <template v-else>
            <button
              v-if="item.status === 'published'"
              :disabled="acting"
              class="rounded-lg bg-red-600 px-3 py-1.5 text-sm text-white hover:bg-red-700 transition disabled:opacity-50"
              @click="act(item, 'hide')"
            >Ocultar</button>
            <button
              v-else-if="item.status === 'hidden'"
              :disabled="acting"
              class="rounded-lg bg-green-600 px-3 py-1.5 text-sm text-white hover:bg-green-700 transition disabled:opacity-50"
              @click="act(item, 'restore')"
            >Restaurar</button>
          </template>
        </div>
      </div>
    </div>
  </div>
</template>
