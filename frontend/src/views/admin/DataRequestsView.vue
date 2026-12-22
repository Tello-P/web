<script setup lang="ts">
import { ref, onMounted } from 'vue'
import { listDataRequests, resolveDataRequest } from '../../api/moderation'
import ProfessorPicker from '../../components/admin/ProfessorPicker.vue'
import { errorMessage } from '../../utils/errors'
import type { DataRequest, DataRequestResolutionPayload } from '../../types/api'

const requests = ref<DataRequest[]>([])
const loading = ref(true)
const loadError = ref('')
const acting = ref<string | null>(null)
const actionError = ref<{ id: string; message: string } | null>(null)
/** Ficha elegida a mano para las solicitudes que llegaron sin profesor. */
const pickedProfessor = ref<Record<string, string>>({})

async function load() {
  loading.value = true
  loadError.value = ''
  try {
    requests.value = await listDataRequests()
  } catch (e) {
    loadError.value = errorMessage(e, 'No se pudieron cargar las solicitudes.')
  } finally {
    loading.value = false
  }
}

onMounted(load)

// Ya viene ordenado por slaDeadline ASC desde el backend; solo destacamos
// visualmente lo más urgente (vence en menos de 5 días).
function isUrgent(deadline: string): boolean {
  const days = (new Date(deadline).getTime() - Date.now()) / 86_400_000
  return days < 5
}

async function act(r: DataRequest, action: DataRequestResolutionPayload['action']) {
  acting.value = r.id
  actionError.value = null
  const professorId = action === 'resolve' ? pickedProfessor.value[r.id] : undefined
  try {
    await resolveDataRequest(r.id, professorId ? { action, professorId } : { action })
    await load()
  } catch (e) {
    actionError.value = { id: r.id, message: errorMessage(e, 'No se pudo completar la acción.') }
  } finally {
    acting.value = null
  }
}

/** Lo que falta para poder resolver, según DataRequestResolutionProcessor. */
function missing(r: DataRequest): string | null {
  if (!r.identityVerifiedAt) return 'Para resolverla, verifica antes la identidad del solicitante.'
  if (r.type === 'supresion' && !r.professor && !pickedProfessor.value[r.id]) {
    return 'Para resolver una supresión, indica antes qué ficha de profesor hay que suprimir.'
  }
  return null
}
</script>

<template>
  <div class="space-y-4">
    <h1 class="text-xl font-semibold">Solicitudes RGPD</h1>
    <p v-if="loading" class="text-gray-500">Cargando…</p>
    <p v-if="loadError" role="alert" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-600">
      {{ loadError }}
      <button type="button" class="font-medium underline" @click="load">Reintentar</button>
    </p>
    <ul v-if="!loadError" class="divide-y rounded border">
      <li v-for="r in requests" :key="r.id" class="p-4 space-y-2" :class="{ 'bg-red-50': isUrgent(r.slaDeadline) }">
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
              <span v-if="r.identityVerifiedAt" class="text-xs font-medium text-green-700">
                Identidad verificada el {{ new Date(r.identityVerifiedAt).toLocaleDateString('es-ES') }}
              </span>
              <span v-else-if="r.status === 'in_review'" class="text-xs font-medium text-yellow-700">Identidad sin verificar</span>
            </div>
            <p class="text-sm font-medium text-gray-800">{{ r.requesterName }}</p>
            <p class="text-xs text-gray-500">{{ r.requesterEmail }}</p>
            <p v-if="r.requesterMessage" class="mt-1 text-sm text-gray-700 bg-gray-50 rounded-lg p-2 border border-gray-200">
              "{{ r.requesterMessage }}"
            </p>
          </div>
          <span class="shrink-0 text-xs text-gray-400">SLA: {{ new Date(r.slaDeadline).toLocaleDateString() }}</span>
        </div>
        <template v-if="r.status === 'in_review'">
          <ProfessorPicker
            v-if="r.type === 'supresion' && !r.professor"
            :model-value="pickedProfessor[r.id] ?? ''"
            @update:model-value="pickedProfessor[r.id] = $event"
          />
          <p v-if="missing(r)" class="text-xs text-gray-600">{{ missing(r) }}</p>
        </template>
        <div v-if="r.status === 'pending'" class="flex gap-2">
          <button
            type="button"
            :disabled="acting === r.id"
            class="rounded border border-purple-300 px-3 py-1 text-xs text-purple-700 hover:bg-purple-50 disabled:opacity-50"
            @click="act(r, 'move_to_in_review')"
          >Pasar a revisión</button>
          <button
            type="button"
            :disabled="acting === r.id"
            class="rounded border border-red-300 px-3 py-1 text-xs text-red-700 hover:bg-red-50 disabled:opacity-50"
            @click="act(r, 'reject')"
          >Rechazar</button>
        </div>
        <div v-else-if="r.status === 'in_review'" class="flex flex-wrap gap-2">
          <button
            v-if="!r.identityVerifiedAt"
            type="button"
            :disabled="acting === r.id"
            class="rounded border border-purple-300 px-3 py-1 text-xs text-purple-700 hover:bg-purple-50 disabled:opacity-50"
            @click="act(r, 'verify_identity')"
          >Verificar identidad</button>
          <button
            type="button"
            :disabled="acting === r.id || missing(r) !== null"
            class="rounded border border-green-300 px-3 py-1 text-xs text-green-700 hover:bg-green-50 disabled:opacity-50"
            @click="act(r, 'resolve')"
          >Marcar resuelta</button>
          <button
            type="button"
            :disabled="acting === r.id"
            class="rounded border border-gray-300 px-3 py-1 text-xs text-gray-700 hover:bg-gray-50 disabled:opacity-50"
            @click="act(r, 'revert_to_pending')"
          >Volver a pendiente</button>
          <button
            type="button"
            :disabled="acting === r.id"
            class="rounded border border-red-300 px-3 py-1 text-xs text-red-700 hover:bg-red-50 disabled:opacity-50"
            @click="act(r, 'reject')"
          >Rechazar</button>
        </div>
        <p v-if="actionError?.id === r.id" role="alert" class="text-sm text-red-600">{{ actionError.message }}</p>
      </li>
      <li v-if="!loading && requests.length === 0" class="p-3 text-gray-500">Sin solicitudes.</li>
    </ul>
  </div>
</template>
