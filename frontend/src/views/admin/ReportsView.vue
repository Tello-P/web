<script setup lang="ts">
import { ref, onMounted } from 'vue'
import { listReports, resolveReport } from '../../api/moderation'
import { errorMessage } from '../../utils/errors'
import type { Report } from '../../types/api'

const reports = ref<Report[]>([])
const loading = ref(true)
const resolving = ref<string | null>(null)
const loadError = ref('')
const actionError = ref<{ id: string; message: string } | null>(null)

async function load() {
  loading.value = true
  loadError.value = ''
  try {
    reports.value = await listReports()
  } catch (e) {
    loadError.value = errorMessage(e, 'No se pudieron cargar las denuncias.')
  } finally {
    loading.value = false
  }
}

onMounted(load)

async function resolve(report: Report, action: 'uphold' | 'dismiss') {
  resolving.value = report.id
  actionError.value = null
  try {
    const updated = await resolveReport(report.id, { action }) as Report
    const idx = reports.value.findIndex(r => r.id === report.id)
    if (idx !== -1) reports.value[idx] = updated
  } catch (e) {
    actionError.value = { id: report.id, message: errorMessage(e, 'No se pudo resolver la denuncia.') }
  } finally {
    resolving.value = null
  }
}

const reasonLabels: Record<string, string> = {
  nombre_inapropiado: 'Nombre inapropiado',
  nombre_incorrecto: 'Nombre incorrecto',
  lenguaje_inapropiado: 'Lenguaje inapropiado',
  spam: 'Spam',
  otro: 'Otro',
}

function targetLabel(r: Report): { type: string; iri: string } | null {
  if (r.professor) return { type: 'Profesor', iri: r.professor }
  if (r.targetUser) return { type: 'Usuario', iri: r.targetUser }
  if (r.subject) return { type: 'Asignatura', iri: r.subject }
  if (r.degree) return { type: 'Grado', iri: r.degree }
  if (r.reviewComment) return { type: 'Comentario', iri: r.reviewComment }
  if (r.review) return { type: 'Reseña', iri: r.review }
  return null
}

function targetId(iri: string) {
  return iri.split('/').pop() ?? iri
}
</script>

<template>
  <div class="space-y-4">
    <h1 class="text-xl font-semibold text-gray-800">Denuncias</h1>
    <p v-if="loading" class="text-gray-500">Cargando…</p>
    <p v-if="loadError" role="alert" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-600">
      {{ loadError }}
      <button type="button" class="font-medium underline" @click="load">Reintentar</button>
    </p>

    <ul v-if="!loadError" class="divide-y rounded-xl border border-gray-200 bg-white shadow-sm">
      <li v-for="r in reports" :key="r.id" class="p-4 space-y-2">
        <div class="flex items-start justify-between gap-4">
          <div class="space-y-1 min-w-0">
            <div class="flex flex-wrap items-center gap-2">
              <span class="font-medium text-gray-800">{{ reasonLabels[r.reason] ?? r.reason }}</span>
              <template v-if="targetLabel(r)">
                <span class="rounded-full bg-purple-100 px-2 py-0.5 text-xs font-medium text-purple-700">
                  {{ targetLabel(r)!.type }}
                </span>
                <span class="truncate text-xs text-gray-400 font-mono">{{ targetId(targetLabel(r)!.iri) }}</span>
              </template>
              <span :class="['rounded-full px-2 py-0.5 text-xs font-medium',
                r.status === 'pending' ? 'bg-yellow-100 text-yellow-700' :
                r.status === 'resolved' ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500']">
                {{ r.status === 'pending' ? 'Pendiente' : r.status === 'resolved' ? 'Resuelto' : 'Desestimado' }}
              </span>
            </div>

            <p v-if="r.reasonOtherText" class="text-sm text-gray-600 italic">{{ r.reasonOtherText }}</p>
            <p class="text-xs text-gray-400">{{ new Date(r.createdAt).toLocaleString('es-ES') }}</p>
            <p v-if="actionError?.id === r.id" role="alert" class="text-sm text-red-600">{{ actionError.message }}</p>
          </div>

          <div v-if="r.status === 'pending'" class="flex gap-2 shrink-0">
            <button
              :disabled="resolving === r.id"
              class="rounded-lg bg-red-600 px-3 py-1.5 text-xs text-white font-medium hover:bg-red-700 transition disabled:opacity-50"
              @click="resolve(r, 'uphold')"
            >{{ resolving === r.id ? '…' : 'Confirmar' }}</button>
            <button
              :disabled="resolving === r.id"
              class="rounded-lg border border-gray-300 px-3 py-1.5 text-xs text-gray-600 hover:bg-gray-50 transition disabled:opacity-50"
              @click="resolve(r, 'dismiss')"
            >Desestimar</button>
          </div>
        </div>
      </li>
      <li v-if="!loading && reports.length === 0" class="p-4 text-center text-gray-400">Sin denuncias.</li>
    </ul>
  </div>
</template>
