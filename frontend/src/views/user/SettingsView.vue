<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { changePassword, deleteAccount } from '../../api/auth'
import { exportMyData, submitDataRequest } from '../../api/users'
import BaseButton from '../../components/ui/BaseButton.vue'
import ChoiceField from '../../components/ui/ChoiceField.vue'
import LoadError from '../../components/ui/LoadError.vue'
import NoticeBox from '../../components/ui/NoticeBox.vue'
import TextField from '../../components/ui/TextField.vue'
import { useAuthStore } from '../../stores/auth'
import { errorMessage, fieldErrors } from '../../utils/errors'

const auth = useAuthStore()
const router = useRouter()

const loadFailed = ref(false)
async function load() {
  loadFailed.value = false
  await auth.loadMe().catch(() => { loadFailed.value = true })
}
onMounted(load)

const current = ref('')
const next = ref('')
const saving = ref(false)
const changed = ref(false)
const errors = ref<Record<string, string>>({})
const failure = ref('')

async function savePassword() {
  saving.value = true
  changed.value = false
  errors.value = {}
  failure.value = ''
  try {
    await changePassword(current.value, next.value)
    changed.value = true
    current.value = ''
    next.value = ''
  } catch (e) {
    errors.value = fieldErrors(e)
    if (!Object.keys(errors.value).length) failure.value = errorMessage(e, 'No se ha podido cambiar. Vuelve a intentarlo.')
  } finally {
    saving.value = false
  }
}

const password = ref('')
const exporting = ref(false)
const exportError = ref('')
const exported = ref(false)

async function download() {
  exporting.value = true
  exportError.value = ''
  exported.value = false
  try {
    const data = await exportMyData(password.value)
    const url = URL.createObjectURL(new Blob([JSON.stringify(data, null, 2)], { type: 'application/json' }))
    const link = Object.assign(document.createElement('a'), { href: url, download: 'mis-datos-docentrate.json' })
    link.click()
    URL.revokeObjectURL(url)
    password.value = ''
    exported.value = true
  } catch (e) {
    exportError.value = fieldErrors(e).password ?? errorMessage(e, 'No se han podido descargar. Vuelve a intentarlo.')
  } finally {
    exporting.value = false
  }
}

const REQUESTS = [{ value: 'rectificacion' as const, text: 'Corregir un dato' }, { value: 'oposicion' as const, text: 'Oponerme a un uso' }]
const request = ref<(typeof REQUESTS)[number]['value'] | null>(null)
const message = ref('')
const asked = ref(false)
const asking = ref(false)
const requestDone = ref(false)
const requestFailure = ref('')

async function ask() {
  asked.value = true
  requestFailure.value = ''
  if (!request.value || !message.value.trim()) return
  asking.value = true
  try {
    await submitDataRequest({ subject: 'account', type: request.value, requesterName: '', requesterEmail: '', message: message.value.trim(), honeypot: '' })
    requestDone.value = true
  } catch (e) {
    requestFailure.value = errorMessage(e, 'No se ha podido enviar. Vuelve a intentarlo.')
  } finally {
    asking.value = false
  }
}

const WORD = 'BAJA'
const confirmation = ref('')
const deleting = ref(false)
const deleteError = ref('')

async function remove() {
  deleteError.value = ''
  if (confirmation.value.trim().toUpperCase() !== WORD) {
    deleteError.value = `Escribe ${WORD} para confirmarlo.`
    return
  }
  deleting.value = true
  try {
    const me = await auth.loadMe()
    await deleteAccount(me.id)
    // Borra también los borradores de esta pestaña.
    await auth.logout()
    await router.push({ name: 'home' })
  } catch {
    deleteError.value = 'No se ha podido dar de baja. Vuelve a intentarlo.'
  } finally {
    deleting.value = false
  }
}
</script>

<template>
  <div class="page pt-8 pb-24 sm:pt-12">
    <h1 class="text-name font-extrabold tracking-[-0.025em]">Mi cuenta</h1>
    <LoadError v-if="loadFailed" class="mt-8" text="No se han podido cargar tus datos." @retry="load" />
    <p v-else-if="auth.me?.university" class="mt-3 max-w-reading font-reading text-reading">Tu cuenta es de {{ auth.me.university.name }}. Puedes reseñar a cualquiera de sus docentes.</p>

    <section class="mt-12 max-w-md">
      <h2 class="text-heading font-bold">Cambiar la contraseña</h2>
      <form class="mt-5 space-y-6" @submit.prevent="savePassword">
        <TextField v-model="current" label="Contraseña actual" type="password" autocomplete="current-password" required :error="errors.currentPassword" />
        <TextField v-model="next" label="Contraseña nueva" type="password" autocomplete="new-password" required minlength="12" hint="Al menos 12 caracteres." :error="errors.newPassword" />
        <NoticeBox v-if="failure" tone="error">{{ failure }}</NoticeBox>
        <NoticeBox v-if="changed" tone="done">Contraseña cambiada.</NoticeBox>
        <BaseButton type="submit" variant="secondary" :loading="saving">Cambiar contraseña</BaseButton>
      </form>
    </section>

    <section class="mt-16 max-w-reading">
      <h2 class="text-heading font-bold">Mis datos</h2>
      <p class="mt-3 font-reading text-reading">Descarga un archivo con todo lo que guardamos unido a tu cuenta: correo, universidad, reseñas, denuncias y solicitudes. Te pedimos la contraseña porque ahí sale qué reseñas son tuyas.</p>
      <form class="mt-5 max-w-md space-y-5" @submit.prevent="download">
        <TextField v-model="password" label="Tu contraseña" type="password" autocomplete="current-password" required :error="exportError" />
        <NoticeBox v-if="exported" tone="done">Descargado. Guárdalo en un sitio seguro.</NoticeBox>
        <BaseButton type="submit" variant="secondary" :loading="exporting">Descargar mis datos</BaseButton>
      </form>

      <h3 class="mt-10 text-lead font-bold">Otra petición sobre mis datos</h3>
      <NoticeBox v-if="requestDone" tone="done" class="mt-4">Recibida. Te contestaremos al correo de tu cuenta en un mes como máximo.</NoticeBox>
      <form v-else novalidate class="mt-4 max-w-md space-y-6" @submit.prevent="ask">
        <ChoiceField v-model="request" label="¿Qué necesitas?" :options="REQUESTS" :error="asked && !request ? 'Elige qué necesitas.' : ''" />
        <TextField v-model="message" label="Explícanoslo" multiline maxlength="2000" hint="Solo lo lee quien gestiona la web, sin ver tu correo." :error="asked && !message.trim() ? 'Cuéntanos qué necesitas.' : ''" />
        <NoticeBox v-if="requestFailure" tone="error">{{ requestFailure }}</NoticeBox>
        <BaseButton type="submit" variant="secondary" :loading="asking">Enviar petición</BaseButton>
      </form>
    </section>

    <section class="mt-16 max-w-reading">
      <h2 class="text-heading font-bold">Darme de baja</h2>
      <div class="mt-3 space-y-3 font-reading text-reading">
        <p>Tus reseñas dejarán de verse y de contar en las notas, y borraremos tu correo y tu universidad. Es inmediato y no se puede deshacer.</p>
        <p>Queda una fila sin datos tuyos, para que las decisiones de moderación sigan teniendo sentido.</p>
      </div>
      <form class="mt-6 max-w-md space-y-5" @submit.prevent="remove">
        <TextField v-model="confirmation" :label="`Escribe ${WORD} para confirmar`" autocomplete="off" :error="deleteError" />
        <BaseButton type="submit" variant="secondary" :loading="deleting">Dar de baja mi cuenta</BaseButton>
      </form>
    </section>
  </div>
</template>
