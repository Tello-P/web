<script setup lang="ts">
import { nextTick, ref } from 'vue'
import { register } from '../../api/auth'
import NarrowPage from '../../components/layout/NarrowPage.vue'
import BaseButton from '../../components/ui/BaseButton.vue'
import NoticeBox from '../../components/ui/NoticeBox.vue'
import TextField from '../../components/ui/TextField.vue'
import { focusHeading } from '../../composables/usePage'
import { errorMessage, fieldErrors } from '../../utils/errors'

const email = ref('')
const password = ref('')
const errors = ref<Record<string, string>>({})
const failure = ref('')
const loading = ref(false)
// La cuenta nace sin verificar: hasta abrir el enlace no se puede entrar.
const sentTo = ref('')

async function submit() {
  errors.value = {}
  failure.value = ''
  loading.value = true
  try {
    await register({ email: email.value, plainPassword: password.value })
    sentTo.value = email.value
    await nextTick()
    focusHeading()
  } catch (e) {
    errors.value = fieldErrors(e)
    if (!Object.keys(errors.value).length) failure.value = errorMessage(e, 'No hemos podido crear la cuenta. Vuelve a intentarlo en un momento.')
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <NarrowPage v-if="sentTo" key="sent" title="Mira tu correo">
    <p class="mt-4 font-reading text-reading">Hemos escrito a <strong class="break-words">{{ sentTo }}</strong>. Abre el enlace para activar la cuenta; caduca en 24 horas.</p>
    <p class="mt-3 font-reading text-reading">Si no llega en unos minutos, mira en el correo no deseado.</p>
    <button type="button" class="link mt-5 min-h-11 font-semibold" @click="sentTo = ''">Me he equivocado de correo</button>
  </NarrowPage>
  <NarrowPage v-else key="form" title="Crear cuenta">
    <p class="mt-4 font-reading text-reading">Solo para estudiantes. Tu correo sirve para comprobarlo y no se enseña nunca, ni a quien administra la web.</p>
    <form class="mt-8 space-y-6" @submit.prevent="submit">
      <div>
        <TextField v-model="email" label="Correo de la universidad" type="email" autocomplete="username" required :error="errors.email" />
        <p v-if="errors.email?.includes('Para docentes')" class="mt-1"><RouterLink class="link inline-flex min-h-11 items-center font-semibold" to="/para-docentes">Ir a Para docentes</RouterLink></p>
        <p v-else-if="errors.email" class="mt-1"><RouterLink class="link inline-flex min-h-11 items-center font-semibold" to="/contacto">Mi universidad no está</RouterLink></p>
      </div>
      <TextField v-model="password" label="Contraseña" type="password" autocomplete="new-password" required minlength="12" hint="Al menos 12 caracteres. Una frase es más fácil de recordar." :error="errors.plainPassword" />
      <NoticeBox v-if="failure" tone="error">{{ failure }}</NoticeBox>
      <BaseButton type="submit" :loading="loading">{{ loading ? 'Creando' : 'Crear cuenta' }}</BaseButton>
    </form>
    <p class="mt-8 text-note text-ink-soft">Al crearla aceptas las <RouterLink class="link" to="/normas">normas</RouterLink>. Lee cómo tratamos tus datos en <RouterLink class="link" to="/privacidad">Privacidad</RouterLink>.</p>
    <p class="mt-3">¿Ya tienes cuenta? <RouterLink class="link inline-flex min-h-11 items-center font-semibold" to="/login">Entra</RouterLink></p>
  </NarrowPage>
</template>
