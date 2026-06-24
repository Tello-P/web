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

async function act(item: ModerationQueueItem, action: 'approve' | 'reject' | 'hide' | 'restore') {
  if (item.type === 'professor') {
    await moderateProfessor(item.id, action)
  } else if (action === 'hide' || action === 'restore') {
    await moderateReview(item.id, action)
  }
  await load()
}
</script>

<template>
  <div class="space-y-4">
    <h1 class="text-xl font-semibold">Cola de moderación</h1>
    <p v-if="loading" class="text-gray-500">Cargando…</p>
    <ul class="divide-y rounded border">
      <li v-for="item in items" :key="`${item.type}-${item.id}`" class="flex items-center justify-between p-3">
        <div>
          <span v-if="item.reported" class="mr-2 rounded bg-red-100 px-2 py-0.5 text-xs text-red-700">Denunciado</span>
          <span class="font-medium">{{ item.summary }}</span>
          <span class="ml-2 text-xs text-gray-500">{{ item.type }} · {{ item.status }}</span>
        </div>
        <div class="flex gap-2">
          <template v-if="item.type === 'professor'">
            <button class="text-green-700" @click="act(item, 'approve')">Aprobar</button>
            <button class="text-red-700" @click="act(item, 'reject')">Rechazar</button>
          </template>
          <template v-else>
            <button class="text-red-700" @click="act(item, 'hide')">Ocultar</button>
            <button class="text-green-700" @click="act(item, 'restore')">Restaurar</button>
          </template>
        </div>
      </li>
      <li v-if="!loading && items.length === 0" class="p-3 text-gray-500">Cola vacía.</li>
    </ul>
  </div>
</template>
