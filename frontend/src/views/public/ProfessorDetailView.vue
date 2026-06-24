<script setup lang="ts">
import { ref, onMounted, computed } from 'vue'
import { getProfessor, listProfessorSubjects, getSubject } from '../../api/professors'
import { listReviewsByProfessor, listReviewTags, createReview, likeReview } from '../../api/reviews'
import { useAuthStore } from '../../stores/auth'
import type { Professor, ProfessorSubject, ReviewOutput, ReviewTag } from '../../types/api'

const props = defineProps<{ id: string }>()
const auth = useAuthStore()

const professor = ref<Professor | null>(null)
const reviews = ref<ReviewOutput[]>([])
const subjectOptions = ref<{ professorSubjectIri: string; subjectName: string }[]>([])
const tags = ref<ReviewTag[]>([])

const selectedProfessorSubject = ref('')
const scoreGlobal = ref(8)
const scoreEase = ref(8)
const scoreLearning = ref(8)
const description = ref('')
const tips = ref('')
const academicYear = ref(new Date().getFullYear())
const selectedTags = ref<string[]>([])

const formError = ref<string | null>(null)
const submitting = ref(false)

async function loadAll() {
  const [profData, reviewsData, tagsData, professorSubjects] = await Promise.all([
    getProfessor(props.id),
    listReviewsByProfessor(props.id),
    listReviewTags(),
    listProfessorSubjects(props.id),
  ])
  professor.value = profData
  reviews.value = reviewsData
  tags.value = tagsData

  subjectOptions.value = await Promise.all(
    professorSubjects.map(async (ps: ProfessorSubject) => {
      const subject = await getSubject(ps.subject)
      return { professorSubjectIri: ps['@id'], subjectName: subject.name }
    }),
  )
  if (subjectOptions.value.length > 0) {
    selectedProfessorSubject.value = subjectOptions.value[0].professorSubjectIri
  }
}

onMounted(loadAll)

const averageLabel = computed(() => professor.value?.globalRatingCache.toFixed(1) ?? '—')

async function submitReview() {
  formError.value = null
  submitting.value = true
  try {
    await createReview({
      professorSubject: selectedProfessorSubject.value,
      scoreGlobal: scoreGlobal.value,
      scoreEase: scoreEase.value,
      scoreLearning: scoreLearning.value,
      description: description.value,
      tips: tips.value,
      academicYear: academicYear.value,
      tags: selectedTags.value,
    })
    description.value = ''
    tips.value = ''
    selectedTags.value = []
    // Los agregados se calculan en backend: tras crear, recargamos en vez
    // de actualizar la media localmente.
    await loadAll()
  } catch (e: unknown) {
    const status = (e as { response?: { status?: number } })?.response?.status
    const detail = (e as { response?: { data?: { detail?: string } } })?.response?.data?.detail
    if (status === 409) {
      // El cooldown se reinicia con cada edición (incluida la propia
      // creación inicial): el mensaje aclara que es por la última vez que
      // se tocó esta reseña, no por la reseña original, para que una
      // corrección menor no sorprenda al usuario con 30 días de espera.
      formError.value = detail
        ? `${detail} (el plazo se cuenta desde tu última edición de esta reseña, no desde la primera vez que la creaste)`
        : 'Ya reseñaste esto recientemente.'
    } else {
      formError.value = 'No se pudo enviar la reseña.'
    }
  } finally {
    submitting.value = false
  }
}

async function toggleLike(reviewId: string) {
  await likeReview(reviewId)
}
</script>

<template>
  <div v-if="professor" class="space-y-8">
    <header>
      <h1 class="text-2xl font-semibold">{{ professor.fullName }}</h1>
      <p class="text-gray-600">
        Media: <strong>{{ averageLabel }}</strong> ({{ professor.reviewCount }} reseñas)
      </p>
    </header>

    <section>
      <h2 class="mb-2 text-lg font-medium">Reseñas</h2>
      <ul class="space-y-3">
        <li v-for="r in reviews" :key="r.id" class="rounded border p-3">
          <div class="flex items-center justify-between text-sm text-gray-500">
            <span>{{ r.username }} · {{ r.date }}</span>
            <button v-if="auth.isAuthenticated" class="text-purple-700" @click="toggleLike(r.id)">Me gusta</button>
          </div>
          <p class="mt-1">{{ r.description }}</p>
          <p v-if="r.tips" class="mt-1 text-sm text-gray-600">Consejo: {{ r.tips }}</p>
          <div class="mt-2 flex gap-1">
            <span v-for="t in r.tags" :key="t" class="rounded bg-gray-100 px-2 py-0.5 text-xs">{{ t }}</span>
          </div>
        </li>
        <li v-if="reviews.length === 0" class="text-gray-500">Aún no hay reseñas.</li>
      </ul>
    </section>

    <section v-if="auth.isAuthenticated && subjectOptions.length > 0">
      <h2 class="mb-2 text-lg font-medium">Escribir reseña</h2>
      <form class="space-y-3 rounded border p-4" @submit.prevent="submitReview">
        <select v-model="selectedProfessorSubject" class="w-full rounded border px-3 py-2">
          <option v-for="o in subjectOptions" :key="o.professorSubjectIri" :value="o.professorSubjectIri">
            {{ o.subjectName }}
          </option>
        </select>
        <div class="grid grid-cols-3 gap-2">
          <label class="text-sm">Global <input v-model.number="scoreGlobal" type="number" min="1" max="10" class="w-full rounded border px-2 py-1" /></label>
          <label class="text-sm">Facilidad <input v-model.number="scoreEase" type="number" min="1" max="10" class="w-full rounded border px-2 py-1" /></label>
          <label class="text-sm">Aprendizaje <input v-model.number="scoreLearning" type="number" min="1" max="10" class="w-full rounded border px-2 py-1" /></label>
        </div>
        <textarea v-model="description" placeholder="Descripción" required class="w-full rounded border px-3 py-2"></textarea>
        <textarea v-model="tips" placeholder="Consejos (opcional)" class="w-full rounded border px-3 py-2"></textarea>
        <input v-model.number="academicYear" type="number" class="w-full rounded border px-3 py-2" />
        <div class="flex flex-wrap gap-2">
          <label v-for="t in tags" :key="t.id" class="flex items-center gap-1 text-sm">
            <input type="checkbox" :value="t.id" v-model="selectedTags" />
            {{ t.name }}
          </label>
        </div>
        <p v-if="formError" class="text-sm text-red-600">{{ formError }}</p>
        <button type="submit" :disabled="submitting" class="rounded bg-purple-700 px-4 py-2 text-white disabled:opacity-50">
          {{ submitting ? 'Enviando…' : 'Enviar reseña' }}
        </button>
      </form>
    </section>
    <p v-else-if="!auth.isAuthenticated" class="text-gray-500">
      <RouterLink to="/login" class="text-purple-700 underline">Inicia sesión</RouterLink> para escribir una reseña.
    </p>
  </div>
</template>
