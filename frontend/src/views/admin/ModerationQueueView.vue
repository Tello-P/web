<script setup lang="ts">
import { computed, onMounted } from 'vue'
import { listQueue } from '../../api/admin'
import AdminPage from '../../components/admin/AdminPage.vue'
import LoadState from '../../components/admin/LoadState.vue'
import QueueRow from '../../components/admin/QueueRow.vue'
import EmptyState from '../../components/ui/EmptyState.vue'
import { useLoad } from '../../composables/useLoad'

const { data: items, loading, error, reload } = useLoad(listQueue, 'No se ha podido cargar la cola.')
onMounted(reload)

const groups = computed(() => {
  const all = items.value ?? []
  return [
    { id: 'denunciado', title: 'Denunciado', about: 'Sigue publicado, con un aviso, hasta que decidas.', items: all.filter((i) => i.reported) },
    { id: 'picos', title: 'Picos de reseñas', about: '', items: all.filter((i) => i.type === 'spike') },
    { id: 'propuesto', title: 'Propuesto por estudiantes', about: 'Nadie más lo ve hasta que lo apruebes. Van en el orden en que se pueden aprobar.', items: all.filter((i) => !i.reported && i.type !== 'spike') },
  ].filter((g) => g.items.length)
})
</script>

<template>
  <AdminPage title="Moderación">
    <LoadState :loading="loading" :error="error" :ready="!!items" @retry="reload">
      <EmptyState v-if="!groups.length" title="No hay nada que revisar" class="mt-8">Aquí saldrán las denuncias y lo que propongan los estudiantes.</EmptyState>
      <section v-for="g in groups" :key="g.id" :aria-labelledby="g.id" class="mt-8">
        <h2 :id="g.id" class="text-heading font-bold">{{ g.title }} <span class="font-normal text-ink-soft tabular-nums">{{ g.items.length }}</span></h2>
        <p v-if="g.about" class="text-ink-soft">{{ g.about }}</p>
        <ul class="mt-4"><QueueRow v-for="i in g.items" :key="`${i.type}-${i.id}`" :item="i" :reload="reload" /></ul>
      </section>
    </LoadState>
  </AdminPage>
</template>
