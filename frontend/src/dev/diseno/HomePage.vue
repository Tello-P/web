<script setup lang="ts">
import { computed, ref } from 'vue'
import { useRouter } from 'vue-router'
import AppShell from '../../components/layout/AppShell.vue'
import AnswerSummary from '../../components/ratings/AnswerSummary.vue'
import ReviewProgress from '../../components/ratings/ReviewProgress.vue'
import SearchBox from '../../components/search/SearchBox.vue'
import BaseButton from '../../components/ui/BaseButton.vue'
import { search, universities } from './mock'

const router = useRouter()
const query = ref('')
const groups = computed(() => search(query.value))
// Dibujo de portada: un reparto de ejemplo, sin docente ni nota detrás.
const crowd = [1, 1, 1, 2, 4, 5, 7, 6, 4, 2]
</script>

<template>
  <AppShell>
    <section class="overflow-hidden">
      <div class="page grid gap-x-10 gap-y-10 pt-8 sm:pt-14 lg:grid-cols-[minmax(0,1.08fr)_minmax(0,1fr)] lg:pt-16">
        <div class="lg:pb-24">
          <h1 class="text-display font-extrabold tracking-[-0.035em]">Cómo da clase quien te va a dar clase</h1>
          <p class="mt-6 max-w-[34rem] font-reading text-lead">Lo cuentan quienes ya han pasado por clase, asignatura por asignatura y con su correo de la universidad comprobado.</p>
          <SearchBox v-model:query="query" class="mt-8 max-w-[36rem]" :groups="groups" @select="router.push($event.to)" @submit="router.push('/_diseno/docente')" />
        </div>
        <div class="relative flex flex-col justify-end" aria-hidden="true">
          <div class="grid grid-cols-10 items-end pb-2 [--dot:clamp(1.55rem,6.4vw,3rem)] lg:[--dot:clamp(2rem,3.3vw,2.9rem)]">
            <div v-for="(n, i) in crowd" :key="i" class="flex flex-col-reverse items-center gap-1">
              <span v-for="j in n" :key="j" :class="['dot animate-land', { 'dot-you': i === 7 && j === 6 }]" :style="{ animationDelay: `${i * 9}ms` }" />
            </div>
          </div>
        </div>
      </div>
      <div class="border-t-2 border-ink" />
      <div class="page grid gap-x-10 pt-3 lg:grid-cols-[minmax(0,1.08fr)_minmax(0,1fr)]">
        <p class="text-body lg:col-start-2"><strong>Cada punto es un estudiante.</strong> Si han opinado doce, ves doce puntos. El amarillo eres tú.</p>
      </div>
    </section>

    <section class="page mt-24 grid gap-x-16 gap-y-6 lg:mt-32 lg:grid-cols-[1fr_1.35fr]">
      <h2 class="text-title font-bold tracking-tight">Números que dicen de dónde salen</h2>
      <div class="space-y-14">
        <div>
          <p class="max-w-reading font-reading text-reading">Tres notas y diez preguntas de sí o no, con cuántas personas han contestado a cada una. Aquí van dos de ejemplo:</p>
          <ul class="mt-6 space-y-5 text-lead [--strip-dot:16px]">
            <AnswerSummary :answer="{ key: 'explainsWell', yes: 8, no: 2 }" />
            <AnswerSummary :answer="{ key: 'gradesQuickly', yes: 4, no: 7 }" />
          </ul>
        </div>
        <div>
          <p class="max-w-reading font-reading text-reading">Con menos de cinco reseñas de una asignatura no enseñamos nada. Tres opiniones no son una nota, y así nadie adivina quién ha escrito.</p>
          <ReviewProgress class="mt-6" :count="3" />
        </div>
      </div>
    </section>

    <section class="page mt-24 grid gap-x-16 gap-y-8 lg:mt-32 lg:grid-cols-[1fr_1.35fr]">
      <h2 class="text-title font-bold tracking-tight">Universidades abiertas</h2>
      <div>
        <ul class="space-y-2">
          <li v-for="u in universities" :key="u.name">
            <RouterLink to="/_diseno/portada" class="block rounded-panel bg-petrol-wash px-5 py-4 transition-colors duration-150 hover:bg-petrol-tint sm:flex sm:items-baseline sm:justify-between sm:gap-6">
              <span class="block text-lead font-bold">{{ u.name }}</span>
              <span class="block text-ink-soft">{{ u.degrees }}</span>
            </RouterLink>
          </li>
        </ul>
        <p class="mt-5">¿Falta la tuya? <RouterLink class="link font-semibold" to="/contacto">Pídela</RouterLink></p>
      </div>
    </section>

    <section class="mt-24 bg-petrol text-paper [--focus:var(--color-you)] lg:mt-32">
      <div class="page grid items-center gap-x-16 gap-y-10 py-16 sm:py-20 lg:grid-cols-[1.35fr_1fr]">
        <div>
          <h2 class="text-name font-extrabold tracking-[-0.03em]">Falta tu punto</h2>
          <p class="mt-4 max-w-[36rem] font-reading text-lead">Con tres notas basta. No se publica tu nombre, ni tu correo, ni la fecha.</p>
          <BaseButton class="mt-7" variant="inverse" to="/_diseno/resena">Escribir una reseña</BaseButton>
        </div>
        <div class="flex gap-2.5 [--dot-color:var(--color-paper)] [--dot:clamp(2.5rem,11vw,4rem)] lg:justify-end" aria-hidden="true">
          <span v-for="i in 4" :key="i" class="dot" /><span class="dot dot-you" />
        </div>
      </div>
    </section>
  </AppShell>
</template>
