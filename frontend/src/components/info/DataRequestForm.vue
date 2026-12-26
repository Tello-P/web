<script setup lang="ts">
import { computed, nextTick, reactive, ref, useTemplateRef } from 'vue'
import { submitDataRequest } from '../../api/users'
import type { DataRequestType } from '../../types/api'
import { errorMessage } from '../../utils/errors'
import { focusFirstError } from '../../utils/focus'
import ProfessorPicker from '../admin/ProfessorPicker.vue'
import BaseButton from '../ui/BaseButton.vue'
import ChoiceField from '../ui/ChoiceField.vue'
import FieldError from '../ui/FieldError.vue'
import HoneypotField from '../ui/HoneypotField.vue'
import NoticeBox from '../ui/NoticeBox.vue'
import TextField from '../ui/TextField.vue'

/**
 * Réplica y derechos sobre los datos, sin cuenta. Lo primero es de quién son: sin
 * eso no se pueden encontrar. Quien tiene cuenta lo pide desde ella.
 */
const { subject, professor = null } = defineProps<{ subject: 'professor' | 'other'; professor?: { id: string; fullName: string } | null }>()
defineEmits<{ detach: [] }>()

interface Kind { value: DataRequestType; text: string; what: string }
const access: Kind = { value: 'acceso', text: 'Saber qué datos hay', what: 'Te enviamos una copia de los datos que tenemos sobre ti.' }
const KINDS: Record<'professor' | 'other', Kind[]> = {
  professor: [
    { value: 'replica', text: 'Responder', what: 'Te escribiremos para hablarlo y comprobar que eres tú. Acordamos el texto, de hasta 1000 caracteres, y lo publicamos junto a la asignatura. Nada se publica sin tu visto bueno.' },
    { value: 'rectificacion', text: 'Corregir un dato', what: 'Un nombre mal escrito, una asignatura que no impartes, un grado equivocado. Cuéntanos qué pone y qué debería poner.' },
    { value: 'oposicion', text: 'Oponerme a aparecer', what: 'Estudiamos tu caso. Si se acepta, la ficha y sus reseñas dejan de ser públicas y no se admiten nuevas.' },
    { value: 'supresion', text: 'Borrar mis datos', what: 'Si se acepta, quitamos tu nombre, tus respuestas y tus reseñas. Guardamos solo un código que no permite reconstruir el nombre, para que nadie vuelva a proponer tu ficha.' },
    access,
  ],
  other: [
    access,
    { value: 'rectificacion', text: 'Corregir un dato', what: 'Cuéntanos qué está mal y cómo debería ser.' },
    { value: 'supresion', text: 'Borrar mis datos', what: 'Borramos tu correo y lo que escribiste en denuncias y solicitudes ya cerradas.' },
    { value: 'oposicion', text: 'Oponerme a su uso', what: 'Cuéntanos a qué te opones y lo estudiamos.' },
  ],
}
const kinds = computed(() => KINDS[subject])
const form = reactive({ type: null as DataRequestType | null, picked: '', about: '', name: '', email: '', message: '', honeypot: '' })
const notListed = ref(false)
const chosen = computed(() => kinds.value.find((k) => k.value === form.type))
const needsAbout = computed(() => subject === 'other' || (!professor && notListed.value))
const needsMessage = computed(() => form.type === 'replica' || form.type === 'rectificacion' || (subject === 'other' && form.type === 'oposicion'))
const tried = ref(false)
const need = (missing: boolean, text: string) => (tried.value && missing ? text : '')
const errors = computed(() => ({
  sheet: need(subject === 'professor' && !professor && !notListed.value && !form.picked, 'Busca tu nombre y elige tu ficha.'),
  about: need(needsAbout.value && !form.about.trim(), subject === 'other' ? 'Dinos de qué nos conoces, para poder encontrar tus datos.' : 'Dinos tu universidad y qué asignaturas das.'),
  type: need(!form.type, 'Elige qué necesitas.'),
  name: need(!form.name.trim(), 'Escribe tu nombre y apellidos.'),
  email: need(!/^\S+@\S+\.\S+$/.test(form.email.trim()), 'Escribe un correo en el que podamos contestarte.'),
  message: need(needsMessage.value && !form.message.trim(), 'Cuéntanos qué quieres decir o corregir.'),
}))

const status = ref<'idle' | 'sending' | 'done'>('idle')
const failure = ref('')
const root = useTemplateRef<HTMLFormElement>('root')
const receipt = useTemplateRef('receipt')

async function submit() {
  tried.value = true
  failure.value = ''
  if (!form.type || Object.values(errors.value).some(Boolean)) {
    await nextTick()
    focusFirstError(root.value)
    return
  }
  status.value = 'sending'
  const sheet = professor?.id ?? (notListed.value ? '' : form.picked)
  try {
    await submitDataRequest({
      subject, type: form.type, requesterName: form.name.trim(), requesterEmail: form.email.trim(), message: form.message.trim(), honeypot: form.honeypot,
      ...(subject === 'professor' && sheet && { professor: `/api/professors/${sheet}` }),
      ...(needsAbout.value && { about: form.about.trim() }),
    })
    status.value = 'done'
    await nextTick()
    receipt.value?.focus()
  } catch (e) {
    failure.value = errorMessage(e, 'Lo que has escrito sigue aquí. Vuelve a intentarlo.')
    status.value = 'idle'
  }
}
</script>

<template>
  <div v-if="status === 'done'" class="rounded-panel bg-petrol-wash p-6 sm:p-8">
    <h3 ref="receipt" tabindex="-1" class="text-heading font-bold">Confirma tu correo</h3>
    <p class="mt-2 font-reading text-reading">Te hemos enviado un enlace a <strong class="break-words">{{ form.email }}</strong>. Ábrelo para que empecemos: así sabemos que nadie ha escrito en tu nombre. Después comprobaremos quién eres y te contestaremos a ese correo.</p>
  </div>
  <form v-else ref="root" novalidate class="relative space-y-7" @submit.prevent="submit">
    <p v-if="professor" class="rounded-panel bg-petrol-wash px-5 py-3">Sobre la ficha de <strong>{{ professor.fullName }}</strong>. <button type="button" class="link min-h-11 font-semibold" @click="$emit('detach')">No es esta</button></p>
    <div v-else-if="subject === 'professor'">
      <template v-if="!notListed">
        <ProfessorPicker v-model="form.picked" label="Busca tu ficha por tu nombre" />
        <FieldError v-if="errors.sheet" :text="errors.sheet" />
      </template>
      <TextField v-else v-model="form.about" label="Universidad y asignaturas que das" maxlength="500" :error="errors.about" />
      <button type="button" class="link mt-1 min-h-11 font-semibold" @click="notListed = !notListed">{{ notListed ? 'Buscar mi ficha' : 'No la encuentro' }}</button>
    </div>
    <TextField v-else v-model="form.about" label="¿De qué nos conoces?" hint="Por ejemplo: «denuncié una ficha con este correo»." maxlength="500" :error="errors.about" />
    <div>
      <ChoiceField v-model="form.type" label="¿Qué necesitas?" :options="kinds" :error="errors.type" />
      <p v-if="chosen" class="mt-3 font-reading text-reading" aria-live="polite">{{ chosen.what }}</p>
    </div>
    <TextField v-model="form.name" label="Nombre y apellidos" autocomplete="name" maxlength="200" :error="errors.name" />
    <TextField
      v-model="form.email" label="Correo" type="email" autocomplete="email" maxlength="180" :error="errors.email"
      :hint="subject === 'professor' ? 'Usa el de la universidad: es lo que más ayuda a comprobar que eres tú. No se publica.' : 'El mismo que usaste aquí: por él encontramos tus datos. No se publica.'"
    />
    <TextField v-model="form.message" label="Mensaje" multiline maxlength="2000" :optional="!needsMessage" hint="Es privado: solo lo lee quien gestiona la web." :error="errors.message" />
    <HoneypotField v-model="form.honeypot" />
    <NoticeBox v-if="failure" tone="error" title="No se ha podido enviar">{{ failure }}</NoticeBox>
    <BaseButton type="submit" :loading="status === 'sending'">Enviar solicitud</BaseButton>
  </form>
</template>
