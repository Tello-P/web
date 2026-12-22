<script setup lang="ts">
defineProps<{ name: string; detail?: string; status?: string }>()
</script>

<template>
  <li data-row tabindex="-1" class="border-t border-line py-3" :aria-label="name">
    <div class="grid gap-x-8 md:grid-cols-[1fr_auto]">
      <div class="min-w-0 py-1.5 break-words">
        <p class="font-semibold"><slot name="name">{{ name }}</slot></p>
        <p v-if="detail || status" class="text-note text-ink-soft"><strong v-if="status && !status.startsWith('Publicad')" class="font-bold text-ink">{{ status }}{{ detail ? '. ' : '' }}</strong>{{ detail }}</p>
      </div>
      <div class="flex flex-wrap items-center gap-x-5 gap-y-1 md:max-w-xl md:justify-end"><slot /></div>
    </div>
    <slot name="below" />
  </li>
</template>
