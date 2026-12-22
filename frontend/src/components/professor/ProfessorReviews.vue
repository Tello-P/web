<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { likeReview, listMyReviews, listPublicReviews, REVIEWS_PER_PAGE } from '../../api/reviews'
import { useAuthStore } from '../../stores/auth'
import type { PublicReview } from '../../types/ratings'
import { idOf } from '../../utils/iri'
import ReviewList, { type ReviewSort } from '../review/ReviewList.vue'

/** Reseñas de una pareja, o de todas las del docente, por páginas. */
const { professorId, professorSubject, subjects = [] } = defineProps<{
  professorId: string
  professorSubject: string | null
  subjects?: { id: string; name: string }[]
}>()
defineEmits<{ report: [PublicReview] }>()

const auth = useAuthStore()
const route = useRoute()
const router = useRouter()
const items = ref<PublicReview[]>([])
const total = ref(0)
const loading = ref(false)
const failed = ref(false)
const sort = ref<ReviewSort>('useful')
const subject = ref('')
// En móvil diez reseñas son cuatro pantallas: se enseñan cinco de las diez pedidas.
const SHORT = 5
const short = ref(!window.matchMedia('(min-width: 40rem)').matches)
const shown = computed(() => (short.value ? items.value.slice(0, SHORT) : items.value))
const hidden = computed(() => items.value.length - shown.value.length)
let page = 0
let run = 0

const filter = computed(() => {
  const pair = professorSubject ? idOf(professorSubject) : subject.value
  return pair ? { professorSubject: pair } : { professor: professorId }
})

function more() {
  if (hidden.value) short.value = false
  else fetchPage()
}

async function fetchPage() {
  const id = run
  loading.value = true
  failed.value = false
  try {
    const found = await listPublicReviews({ ...filter.value, page: page + 1, ...(sort.value === 'recent' && { sort: 'recent' as const }) })
    if (id !== run) return
    page++
    // Entre dos páginas puede entrar una reseña nueva y repetirse la última.
    const known = new Set(items.value.map((r) => r.publicId))
    items.value.push(...found.items.filter((r) => !known.has(r.publicId)))
    total.value = found.total
  } catch {
    if (id === run) failed.value = true
  } finally {
    if (id === run) loading.value = false
  }
}

watch([filter, sort], () => {
  run++
  page = 0
  items.value = []
  fetchPage()
}, { immediate: true })

const liking = new Set<string>()
async function useful(r: PublicReview) {
  if (!auth.isAuthenticated) {
    await router.push({ name: 'login', query: { redirect: route.fullPath } })
    return
  }
  if (liking.has(r.publicId)) return
  liking.add(r.publicId)
  const set = (liked: boolean) => {
    if (!!r.likedByMe === liked) return
    r.likedByMe = liked
    r.likeCount += liked ? 1 : -1
  }
  const before = !!r.likedByMe
  // Se pinta al momento y manda lo que responda el servidor.
  set(!before)
  try {
    set((await likeReview(r.publicId)).liked)
  } catch {
    set(before)
  } finally {
    liking.delete(r.publicId)
  }
}

// La reseña pública no lleva el id con el que se edita: está en «Mis reseñas».
async function edit(r: PublicReview) {
  const own = (await listMyReviews().catch(() => [])).find((o) => o.publicId === r.publicId)
  await router.push(own ? { name: 'review-edit', params: { id: own.id } } : { name: 'my-reviews' })
}
</script>

<template>
  <ReviewList
    v-model:sort="sort" v-model:subject="subject"
    :reviews="shown" :step="hidden || REVIEWS_PER_PAGE" :total="total" :subjects="subjects" :loading="loading" :failed="failed"
    @more="more" @useful="useful" @edit="edit" @report="$emit('report', $event)"
  />
</template>
