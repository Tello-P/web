<script setup lang="ts">
import { ref } from 'vue'
import AppShell from '../../components/layout/AppShell.vue'
import WordMark from '../../components/layout/WordMark.vue'
import AnswerSummary from '../../components/ratings/AnswerSummary.vue'
import CalculationDialog from '../../components/ratings/CalculationDialog.vue'
import ProvenanceLine from '../../components/ratings/ProvenanceLine.vue'
import ReplyNote from '../../components/ratings/ReplyNote.vue'
import ReportedNotice from '../../components/ratings/ReportedNotice.vue'
import ReviewProgress from '../../components/ratings/ReviewProgress.vue'
import ScoreFigure from '../../components/ratings/ScoreFigure.vue'
import ReportDialog from '../../components/review/ReportDialog.vue'
import ReviewRow from '../../components/review/ReviewRow.vue'
import SearchBox from '../../components/search/SearchBox.vue'
import BaseButton from '../../components/ui/BaseButton.vue'
import ChoiceField from '../../components/ui/ChoiceField.vue'
import EmptyState from '../../components/ui/EmptyState.vue'
import NoticeBox from '../../components/ui/NoticeBox.vue'
import ScaleField from '../../components/ui/ScaleField.vue'
import SelectField from '../../components/ui/SelectField.vue'
import TagPicker from '../../components/ui/TagPicker.vue'
import TextField from '../../components/ui/TextField.vue'
import YesNoField from '../../components/ui/YesNoField.vue'
import type { ScoreSummary } from '../../types/ratings'
import SheetSection from './SheetSection.vue'
import { longReply, professor, reviews, search, shortReply, summary, tags } from './mock'

const screens = [
  ['Portada', '/_diseno/portada'], ['Ficha', '/_diseno/docente'], ['Ficha con denuncias', '/_diseno/docente?denuncias'],
  ['Ficha con 3 reseñas', '/_diseno/docente?asignatura=ps3'], ['Formulario', '/_diseno/resena'], ['404', '/_diseno/404'],
]
const colors = [
  ['ink', 'Texto', 'bg-ink'], ['ink-soft', 'Texto secundario', 'bg-ink-soft'], ['petrol', 'Acción y dato', 'bg-petrol'], ['petrol-deep', 'Al pasar por encima', 'bg-petrol-deep'],
  ['petrol-tint', 'Realce', 'bg-petrol-tint'], ['petrol-wash', 'Superficie', 'bg-petrol-wash'], ['edge', 'Borde de control', 'bg-edge'], ['line', 'Filete entre reseñas', 'bg-line'],
  ['you', 'Solo «tú»', 'bg-you'], ['fault', 'Solo errores', 'bg-fault'],
]
const query = ref('')
const scale = ref<number | null>(null)
const chosen = ref<number | null>(8)
const yes = ref<boolean | null>(true)
const none = ref<boolean | null>(null)
const attendance = ref<string | null>(null)
const attendanceOptions = [{ value: 'essential', text: 'Imprescindible' }, { value: 'counts', text: 'Cuenta para la nota' }, { value: 'optional', text: 'Opcional' }]
const few = ref<string[]>([tags[0].id])
const full = ref(tags.slice(0, 5).map((t) => t.id))
const sort = ref('useful')
const text = ref('')
const report = ref<'idle' | 'sending' | 'done' | 'error' | null>(null)

const subjects = summary.subjects
const forty = subjects[0].published ? subjects[0] : null
const twelve = subjects[1].published ? subjects[1] : null
const many: ScoreSummary = { average: 6.9, distribution: [2, 4, 7, 13, 24, 38, 52, 41, 17, 6] }
</script>

<template>
  <AppShell>
    <div class="page pt-10 pb-24">
      <h1 class="text-name font-extrabold tracking-[-0.025em]">Hoja de componentes</h1>
      <p class="mt-3 max-w-reading font-reading text-reading">Solo existe en desarrollo. Personas, universidades y cifras son inventadas.</p>
      <p class="mt-4 flex flex-wrap gap-x-6"><RouterLink v-for="[t, to] in screens" :key="to" :to="to" class="link inline-flex min-h-11 items-center font-semibold">{{ t }}</RouterLink></p>

      <SheetSection title="Color">
        <ul class="grid grid-cols-2 gap-5 sm:grid-cols-5">
          <li v-for="[name, use, bg] in colors" :key="name"><span :class="['block h-16 rounded-panel', bg]" /><strong class="mt-2 block">{{ name }}</strong><span class="text-note text-ink-soft">{{ use }}</span></li>
        </ul>
      </SheetSection>
      <SheetSection title="Letra">
        <div class="space-y-4">
          <p class="text-display font-extrabold tracking-[-0.035em]">Cómo da clase</p>
          <p class="text-name font-extrabold tracking-[-0.025em]">Íñigo Peñalver</p>
          <p class="text-title font-bold tracking-tight">Cálculo I</p>
          <p class="text-heading font-bold">En la evaluación</p>
          <p class="text-lead font-bold">¿Qué curso la hiciste?</p>
          <p class="max-w-reading font-reading text-reading">Source Serif 4 para lo que se lee: explicaciones y respuestas de docentes. «¿Corrige rápido?», áéíóúüñ, 7,4 / 10.</p>
          <p class="text-body">Schibsted Grotesk para todo lo demás.</p>
          <p class="text-note text-ink-soft">40 estudiantes verificados, cursos 2023‑24 a 2025‑26</p>
          <WordMark />
        </div>
      </SheetSection>
      <SheetSection title="Botones">
        <div class="flex flex-wrap items-center gap-3">
          <BaseButton>Publicar reseña</BaseButton><BaseButton variant="secondary">Ver 10 más</BaseButton>
          <BaseButton loading>Publicando</BaseButton><BaseButton disabled>No disponible</BaseButton>
          <span class="rounded-panel bg-petrol p-3 [--focus:var(--color-you)]"><BaseButton variant="inverse">Escribir una reseña</BaseButton></span>
          <button type="button" class="link min-h-11 px-2">Enlace en texto</button>
        </div>
      </SheetSection>
      <SheetSection title="Campos">
        <div class="grid max-w-3xl gap-6 sm:grid-cols-2">
          <TextField v-model="text" label="Correo de la universidad" type="email" hint="No se publica." />
          <TextField label="Correo de la universidad" model-value="ana@gmail.com" error="Usa tu correo de la universidad, no uno personal." />
          <TextField label="Qué has visto" multiline optional />
          <TextField label="Universidad" model-value="Universidad de Ribalta" disabled />
          <SelectField v-model="sort" label="Ordenar por" :options="[{ value: 'useful', text: 'Más útiles' }, { value: 'recent', text: 'Curso más reciente' }]" />
        </div>
        <SearchBox v-model:query="query" class="mt-8 max-w-xl" :groups="search(query)" />
      </SheetSection>
      <SheetSection title="Nota del 1 al 10">
        <div class="max-w-2xl space-y-9">
          <ScaleField v-model="scale" label="Dificultad" low="Muy fácil" high="Muy difícil" />
          <ScaleField v-model="chosen" label="Valoración global" low="Muy baja" high="Muy alta" />
          <ScaleField label="Carga de trabajo" low="Muy ligera" high="Muy alta" error="Elige una nota de carga de trabajo." />
        </div>
      </SheetSection>
      <SheetSection title="Preguntas opcionales">
        <div class="max-w-2xl space-y-7">
          <YesNoField v-model="none" label="¿Corrige rápido?" />
          <YesNoField v-model="yes" label="¿Hay parciales?" />
          <ChoiceField v-model="attendance" optional label="¿Hace falta ir a clase?" :options="attendanceOptions" />
          <ChoiceField label="¿Qué curso la hiciste?" :options="[{ value: 1, text: '2025‑26' }, { value: 2, text: '2024‑25' }]" error="Elige el curso en el que la hiciste." />
          <TagPicker v-model="few" label="Etiquetas" :options="tags" />
          <TagPicker v-model="full" label="Etiquetas, con el máximo elegido" :options="tags" />
        </div>
      </SheetSection>
      <SheetSection title="Notas con su reparto">
        <div class="grid gap-x-12 gap-y-14 md:grid-cols-2">
          <ScoreFigure v-if="forty" measure="global" :score="forty.scores.global" :count="40" :years="forty.academicYears" />
          <ScoreFigure v-if="twelve" measure="global" :score="twelve.scores.global" :count="12" :years="twelve.academicYears" />
          <ScoreFigure measure="workload" :score="{ average: 6.4, distribution: [0, 0, 0, 0, 1, 2, 1, 1, 0, 0] }" :count="5" :years="{ from: 2025, to: 2025 }" />
          <ScoreFigure measure="difficulty" :score="many" :count="204" :years="{ from: 2021, to: 2025 }" />
        </div>
        <div class="mt-6"><CalculationDialog :min="5" /></div>
      </SheetSection>
      <SheetSection title="Procedencia">
        <ProvenanceLine :count="12" :years="{ from: 2023, to: 2025 }" /><ProvenanceLine :count="5" :years="{ from: 2025, to: 2025 }" /><ProvenanceLine :count="52" combined />
      </SheetSection>
      <SheetSection title="Respuestas resumidas">
        <ul class="space-y-4">
          <AnswerSummary :answer="{ key: 'explainsWell', yes: 8, no: 2 }" /><AnswerSummary :answer="{ key: 'gradesQuickly', yes: 1, no: 11 }" />
          <AnswerSummary :answer="{ key: 'hasPartialExams', yes: 33, no: 4 }" /><AnswerSummary :answer="{ key: 'wrongAnswerPenalty', yes: 2, no: 0 }" />
          <AnswerSummary :answer="{ key: 'allowsMaterialInExam', yes: 0, no: 0 }" />
        </ul>
      </SheetSection>
      <SheetSection title="Camino a cinco">
        <div class="grid gap-10 sm:grid-cols-2"><ReviewProgress :count="0" /><ReviewProgress :count="3" /><ReviewProgress :count="4" mine /><ReviewProgress :count="5" mine /></div>
      </SheetSection>
      <SheetSection title="Una reseña">
        <ul class="@container"><ReviewRow v-for="r in reviews.slice(0, 5)" :key="r.publicId" :review="r" /><ReviewRow :review="{ ...reviews[6], tags: [], attendance: null, explainsWell: null, accessible: null, gradesQuickly: null, hasRecordedClassesOrOnlineMaterial: null, hasPartialExams: null, examIsTest: null, allowsMaterialInExam: null, sharesSampleExams: null, examMatchesClass: null, likeCount: 0 }" show-subject /></ul>
      </SheetSection>
      <SheetSection title="Respuesta del docente">
        <div class="space-y-6"><ReplyNote :reply="shortReply" :professor="professor.fullName" /><ReplyNote :reply="longReply" :professor="professor.fullName" /></div>
      </SheetSection>
      <SheetSection title="Contenido denunciado">
        <div class="space-y-6"><ReportedNotice level="page" /><ReportedNotice level="subject" /><ReportedNotice level="review" /></div>
        <div class="mt-6 flex flex-wrap gap-3">
          <BaseButton variant="secondary" @click="report = 'idle'">Avisar de un error</BaseButton>
          <BaseButton variant="secondary" @click="report = 'error'">Fallo al enviar</BaseButton>
          <BaseButton variant="secondary" @click="report = 'done'">Confirmación</BaseButton>
        </div>
        <ReportDialog :open="report !== null" :status="report ?? 'idle'" :about="`la ficha de ${professor.fullName}`" @update:open="report = null" @submit="report = 'done'" />
      </SheetSection>
      <SheetSection title="Avisos">
        <div class="max-w-2xl space-y-4">
          <NoticeBox title="Las reseñas de este curso se abren en febrero">Mientras tanto puedes reseñar asignaturas de cursos anteriores.</NoticeBox>
          <NoticeBox tone="done" title="Reseña actualizada">El resumen ya cuenta con los cambios.</NoticeBox>
          <NoticeBox tone="error" title="No se ha publicado">Has perdido la conexión. Lo que has contestado sigue aquí: vuelve a intentarlo.</NoticeBox>
        </div>
      </SheetSection>
      <SheetSection title="Vacío">
        <EmptyState title="Todavía no has escrito ninguna reseña"><p>Busca una asignatura que hayas cursado. Con tres notas basta.</p><template #actions><BaseButton>Buscar una asignatura</BaseButton></template></EmptyState>
      </SheetSection>
    </div>
  </AppShell>
</template>
