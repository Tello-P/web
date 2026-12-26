<script setup lang="ts">
import BaseDialog from '../ui/BaseDialog.vue'

defineProps<{ min: number }>()
</script>

<template>
  <BaseDialog title="De dónde sale cada número">
    <template #trigger><button type="button" class="link min-h-11 text-body print:hidden">¿De dónde salen estos números?</button></template>
    <div class="space-y-4 font-reading text-reading">
      <p><strong>Cada punto es un estudiante</strong> que ha entrado con su correo de la universidad y declara haber cursado la asignatura con este docente. Cada persona cuenta una vez por asignatura.</p>
      <p>La nota es la media simple, sin ponderar ni corregir. El triángulo la señala bajo el eje.</p>
      <p>La enseñamos desde la primera reseña. Con menos de {{ min }} te avisamos, porque cada una la mueve mucho.</p>
      <p>Las preguntas son opcionales, así que cada una dice cuántos contestaron. Es la opinión de quienes han participado, no de toda la clase.</p>
    </div>
  </BaseDialog>
</template>
