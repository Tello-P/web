<script setup lang="ts">
import { nextTick, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { confirmDataRequest } from '../../api/users'
import NarrowPage from '../../components/layout/NarrowPage.vue'
import BaseButton from '../../components/ui/BaseButton.vue'
import LoadingNote from '../../components/ui/LoadingNote.vue'
import { focusHeading } from '../../composables/usePage'
import { errorStatus } from '../../utils/errors'

const route = useRoute()
const status = ref<'pending' | 'ok' | 'invalid' | 'failed'>('pending')

async function confirm() {
  status.value = 'pending'
  const token = route.query.token
  try {
    if (typeof token === 'string' && token) {
      await confirmDataRequest(token)
      status.value = 'ok'
    } else status.value = 'invalid'
  } catch (e) {
    status.value = errorStatus(e) === 400 ? 'invalid' : 'failed'
  }
  await nextTick()
  focusHeading()
}
onMounted(confirm)
</script>

<template>
  <NarrowPage v-if="status === 'pending'" key="pending" title="Confirmando tu solicitud"><LoadingNote class="mt-6" text="Un momento…" /></NarrowPage>
  <NarrowPage v-else-if="status === 'ok'" key="ok" title="Solicitud confirmada">
    <p class="mt-4 font-reading text-reading">Ya la tenemos. Ahora comprobaremos quién eres y te contestaremos por correo en un mes como máximo.</p>
  </NarrowPage>
  <NarrowPage v-else-if="status === 'failed'" key="failed" title="No hemos podido comprobarlo">
    <p class="mt-4 font-reading text-reading">Ha fallado la conexión con el servidor. Tu enlace sigue siendo bueno.</p>
    <BaseButton class="mt-7" @click="confirm">Volver a intentarlo</BaseButton>
  </NarrowPage>
  <NarrowPage v-else key="invalid" title="El enlace no es válido">
    <p class="mt-4 font-reading text-reading">Ábrelo entero desde el correo que te enviamos. Si no funciona, envía otra solicitud.</p>
    <BaseButton class="mt-7" to="/tus-datos">Ir a Tus datos</BaseButton>
  </NarrowPage>
</template>
