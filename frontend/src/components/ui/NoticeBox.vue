<script setup lang="ts">
import IconInfo from '~icons/ph/info-fill'
import IconCheck from '~icons/ph/check-circle-fill'
import IconWarning from '~icons/ph/warning-circle-fill'

const { tone = 'info', title = '' } = defineProps<{ tone?: 'info' | 'done' | 'error'; title?: string }>()
const icons = { info: IconInfo, done: IconCheck, error: IconWarning }
</script>

<template>
  <div
    :role="tone === 'error' ? 'alert' : 'status'"
    :class="['flex gap-3 rounded-panel p-4 text-body', tone === 'error' ? 'border-2 border-fault' : 'bg-petrol-wash']"
  >
    <component :is="icons[tone]" :class="['mt-0.5', tone === 'error' ? 'text-fault' : 'text-petrol']" aria-hidden="true" />
    <div class="min-w-0">
      <p v-if="title" class="font-bold">{{ title }}</p>
      <slot />
    </div>
  </div>
</template>
