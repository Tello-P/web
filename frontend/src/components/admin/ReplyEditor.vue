<script setup lang="ts">
import { computed, nextTick, ref, useTemplateRef, watch } from 'vue'
import { deleteReply, saveReply } from '../../api/admin'
import type { TeacherReply } from '../../types/ratings'
import ReplyNote from '../ratings/ReplyNote.vue'
import TextField from '../ui/TextField.vue'
import AdminAction from './AdminAction.vue'

const MAX = 1000
/** Respuesta del docente en una asignatura: texto plano ya acordado con él. */
const { linkId, subject, professor, reply, isPublic, reload } = defineProps<{
  linkId: string
  subject: string
  professor: string
  reply: TeacherReply | null
  /** Si la ficha o la asignatura no son públicas, la respuesta espera con ellas. */
  isPublic: boolean
  reload: () => Promise<void>
}>()

const editing = ref(false)
const text = ref('')
const error = ref('')
watch(text, () => { error.value = '' })
const root = useTemplateRef<HTMLElement>('root')
const length = computed(() => [...text.value.trim()].length)
const openLabel = computed(() => (reply ? 'Cambiar la respuesta' : 'Escribir la respuesta'))
const preview = computed(() => ({ text: text.value.trim(), date: new Date().toISOString() }))
const focus = async (selector: string) => { await nextTick(); root.value?.querySelector<HTMLElement>(selector)?.focus() }

function open() {
  text.value = reply?.text ?? ''
  error.value = ''
  editing.value = true
  void focus('textarea')
}
function close() {
  editing.value = false
  void focus('button')
}
function check() {
  error.value = !length.value ? 'Escribe el texto de la respuesta.'
    : length.value > MAX ? `Sobran ${length.value - MAX} caracteres.`
      : /<[a-z!/?]/i.test(text.value) ? 'Es texto plano: quita las etiquetas HTML.' : ''
  if (error.value) void focus('textarea')
  return !error.value
}
async function publish() {
  await saveReply(linkId, text.value.trim())
  await reload()
  close()
  return isPublic ? `Respuesta publicada en ${subject}.` : `Respuesta guardada en ${subject}. Se verá cuando sea pública.`
}
async function remove() {
  await deleteReply(linkId)
  await reload()
  return `Respuesta borrada de ${subject}.`
}
</script>

<template>
  <div ref="root">
    <div v-if="editing" class="mt-3 max-w-[70ch]">
      <TextField v-model="text" :label="`Respuesta en ${subject}`" multiline rows="8" :hint="`Texto plano, hasta ${MAX} caracteres. Se respetan los saltos de línea.`" :error="error" />
      <p class="mt-1 text-note text-ink-soft tabular-nums">{{ length }} de {{ MAX }}</p>
      <template v-if="length">
        <p class="mt-4 mb-2 font-semibold">Así se verá</p>
        <ReplyNote :reply="preview" :professor="professor" />
      </template>
      <div class="mt-4 flex flex-wrap items-center gap-x-4 gap-y-2">
        <AdminAction
          variant="primary" label="Publicar la respuesta" :about="subject" :check="check" :run="publish"
          :confirm="{
            title: '¿Publicar la respuesta?', text: `Saldrá en la ficha de ${professor} con el rótulo «Identidad comprobada»${isPublic ? '' : ' en cuanto sea pública'}.`,
            points: ['Publícala solo si has comprobado quién es y ha dado el visto bueno a este texto.', ...(reply ? ['Sustituye a la que hay, que se pierde.'] : [])],
          }"
        />
        <button type="button" class="link min-h-11" @click="close">Cancelar</button>
      </div>
    </div>
    <template v-else>
      <ReplyNote v-if="reply" class="mt-3" :reply="reply" :professor="professor" />
      <div class="mt-1 flex flex-wrap items-center gap-x-5">
        <button type="button" class="link min-h-11" :aria-label="`${openLabel}: ${subject}`" @click="open">{{ openLabel }}</button>
        <AdminAction v-if="reply" variant="quiet" label="Borrar la respuesta" :about="subject" :run="remove" :confirm="{ title: '¿Borrar la respuesta?', text: 'El texto se pierde y deja de verse en la ficha.' }" />
      </div>
    </template>
  </div>
</template>
