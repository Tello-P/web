<script setup lang="ts">
import LoadError from '../ui/LoadError.vue'
import LoadingNote from '../ui/LoadingNote.vue'

/** Cargando o error; con datos ya a la vista, un error no los quita. */
defineProps<{ loading: boolean; error: string; ready: boolean }>()
defineEmits<{ retry: [] }>()
</script>

<template>
  <LoadError v-if="error" class="my-6" :text="ready ? `${error} Lo que ves puede no estar al día.` : error" @retry="$emit('retry')" />
  <LoadingNote v-else-if="loading && !ready" class="my-6" />
  <slot v-if="ready" />
</template>
