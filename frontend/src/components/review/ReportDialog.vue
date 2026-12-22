<script setup lang="ts">
import { computed, nextTick, reactive, ref, useTemplateRef, watch } from 'vue'
import type { ReportInput, ReportReason } from '../../types/ratings'
import { focusFirstError } from '../../utils/focus'
import BaseButton from '../ui/BaseButton.vue'
import BaseDialog from '../ui/BaseDialog.vue'
import ChoiceField from '../ui/ChoiceField.vue'
import HoneypotField from '../ui/HoneypotField.vue'
import NoticeBox from '../ui/NoticeBox.vue'
import TextField from '../ui/TextField.vue'

/** Avisar de un error o denunciar, sin cuenta. `status` lo lleva quien envía. */
const { about, status = 'idle', targets = [] } = defineProps<{
  about: string
  status?: 'idle' | 'sending' | 'done' | 'error'; error?: string
  /** Si lo que está mal puede ser una de varias cosas, se pregunta cuál. */
  targets?: { value: string; text: string }[]
}>()
const emit = defineEmits<{ submit: [ReportInput, target: string | null] }>()
const open = defineModel<boolean>('open', { default: false })

const reasons: { value: ReportReason; text: string }[] = [
  { value: 'wrong_data', text: 'Un dato está mal' },
  { value: 'inappropriate', text: 'Es inapropiado' },
  { value: 'illegal', text: 'Creo que es ilegal' },
  { value: 'other', text: 'Otro motivo' },
]
const form = reactive({
  target: null as string | null, reason: null as ReportReason | null, text: '', email: '', honeypot: '' })
const tried = ref(false)
watch(open, (now) => { if (now) { Object.assign(form, { target: null, reason: null, text: '', email: '', honeypot: '' }); tried.value = false } })

const needsText = computed(() => form.reason === 'illegal' || form.reason === 'other')
const errors = computed(() => tried.value ? {
  target: targets.length && !form.target ? 'Elige qué está mal.' : '',
  reason: form.reason ? '' : 'Elige un motivo.',
  text: needsText.value && !form.text.trim() ? 'Cuéntanos qué has visto para poder revisarlo.' : '',
  email: form.reason === 'illegal' && !form.email.trim() ? 'Escribe un correo: tenemos que poder contestarte.' : '',
} : { target: '', reason: '', text: '', email: '' })

const root = useTemplateRef<HTMLFormElement>('root')

async function submit() {
  tried.value = true
  if (!form.reason || Object.values(errors.value).some(Boolean)) {
    await nextTick()
    focusFirstError(root.value)
    return
  }
  emit('submit', {
    reason: form.reason,
    honeypot: form.honeypot,
    ...(form.text.trim() && { reasonOtherText: form.text.trim() }),
    ...(form.email.trim() && { contactEmail: form.email.trim() }),
  }, form.target)
}
</script>

<template>
  <BaseDialog
    v-model:open="open"
    :title="status === 'done' ? 'Recibido, lo estamos revisando' : '¿Qué está mal?'"
    :description="status === 'done' ? undefined : `Sobre ${about}. Lo lee una persona del equipo y no se publica lo que escribas.`"
  >
    <div v-if="status === 'done'" role="status">
      <p class="font-reading text-reading">Lo mirará una persona del equipo. Hasta que decida, no se retira nada. Si nos has dejado un correo, te contaremos en qué queda.</p>
      <BaseButton class="mt-6" @click="open = false">Volver a la ficha</BaseButton>
    </div>
    <form v-else ref="root" novalidate class="space-y-6" @submit.prevent="submit">
      <ChoiceField v-if="targets.length" v-model="form.target" label="¿Dónde está el error?" :options="targets" :error="errors.target" />
      <ChoiceField v-model="form.reason" label="Motivo" :options="reasons" :error="errors.reason" />
      <TextField v-model="form.text" label="Qué has visto" multiline maxlength="1000" :optional="!needsText" :error="errors.text" />
      <TextField v-model="form.email" label="Tu correo" type="email" autocomplete="email" :optional="form.reason !== 'illegal'" hint="Solo para contestarte." :error="errors.email" />
      <HoneypotField v-model="form.honeypot" />
      <NoticeBox v-if="status === 'error'" tone="error" title="No se ha podido enviar">{{ error ?? 'Lo que has escrito sigue aquí. Vuelve a intentarlo.' }}</NoticeBox>
      <BaseButton type="submit" :loading="status === 'sending'">Enviar aviso</BaseButton>
    </form>
  </BaseDialog>
</template>
