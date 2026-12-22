<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { listReports } from '../../api/admin'
import AdminPage from '../../components/admin/AdminPage.vue'
import LoadState from '../../components/admin/LoadState.vue'
import ReportEntry from '../../components/admin/ReportEntry.vue'
import ReportSubject from '../../components/admin/ReportSubject.vue'
import BaseButton from '../../components/ui/BaseButton.vue'
import { useLoad } from '../../composables/useLoad'
import type { ReportTarget } from '../../types/admin'
import type { Report } from '../../types/api'
import { formatMoment, REASONS } from '../../utils/admin'

const PAGE = 20
const { data: reports, loading, error, reload } = useLoad(listReports, 'No se han podido cargar las denuncias.')
onMounted(reload)

const pending = computed(() => (reports.value ?? []).filter((r) => r.status === 'pending'))
const closed = computed(() => (reports.value ?? [])
  .filter((r) => r.status !== 'pending')
  .sort((a, b) => (b.resolvedAt ?? '').localeCompare(a.resolvedAt ?? '')))
const shown = ref(PAGE)
const targetOf = (r: Report): ReportTarget => (['professor', 'degree', 'subject'] as const).find((t) => r[t]) ?? 'review'
</script>

<template>
  <AdminPage title="Denuncias">
    <LoadState :loading="loading" :error="error" :ready="!!reports" @retry="reload">
      <section aria-labelledby="pendientes" class="mt-8">
        <h2 id="pendientes" class="text-heading font-bold">Pendientes <span class="font-normal text-ink-soft tabular-nums">{{ pending.length }}</span></h2>
        <p class="text-ink-soft">
          <template v-if="pending.length">De la más antigua a la más reciente. El contenido denunciado se ve en <RouterLink class="link" :to="{ name: 'admin-moderation' }">la cola de moderación</RouterLink>.</template>
          <template v-else>No hay ninguna denuncia esperando.</template>
        </p>
        <ul class="mt-4">
          <li v-for="r in pending" :key="r.id" data-row tabindex="-1" class="border-t border-line py-5">
            <ReportSubject :report="r" />
            <ul class="mt-3"><ReportEntry :report="{ ...r, text: r.reasonOtherText }" :target="targetOf(r)" :reload="reload" /></ul>
          </li>
        </ul>
      </section>
      <section aria-labelledby="historial" class="mt-12">
        <h2 id="historial" class="text-heading font-bold">Historial <span class="font-normal text-ink-soft tabular-nums">{{ closed.length }}</span></h2>
        <p v-if="!closed.length" class="text-ink-soft">Todavía no se ha cerrado ninguna.</p>
        <ul class="mt-4">
          <li v-for="r in closed.slice(0, shown)" :key="r.id" class="grid gap-x-8 gap-y-1 border-t border-line py-4 lg:grid-cols-[1fr_17rem]">
            <div class="min-w-0">
              <ReportSubject :report="r" />
              <p>{{ REASONS[r.reason] }}<span class="text-note text-ink-soft">, {{ formatMoment(r.createdAt) }}</span></p>
              <p v-if="r.reasonOtherText" class="mt-1 max-w-[70ch] break-words whitespace-pre-line">{{ r.reasonOtherText }}</p>
            </div>
            <div class="min-w-0">
              <p class="font-semibold">{{ r.status === 'resolved' ? 'Aceptada' : 'Desestimada' }}</p>
              <p v-if="r.resolvedAt" class="text-note text-ink-soft">{{ formatMoment(r.resolvedAt) }}</p>
              <p v-if="r.resolutionNote" class="mt-1 text-note break-words whitespace-pre-line">Nota interna: {{ r.resolutionNote }}</p>
            </div>
          </li>
        </ul>
        <BaseButton v-if="closed.length > shown" variant="secondary" class="mt-4" @click="shown += PAGE">Ver más</BaseButton>
      </section>
    </LoadState>
  </AdminPage>
</template>
