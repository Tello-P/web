<script setup lang="ts">
import { computed, onMounted } from 'vue'
import { listDataRequests } from '../../api/admin'
import AdminPage from '../../components/admin/AdminPage.vue'
import DataRequestRow from '../../components/admin/DataRequestRow.vue'
import LoadState from '../../components/admin/LoadState.vue'
import EmptyState from '../../components/ui/EmptyState.vue'
import { useLoad } from '../../composables/useLoad'

// La API las ordena por plazo: primero lo que antes vence.
const { data: requests, loading, error, reload } = useLoad(listDataRequests, 'No se han podido cargar las solicitudes.')
onMounted(reload)

const isClosed = (status: string) => status === 'resolved' || status === 'rejected'
const open = computed(() => (requests.value ?? []).filter((r) => !isClosed(r.status)))
const closed = computed(() => (requests.value ?? []).filter((r) => isClosed(r.status))
  .sort((a, b) => (b.resolvedAt ?? '').localeCompare(a.resolvedAt ?? '')))
</script>

<template>
  <AdminPage title="Solicitudes de datos">
    <p class="max-w-reading text-ink-soft">Derechos de los docentes sobre sus datos y peticiones de respuesta. Primero, las que antes vencen.</p>
    <LoadState :loading="loading" :error="error" :ready="!!requests" @retry="reload">
      <EmptyState v-if="!requests!.length" title="No ha llegado ninguna solicitud" class="mt-8">Cuando un docente escriba, saldrá aquí.</EmptyState>
      <section v-else aria-labelledby="abiertas" class="mt-8">
        <h2 id="abiertas" class="text-heading font-bold">Abiertas <span class="font-normal text-ink-soft tabular-nums">{{ open.length }}</span></h2>
        <p v-if="!open.length" class="text-ink-soft">No hay ninguna esperando.</p>
        <ul class="mt-4"><DataRequestRow v-for="r in open" :key="r.id" :request="r" :reload="reload" /></ul>
      </section>
      <section v-if="closed.length" aria-labelledby="cerradas" class="mt-12">
        <h2 id="cerradas" class="text-heading font-bold">Cerradas <span class="font-normal text-ink-soft tabular-nums">{{ closed.length }}</span></h2>
        <ul class="mt-4"><DataRequestRow v-for="r in closed" :key="r.id" :request="r" :reload="reload" /></ul>
      </section>
    </LoadState>
  </AdminPage>
</template>
