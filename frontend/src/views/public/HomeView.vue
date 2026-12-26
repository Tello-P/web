<script setup lang="ts">
import { computed, onMounted } from 'vue'
import { listUniversities } from '../../api/professors'
import ThresholdDemo from '../../components/ratings/ThresholdDemo.vue'
import SiteSearch from '../../components/search/SiteSearch.vue'
import BaseButton from '../../components/ui/BaseButton.vue'
import LoadError from '../../components/ui/LoadError.vue'
import { useLatest } from '../../composables/useLatest'

const { items: universities, error, load } = useLatest(listUniversities, 'No se han podido cargar las universidades.')
onMounted(() => load(undefined))
const SHOWN = 6
const some = computed(() => universities.value.slice(0, SHOWN))

// Dibujo de portada: un reparto de ejemplo, sin docente ni nota detrás.
const crowd = [1, 1, 1, 2, 4, 5, 7, 6, 4, 2]
</script>

<template>
  <div>
    <section class="page grid gap-x-10 gap-y-10 pt-8 sm:pt-14 lg:grid-cols-[minmax(0,1.08fr)_minmax(0,1fr)] lg:pt-16">
      <div class="lg:pb-24">
        <h1 class="text-display font-extrabold tracking-[-0.035em]">Cómo da clase quien te va a dar clase</h1>
        <p class="mt-6 max-w-[34rem] font-reading text-lead">Lo cuentan estudiantes que ya han cursado la asignatura. Comprobamos por su correo que son de esa universidad.</p>
        <SiteSearch class="mt-8 max-w-[36rem]" />
      </div>
      <div class="flex flex-col justify-end" aria-hidden="true">
        <div class="grid grid-cols-10 items-end pb-2 [--dot:clamp(1.55rem,6.4vw,3rem)] lg:[--dot:clamp(2rem,3.3vw,2.9rem)]">
          <div v-for="(n, i) in crowd" :key="i" class="flex flex-col-reverse items-center gap-1">
            <span v-for="j in n" :key="j" :class="['dot animate-land', { 'dot-you': i === 7 && j === 6 }]" :style="{ animationDelay: `${i * 9}ms` }" />
          </div>
        </div>
      </div>
    </section>
    <div class="border-t-2 border-ink">
      <div class="page grid gap-x-10 pt-3 lg:grid-cols-[minmax(0,1.08fr)_minmax(0,1fr)]">
        <p class="lg:col-start-2"><strong>Cada punto es un estudiante.</strong> Si han opinado doce, ves doce puntos. El amarillo eres tú.</p>
      </div>
    </div>

    <section class="page mt-24 grid items-center gap-x-16 gap-y-8 lg:mt-32 lg:grid-cols-[1fr_1.5fr]">
      <div>
        <h2 class="text-name font-extrabold tracking-[-0.03em]">Una opinión no es una nota</h2>
        <p class="mt-5 max-w-reading font-reading text-reading">La media sale desde la primera reseña, pero con pocas te lo avisamos: una sola persona puede moverla mucho. Por eso enseñamos siempre cuántas hay y qué nota ha puesto cada una.</p>
        <p class="mt-3 max-w-reading font-reading text-reading">Pruébalo: añade reseñas y mira cómo cambia la nota.</p>
        <p class="mt-5"><RouterLink class="link font-semibold" to="/como-calculamos">Cómo calculamos la nota</RouterLink></p>
      </div>
      <ThresholdDemo />
    </section>

    <section class="page mt-24 lg:mt-32">
      <h2 class="text-title font-bold tracking-tight">Busca por tu universidad</h2>
      <LoadError v-if="error" class="mt-6" :text="error" @retry="load(undefined)" />
      <ul class="mt-6 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
        <li v-for="u in some" :key="u.id">
          <RouterLink :to="{ name: 'browse', query: { universidad: u.id } }" class="flex h-full items-baseline justify-between gap-4 rounded-panel bg-petrol-wash px-5 py-4 transition-colors duration-150 hover:bg-petrol-tint">
            <span class="font-bold">{{ u.name }}</span><span class="text-note text-ink-soft">{{ u.acronym }}</span>
          </RouterLink>
        </li>
      </ul>
      <p class="mt-5 flex flex-wrap gap-x-8 gap-y-1">
        <RouterLink v-if="universities.length > SHOWN" class="link inline-flex min-h-11 items-center font-semibold" to="/browse">Ver las {{ universities.length }} universidades</RouterLink>
        <span class="inline-flex min-h-11 items-center gap-1">¿Falta la tuya? <RouterLink class="link font-semibold" to="/contacto">Pídela</RouterLink></span>
      </p>
    </section>

    <section class="mt-24 bg-petrol text-paper [--focus:var(--color-you)] lg:mt-32">
      <div class="page grid items-center gap-x-16 gap-y-10 py-16 sm:py-20 lg:grid-cols-[1.35fr_1fr]">
        <div>
          <h2 class="text-name font-extrabold tracking-[-0.03em]">Falta tu punto</h2>
          <p class="mt-4 max-w-[36rem] font-reading text-lead">Con tres notas basta. No se publica tu nombre, ni tu correo, ni la fecha.</p>
          <BaseButton class="mt-7" variant="inverse" to="/browse">Buscar una asignatura que has cursado</BaseButton>
        </div>
        <div class="flex gap-2.5 [--dot-color:var(--color-paper)] [--dot:clamp(2.5rem,11vw,4rem)] lg:justify-end" aria-hidden="true">
          <span v-for="i in 4" :key="i" class="dot" /><span class="dot dot-you" />
        </div>
      </div>
    </section>
  </div>
</template>
