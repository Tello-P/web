<script setup lang="ts">
import type { Report } from '../../types/api'
import { TYPE_LABELS } from '../../utils/admin'

/** De qué va una denuncia, con enlace al docente si lo hay. El texto de una reseña ya dice que lo es. */
defineProps<{ report: Report }>()
</script>

<template>
  <p v-if="report.target" class="font-bold break-words">
    <template v-if="report.target.type !== 'review'">{{ TYPE_LABELS[report.target.type] }}: </template>
    <RouterLink v-if="report.target.professorId" class="link" :to="{ name: 'admin-professor', params: { id: report.target.professorId } }">{{ report.target.label }}</RouterLink>
    <template v-else>{{ report.target.label }}</template>
  </p>
</template>
