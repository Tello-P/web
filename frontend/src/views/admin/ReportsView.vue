<script setup lang="ts">
import { ref, onMounted } from 'vue'
import { listReports, resolveReport } from '../../api/moderation'
import type { Report } from '../../types/api'

const reports = ref<Report[]>([])
const loading = ref(true)

async function load() {
  loading.value = true
  reports.value = await listReports()
  loading.value = false
}

onMounted(load)

async function resolve(report: Report, action: 'uphold' | 'dismiss') {
  await resolveReport(report.id, { action })
  await load()
}
</script>

<template>
  <div class="space-y-4">
    <h1 class="text-xl font-semibold">Denuncias</h1>
    <p v-if="loading" class="text-gray-500">Cargando…</p>
    <ul class="divide-y rounded border">
      <li v-for="r in reports" :key="r.id" class="p-3">
        <div class="flex items-center justify-between">
          <span>{{ r.reason }} <span class="text-xs text-gray-500">({{ r.status }})</span></span>
          <div v-if="r.status === 'pending'" class="flex gap-2">
            <button class="text-red-700" @click="resolve(r, 'uphold')">Confirmar</button>
            <button class="text-gray-600" @click="resolve(r, 'dismiss')">Desestimar</button>
          </div>
        </div>
        <p v-if="r.reasonOtherText" class="mt-1 text-sm text-gray-600">{{ r.reasonOtherText }}</p>
      </li>
      <li v-if="!loading && reports.length === 0" class="p-3 text-gray-500">Sin denuncias.</li>
    </ul>
  </div>
</template>
