<script setup lang="ts">
import { ref, onMounted } from 'vue'
import { listModerationQueue, moderateProfessor, moderateReview } from '../../api/moderation'
import type { ModerationQueueItem } from '../../types/api'

const items = ref<ModerationQueueItem[]>([])
const loading = ref(true)

async function load() {
  loading.value = true
  items.value = await listModerationQueue()
  loading.value = false
}

onMounted(load)

async function act(item: ModerationQueueItem, action: 'approve' | 'reject' | 'hide' | 'restore' | 'dismiss') {
  if (item.type === 'professor') {
    await moderateProfessor(item.id, action)
  } else if (action === 'hide' || action === 'restore') {
    await moderateReview(item.id, action)
  }
  await load()
}
</script>

<template>
  <div class="space-y-6">
    <h1 class="text-2xl font-bold text-gray-800">Cola de moderación</h1>

    <p v-if="loading" class="text-center text-gray-500 py-8">Cargando…</p>

    <div v-else-if="items.length === 0" class="rounded-xl border border-gray-200 bg-white shadow-sm p-10 text-center text-gray-400">
      Cola vacía. No hay elementos pendientes de moderación.
    </div>

    <div v-else class="space-y-3">
      <div
        v-for="item in items"
        :key="`${item.type}-${item.id}`"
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
        </div>

        <div class="flex gap-2 shrink-0">
          <template v-if="item.type === 'professor'">
            <!-- Profesor published+needsReview: confirmar (queda activo) o rechazar -->
            <template v-if="item.status === 'published'">
              <button
                class="rounded-lg bg-green-600 px-3 py-1.5 text-sm text-white hover:bg-green-700 transition"
                @click="act(item, 'dismiss')"
              >Confirmar</button>
              <button
                class="rounded-lg bg-red-600 px-3 py-1.5 text-sm text-white hover:bg-red-700 transition"
                @click="act(item, 'reject')"
              >Rechazar</button>
            </template>
            <!-- Profesor pending (legado): aprobar o rechazar -->
            <template v-else>
              <button
                class="rounded-lg bg-green-600 px-3 py-1.5 text-sm text-white hover:bg-green-700 transition"
                @click="act(item, 'approve')"
              >Aprobar</button>
              <button
                class="rounded-lg bg-red-600 px-3 py-1.5 text-sm text-white hover:bg-red-700 transition"
                @click="act(item, 'reject')"
              >Rechazar</button>
            </template>
          </template>
          <template v-else>
            <button
              class="rounded-lg bg-red-600 px-3 py-1.5 text-sm text-white hover:bg-red-700 transition"
              @click="act(item, 'hide')"
            >Ocultar</button>
            <button
              class="rounded-lg bg-green-600 px-3 py-1.5 text-sm text-white hover:bg-green-700 transition"
              @click="act(item, 'restore')"
            >Restaurar</button>
          </template>
        </div>
      </div>
    </div>
  </div>
</template>
