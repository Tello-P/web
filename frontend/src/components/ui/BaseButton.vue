<script setup lang="ts">
import { RouterLink, type RouteLocationRaw } from 'vue-router'

const {
  variant = 'primary', type = 'button', to = undefined, loading = false, disabled = false,
} = defineProps<{
  variant?: 'primary' | 'secondary' | 'inverse'
  type?: 'button' | 'submit'
  to?: RouteLocationRaw
  loading?: boolean
  disabled?: boolean
}>()

const styles = {
  primary: 'bg-petrol text-paper hover:bg-petrol-deep active:bg-ink',
  secondary: 'border-[1.5px] border-petrol text-petrol hover:bg-petrol-wash active:bg-petrol-tint',
  inverse: 'bg-paper text-ink hover:bg-petrol-tint active:bg-petrol-wash',
}

// aria-disabled y no disabled: al enviar, el foco no debe perderse.
function guard(event: MouseEvent) {
  if (!loading) return
  event.preventDefault()
  event.stopImmediatePropagation()
}
</script>

<template>
  <component
    :is="to ? RouterLink : 'button'"
    v-bind="to ? { to } : { type, disabled }"
    :aria-disabled="loading || undefined"
    :class="[
      'inline-flex min-h-11 items-center justify-center gap-2 rounded-control px-5 py-2.5 text-center text-body font-semibold transition-colors duration-150',
      'disabled:border-transparent disabled:bg-line disabled:text-ink-soft',
      styles[variant],
    ]"
    @click.capture="guard"
  >
    <span v-if="loading" class="flex gap-1" aria-hidden="true">
      <span v-for="i in 3" :key="i" class="size-1.5 animate-pulse rounded-full bg-current" :style="{ animationDelay: `${i * 120}ms` }" />
    </span>
    <slot />
  </component>
</template>
