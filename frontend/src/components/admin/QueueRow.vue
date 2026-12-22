<script setup lang="ts">
import { computed } from 'vue'
import { moderate } from '../../api/admin'
import type { QueueItem } from '../../types/admin'
import { statusLabel, TYPE_LABELS } from '../../utils/admin'
import AdminAction from './AdminAction.vue'
import EditItem from './EditItem.vue'
import ModerationActions from './ModerationActions.vue'
import QueuedReview from './QueuedReview.vue'
import ReportEntry from './ReportEntry.vue'

const { item, reload } = defineProps<{ item: QueueItem; reload: () => Promise<void> }>()

const sheet = computed(() => (item.type === 'professor' || item.type === 'spike' ? { name: 'admin-professor', params: { id: item.id } } : null))
const editable = computed(() => (['professor', 'degree', 'subject'] as const).find((t) => t === item.type))

async function hideReview() {
  await moderate('review', item.id, 'hide')
  await reload()
  return 'Reseña oculta: ya no cuenta en la nota y sus denuncias quedan aceptadas. Puedes restaurarla desde la página del docente.'
}
</script>

<template>
  <li data-row tabindex="-1" class="grid gap-x-8 gap-y-3 border-t border-line py-5 lg:grid-cols-[1fr_17rem]" :aria-label="`${TYPE_LABELS[item.type]}: ${item.summary}`">
    <div class="min-w-0">
      <p class="flex flex-wrap gap-x-3 text-note text-ink-soft">
        <span class="font-semibold text-ink">{{ TYPE_LABELS[item.type] }}</span>
        <span v-if="item.type !== 'spike'">{{ statusLabel(item.status, item.type) }}</span>
      </p>
      <h3 class="mt-0.5 text-lead font-bold break-words">
        <RouterLink v-if="sheet" class="link" :to="sheet">{{ item.summary }}</RouterLink>
        <template v-else>{{ item.summary }}</template>
      </h3>
      <p v-if="item.context" class="mt-0.5 break-words">{{ item.context }}</p>
      <p v-else class="mt-0.5 text-ink-soft">Sin ninguna asignatura todavía.</p>
      <p v-if="item.proposedBy" class="mt-1 text-note text-ink-soft">
        Lo propuso <RouterLink class="link" :aria-label="`esta cuenta, la que propuso ${item.summary}`" :to="{ name: 'admin-people', query: { cuenta: item.proposedBy.id } }">esta cuenta</RouterLink>.
      </p>
      <div v-if="item.type === 'review'" class="mt-4"><QueuedReview :id="item.id" :summary="item.summary" /></div>
      <ul v-if="item.reports.length && item.type !== 'spike' && item.type !== 'professor_subject'" class="mt-4 space-y-3" aria-label="Denuncias pendientes">
        <ReportEntry v-for="r in item.reports" :key="r.id" :report="r" :target="item.type" :status="item.status" :reload="reload" />
      </ul>
    </div>
    <div class="flex flex-wrap content-start items-center gap-x-4 gap-y-2">
      <template v-if="item.type === 'spike'">
        <p class="basis-full text-note text-ink-soft">Muchas reseñas de golpe pueden ser una campaña. El aviso se quita solo al cabo de un día.</p>
        <RouterLink class="link inline-flex min-h-11 items-center font-semibold" :to="{ ...sheet!, hash: '#resenas' }">Ver sus reseñas</RouterLink>
      </template>
      <template v-else-if="item.type === 'review'">
        <AdminAction v-if="item.status === 'published'" label="Ocultar la reseña" :about="item.summary" :run="hideReview" />
        <p v-else class="text-note text-ink-soft">Ya está oculta. Se restaura desde la página del docente.</p>
      </template>
      <template v-else>
        <ModerationActions :id="item.id" :type="item.type" :name="item.summary" :status="item.status" :reported="item.reported" :proposed="!!item.proposedBy" :reload="reload" />
        <EditItem v-if="editable" :id="item.id" :type="editable" :about="item.summary" :reload="reload" />
      </template>
    </div>
  </li>
</template>
