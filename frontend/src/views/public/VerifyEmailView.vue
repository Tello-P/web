<script setup lang="ts">
import { nextTick, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { verifyEmail } from '../../api/auth'
import NarrowPage from '../../components/layout/NarrowPage.vue'
import BaseButton from '../../components/ui/BaseButton.vue'
import LoadingNote from '../../components/ui/LoadingNote.vue'
import { focusHeading } from '../../composables/usePage'
import { errorStatus } from '../../utils/errors'

const route = useRoute()
const status = ref<'pending' | 'ok' | 'invalid' | 'failed'>('pending')

async function verify() {
  const token = route.query.token
  if (typeof token !== 'string' || !token) {
    status.value = 'invalid'
    return
  }
  status.value = 'pending'
  try {
    await verifyEmail(token)
    status.value = 'ok'
  } catch (e) {
    const code = errorStatus(e)
    // Sin respuesta o con un 5xx no se sabe nada del enlace: puede ser bueno.
    status.value = code === undefined || code >= 500 ? 'failed' : 'invalid'
  }
  await nextTick()
  focusHeading()
}
onMounted(verify)
</script>

<template>
  <NarrowPage v-if="status === 'pending'" key="pending" title="Activando tu cuenta"><LoadingNote class="mt-6" text="Un momento…" /></NarrowPage>
  <NarrowPage v-else-if="status === 'ok'" key="ok" title="Cuenta activada">
    <p class="mt-4 font-reading text-reading">Ya puedes entrar y escribir tu primera reseña.</p>
    <BaseButton class="mt-7" to="/login">Entrar</BaseButton>
  </NarrowPage>
  <NarrowPage v-else-if="status === 'failed'" key="failed" title="No hemos podido comprobarlo">
    <p class="mt-4 font-reading text-reading">Ha fallado la conexión con el servidor. Tu enlace puede seguir siendo bueno.</p>
    <BaseButton class="mt-7" @click="verify">Volver a intentarlo</BaseButton>
  </NarrowPage>
  <NarrowPage v-else key="invalid" title="El enlace ya no sirve">
    <p class="mt-4 font-reading text-reading">Caduca a las 24 horas y solo vale una vez. Si ya activaste la cuenta, entra; si no, regístrate otra vez con el mismo correo y te enviaremos otro.</p>
    <div class="mt-7 flex flex-wrap gap-3">
      <BaseButton to="/register">Pedir otro enlace</BaseButton>
      <BaseButton to="/login" variant="secondary">Entrar</BaseButton>
    </div>
  </NarrowPage>
</template>
