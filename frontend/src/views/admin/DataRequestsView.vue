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
      <li v-for="r in sorted" :key="r.id" class="p-3" :class="{ 'bg-red-50': isUrgent(r.slaDeadline) }">
        <div class="flex items-center justify-between">
          <span>{{ r.type }} — {{ r.requesterEmail }} <span class="text-xs text-gray-500">({{ r.status }})</span></span>
          <span class="text-xs">SLA: {{ new Date(r.slaDeadline).toLocaleDateString() }}</span>
        </div>
        <div v-if="r.status === 'pending'" class="mt-2 flex gap-2">
          <button class="text-purple-700" @click="moveToReview(r)">Pasar a revisión</button>
          <button class="text-red-700" @click="reject(r)">Rechazar</button>
        </div>
        <div v-else-if="r.status === 'in_review'" class="mt-2 flex gap-2">
          <button class="text-green-700" @click="resolve(r)">Resolver</button>
          <button class="text-red-700" @click="reject(r)">Rechazar</button>
        </div>
      </li>
      <li v-if="!loading && requests.length === 0" class="p-3 text-gray-500">Sin solicitudes.</li>
    </ul>
  </div>
</template>
