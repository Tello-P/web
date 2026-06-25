<script setup lang="ts">
import { ref, onMounted, computed } from 'vue'
import { listDataRequests, resolveDataRequest } from '../../api/moderation'
import type { DataRequest } from '../../types/api'

const requests = ref<DataRequest[]>([])
const loading = ref(true)

async function load() {
  loading.value = true
  requests.value = await listDataRequests()
  loading.value = false
}

onMounted(load)

// Ya viene ordenado por slaDeadline ASC desde el backend; solo destacamos
// visualmente lo más urgente (vence en menos de 5 días).
function isUrgent(deadline: string): boolean {
  const days = (new Date(deadline).getTime() - Date.now()) / 86_400_000
  return days < 5
}

async function moveToReview(r: DataRequest) {
  await resolveDataRequest(r.id, { action: 'move_to_in_review' })
  await load()
}

async function resolve(r: DataRequest) {
  await resolveDataRequest(r.id, { action: 'resolve' })
  await load()
}

async function reject(r: DataRequest) {
  await resolveDataRequest(r.id, { action: 'reject' })
  await load()
}

const sorted = computed(() => requests.value)
</script>

<template>
  <div class="space-y-4">
    <h1 class="text-xl font-semibold">Solicitudes RGPD</h1>
    <p v-if="loading" class="text-gray-500">Cargando…</p>
    <ul class="divide-y rounded border">
      <li v-for="r in sorted" :key="r.id" class="p-4 space-y-2" :class="{ 'bg-red-50': isUrgent(r.slaDeadline) }">
        <div class="flex items-start justify-between gap-4">
          <div class="space-y-0.5">
            <div class="flex items-center gap-2 flex-wrap">
              <span class="rounded-full bg-purple-100 px-2 py-0.5 text-xs font-medium text-purple-700">{{ r.type }}</span>
              <span :class="['rounded-full px-2 py-0.5 text-xs font-medium', {
                'bg-yellow-100 text-yellow-700': r.status === 'pending',
                'bg-blue-100 text-blue-700': r.status === 'in_review',
                'bg-green-100 text-green-700': r.status === 'resolved',
                'bg-red-100 text-red-700': r.status === 'rejected',
              }]">{{ r.status }}</span>
              <span v-if="isUrgent(r.slaDeadline)" class="text-xs font-medium text-red-600">⚠ Urgente</span>
            </div>
            <p class="text-sm font-medium text-gray-800">{{ r.requesterName }}</p>
            <p class="text-xs text-gray-500">{{ r.requesterEmail }}</p>
            <p v-if="r.requesterMessage" class="mt-1 text-sm text-gray-700 bg-gray-50 rounded-lg p-2 border border-gray-200">
              "{{ r.requesterMessage }}"
            </p>
          </div>
          <span class="shrink-0 text-xs text-gray-400">SLA: {{ new Date(r.slaDeadline).toLocaleDateString() }}</span>
        </div>
        <div v-if="r.status === 'pending'" class="flex gap-2">
          <button class="rounded border border-purple-300 px-3 py-1 text-xs text-purple-700 hover:bg-purple-50" @click="moveToReview(r)">Pasar a revisión</button>
          <button class="rounded border border-red-300 px-3 py-1 text-xs text-red-700 hover:bg-red-50" @click="reject(r)">Rechazar</button>
        </div>
        <div v-else-if="r.status === 'in_review'" class="flex gap-2">
          <button class="rounded border border-green-300 px-3 py-1 text-xs text-green-700 hover:bg-green-50" @click="resolve(r)">Marcar resuelta</button>
          <button class="rounded border border-red-300 px-3 py-1 text-xs text-red-700 hover:bg-red-50" @click="reject(r)">Rechazar</button>
        </div>
      </li>
      <li v-if="!loading && requests.length === 0" class="p-3 text-gray-500">Sin solicitudes.</li>
    </ul>
  </div>
</template>
