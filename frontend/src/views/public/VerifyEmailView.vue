<script setup lang="ts">
import { ref, onMounted } from 'vue'
import { useRoute } from 'vue-router'
import { verifyEmail } from '../../api/auth'

const route = useRoute()
const status = ref<'pending' | 'ok' | 'error'>('pending')

onMounted(async () => {
  const token = route.query.token as string | undefined
  if (!token) {
    status.value = 'error'
    return
  }
  try {
    await verifyEmail(token)
    status.value = 'ok'
  } catch {
    status.value = 'error'
  }
})
</script>

<template>
  <div class="mx-auto max-w-sm text-center">
    <p v-if="status === 'pending'">Verificando…</p>
    <p v-else-if="status === 'ok'" class="text-green-700">Cuenta verificada. Ya puedes entrar.</p>
    <p v-else class="text-red-600">Token inválido o expirado.</p>
  </div>
</template>
