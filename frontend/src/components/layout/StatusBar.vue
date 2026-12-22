<script setup lang="ts">
import { offline, outdated, updateApp } from '../../composables/useAppStatus'
</script>

<template>
  <div role="status" class="print:hidden">
    <div v-if="offline || outdated" class="bg-ink text-paper [--focus:var(--color-you)]">
      <div class="page flex min-h-12 flex-wrap items-center gap-x-5 py-1">
        <p v-if="offline"><strong class="font-bold">No tienes conexión.</strong> Lo que ya has abierto se puede leer; lo demás volverá con la red.</p>
        <template v-else>
          <p><strong class="font-bold">Hay una versión nueva de la web.</strong> Actualiza para seguir.</p>
          <button type="button" class="min-h-11 font-bold underline underline-offset-4" @click="updateApp">Actualizar</button>
        </template>
      </div>
    </div>
  </div>
</template>
