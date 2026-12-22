<script setup lang="ts">
import { computed } from 'vue'

/** «3 de 5: faltan 2». Los huecos son sitios por ocupar, no un error. */
const { count, min = 5, mine = false } = defineProps<{ count: number; min?: number; mine?: boolean }>()
const missing = computed(() => Math.max(0, min - count))
</script>

<template>
  <div>
    <div class="flex flex-wrap gap-3 [--dot:2.25rem] sm:[--dot:2.75rem]" aria-hidden="true">
      <span
        v-for="i in Math.max(min, count)" :key="i"
        :class="['dot animate-land', { 'dot-missing': i > count, 'dot-you': mine && i === count }]"
        :style="{ animationDelay: `${Math.min(i, 5) * 18}ms` }"
      />
    </div>
    <p class="mt-4 text-heading font-bold">
      {{ count }} de {{ min }}<template v-if="missing">: {{ missing === 1 ? 'falta 1' : `faltan ${missing}` }}</template>
    </p>
  </div>
</template>
