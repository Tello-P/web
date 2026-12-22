<script setup lang="ts">
import { ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import NarrowPage from '../../components/layout/NarrowPage.vue'
import BaseButton from '../../components/ui/BaseButton.vue'
import NoticeBox from '../../components/ui/NoticeBox.vue'
import TextField from '../../components/ui/TextField.vue'
import { useAuthStore } from '../../stores/auth'
import { errorStatus, loginReason } from '../../utils/errors'
import { internalPath } from '../../utils/redirect'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const email = ref('')
const password = ref('')
const error = ref('')
const loading = ref(false)

async function submit() {
  error.value = ''
  loading.value = true
  try {
    await auth.login({ email: email.value, password: password.value })
    await router.push(internalPath(route.query.redirect))
  } catch (e) {
    const status = errorStatus(e)
    if (status === 429) error.value = 'Demasiados intentos. Espera un minuto y vuelve a probar.'
    else if (status === undefined || status >= 500) error.value = 'No hemos podido conectar. Vuelve a intentarlo en un momento.'
    else error.value = loginReason(e) ?? 'El correo o la contraseña no son correctos.'
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <NarrowPage title="Entrar">
    <p v-if="route.query.redirect" class="mt-3 font-reading text-reading">Hace falta una cuenta para seguir. Al entrar volverás a donde estabas.</p>
    <form class="mt-8 space-y-6" @submit.prevent="submit">
      <TextField v-model="email" label="Correo de la universidad" type="email" autocomplete="username" required />
      <TextField v-model="password" label="Contraseña" type="password" autocomplete="current-password" required />
      <NoticeBox v-if="error" tone="error">{{ error }}</NoticeBox>
      <BaseButton type="submit" :loading="loading">{{ loading ? 'Entrando' : 'Entrar' }}</BaseButton>
    </form>
    <p class="mt-8"><RouterLink class="link inline-flex min-h-11 items-center font-semibold" to="/reset-password">He olvidado mi contraseña</RouterLink></p>
    <p>¿Aún no tienes cuenta? <RouterLink class="link inline-flex min-h-11 items-center font-semibold" to="/register">Créala</RouterLink></p>
  </NarrowPage>
</template>
