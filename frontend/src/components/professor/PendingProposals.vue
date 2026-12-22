<script setup lang="ts">
import { onMounted } from 'vue'
import { listMyProposals } from '../../api/users'
import { useLatest } from '../../composables/useLatest'
import type { Proposal } from '../../types/api'
import LoadError from '../ui/LoadError.vue'
import LoadingNote from '../ui/LoadingNote.vue'

/** Lo propuesto por quien mira que sigue sin aprobar. Lo decidido se comunica por correo. */
const { items, loading, error, load } = useLatest(listMyProposals, 'No se han podido cargar tus propuestas.')
const reload = () => load(undefined)
onMounted(reload)

const KIND: Record<Proposal['type'], string> = { professor: 'Docente', degree: 'Grado', subject: 'Asignatura', professor_subject: 'Docente en una asignatura' }
</script>

<template>
  <section aria-labelledby="pendientes">
    <h2 id="pendientes" class="text-heading font-bold">Pendientes de aprobar</h2>
    <LoadingNote v-if="loading" class="mt-4" />
    <LoadError v-else-if="error" class="mt-4" :text="error" @retry="reload" />
    <template v-else-if="!items.length">
      <div class="mt-4 flex gap-1.5 [--dot:0.875rem]" aria-hidden="true"><span v-for="i in 3" :key="i" class="dot dot-missing" /></div>
      <p class="mt-3 text-ink-soft">No tienes nada pendiente. Lo que propongas aparecerá aquí hasta que lo revisemos.</p>
    </template>
    <template v-else>
      <p class="mt-1 text-ink-soft">Solo las ves tú. Te avisaremos por correo.</p>
      <ul class="mt-5 space-y-5">
        <li v-for="p in items" :key="p.id">
          <span class="block text-note text-ink-soft">{{ KIND[p.type] }}</span>
          <RouterLink v-if="p.type === 'professor'" class="link font-bold" :to="`/professors/${p.id}`">{{ p.name }}</RouterLink>
          <strong v-else class="font-bold">{{ p.name }}</strong>
          <span v-if="p.context" class="block text-note">{{ p.context }}</span>
          <RouterLink v-if="p.type === 'professor_subject'" class="link inline-flex min-h-11 items-center font-semibold" :to="`/resenar/${p.id}`" :aria-label="`Reseñar a ${p.name} en ${p.context}`">Reseñar</RouterLink>
        </li>
      </ul>
    </template>
  </section>
</template>
