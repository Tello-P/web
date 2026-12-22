<script setup lang="ts">
import { computed, nextTick, ref } from 'vue'
import { useRoute } from 'vue-router'
import { requestPasswordReset, resetPassword } from '../../api/auth'
import NarrowPage from '../../components/layout/NarrowPage.vue'
import BaseButton from '../../components/ui/BaseButton.vue'
import NoticeBox from '../../components/ui/NoticeBox.vue'
import TextField from '../../components/ui/TextField.vue'
import { focusHeading } from '../../composables/usePage'
import { errorStatus, fieldErrors } from '../../utils/errors'

// Una vista para los dos pasos: sin token pide el correo; con él, la contraseña.
const route = useRoute()
const token = computed(() => (typeof route.query.token === 'string' ? route.query.token : ''))
const email = ref('')
const password = ref('')
const loading = ref(false)
const step = ref<'form' | 'requested' | 'changed' | 'stale'>('form')
const errors = ref<Record<string, string>>({})
const failure = ref('')

async function run(action: () => Promise<unknown>, next: 'requested' | 'changed') {
  loading.value = true
  errors.value = {}
  failure.value = ''
  try {
    await action()
    step.value = next
  } catch (e) {
    errors.value = fieldErrors(e)
    if (errors.value.token) step.value = 'stale'
    else if (errorStatus(e) === 429) failure.value = 'Lo has pedido varias veces. Podrás volver a hacerlo dentro de una hora.'
    else if (!Object.keys(errors.value).length) failure.value = 'No hemos podido conectar. Vuelve a intentarlo en un momento.'
  } finally {
    loading.value = false
  }
  if (step.value === 'form') return
  await nextTick()
  focusHeading()
}
const request = () => run(() => requestPasswordReset(email.value), 'requested')
const save = () => run(() => resetPassword(token.value, password.value), 'changed')
</script>

<template>
  <NarrowPage v-if="step === 'requested'" key="requested" title="Mira tu correo">
    <p class="mt-4 font-reading text-reading">Si <strong class="break-words">{{ email }}</strong> tiene cuenta, acabamos de enviarle un enlace para elegir otra contraseña. Caduca en una hora.</p>
  </NarrowPage>
  <NarrowPage v-else-if="step === 'changed'" key="changed" title="Contraseña cambiada">
    <BaseButton class="mt-7" to="/login">Entrar</BaseButton>
  </NarrowPage>
  <NarrowPage v-else-if="step === 'stale'" key="stale" title="El enlace ha caducado">
    <p class="mt-4 font-reading text-reading">Dura una hora y solo sirve una vez.</p>
    <!-- Enlace normal: vuelve a cargar la vista sin el token. -->
    <a class="link mt-4 inline-flex min-h-11 items-center font-semibold" href="/reset-password">Pedir otro enlace</a>
  </NarrowPage>
  <NarrowPage v-else-if="token" key="save" title="Elige otra contraseña">
    <form class="mt-8 space-y-6" @submit.prevent="save">
      <TextField v-model="password" label="Contraseña nueva" type="password" autocomplete="new-password" required minlength="12" hint="Al menos 12 caracteres." :error="errors.newPassword" />
      <NoticeBox v-if="failure" tone="error">{{ failure }}</NoticeBox>
      <BaseButton type="submit" :loading="loading">Guardar contraseña</BaseButton>
    </form>
  </NarrowPage>
  <NarrowPage v-else key="request" title="Recuperar la contraseña">
    <p class="mt-4 font-reading text-reading">Te enviamos un enlace para elegir otra.</p>
    <form class="mt-8 space-y-6" @submit.prevent="request">
      <TextField v-model="email" label="Correo de la universidad" type="email" autocomplete="username" required :error="errors.email" />
      <NoticeBox v-if="failure" tone="error">{{ failure }}</NoticeBox>
      <BaseButton type="submit" :loading="loading">Enviar enlace</BaseButton>
    </form>
    <p class="mt-8"><RouterLink class="link inline-flex min-h-11 items-center font-semibold" to="/login">Volver a entrar</RouterLink></p>
  </NarrowPage>
</template>
