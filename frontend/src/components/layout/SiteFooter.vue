<script setup lang="ts">
import { footerLinks } from './navigation'
import WordMark from './WordMark.vue'
</script>

<template>
  <footer class="bg-ink text-paper [--focus:var(--color-you)] print:bg-transparent print:text-ink">
    <div class="page grid gap-x-12 gap-y-10 py-14 md:grid-cols-[1.6fr_1fr_1fr] print:block print:py-6">
      <div>
        <WordMark />
        <p class="mt-4 max-w-[34ch] font-reading text-reading">Lo hacen estudiantes. No pertenece a ninguna universidad ni la representa.</p>
      </div>
      <nav v-for="g in footerLinks" :key="g.title" :aria-label="g.title" class="print:hidden">
        <h2 class="font-bold">{{ g.title }}</h2>
        <ul class="mt-2">
          <li v-for="l in g.links" :key="l.to"><RouterLink :to="l.to" class="inline-flex min-h-9 items-center underline-offset-4 hover:underline">{{ l.text }}</RouterLink></li>
        </ul>
      </nav>
    </div>
  </footer>
</template>
