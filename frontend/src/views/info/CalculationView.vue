<script setup lang="ts">
import InfoPage from '../../components/info/InfoPage.vue'
import AnswerSummary from '../../components/ratings/AnswerSummary.vue'
import ScoreFigure from '../../components/ratings/ScoreFigure.vue'
import { MIN_REVIEWS } from '../../utils/ratings'

const example = { average: 85 / 12, distribution: [0, 0, 0, 1, 1, 2, 3, 3, 1, 1] }
</script>

<template>
  <InfoPage title="Cómo calculamos la nota" lead="Con una media sin retoques, y enseñando siempre de cuántas personas sale.">
    <h2>Quién puede opinar</h2>
    <p>Estudiantes que han activado su cuenta desde un correo de la universidad y que declaran haber cursado la asignatura con ese docente. Solo pueden reseñar en su universidad, y una vez por docente y asignatura. No comprobamos la matrícula: nos fiamos de su declaración.</p>
    <h2>La media</h2>
    <p>Sumamos las notas y dividimos entre el número de reseñas. No damos más peso a unas que a otras, no corregimos los extremos y no quitamos las antiguas. El triángulo bajo el eje señala la media.</p>
    <div class="my-9 font-ui"><ScoreFigure measure="global" :score="example" :count="12" /><p class="mt-3 text-note text-ink-soft">Ejemplo inventado.</p></div>
    <p>Debajo decimos entre qué notas está la mitad central. Si es un tramo ancho, hay opiniones muy distintas, y la media sola engaña.</p>
    <h2>Por qué {{ MIN_REVIEWS }} reseñas</h2>
    <p>Con tres opiniones, una sola persona mueve mucho la nota y sería fácil adivinar quién ha escrito. Hasta la quinta reseña de una asignatura enseñamos cuántas hay y cuántas faltan, nada más.</p>
    <h2>Las preguntas</h2>
    <p>Son opcionales. Contamos sobre quienes contestaron, y quien la deja en blanco no cuenta como un no. Si han contestado menos de {{ MIN_REVIEWS }}, no la resumimos.</p>
    <div class="my-6 font-ui text-body"><ul><AnswerSummary :answer="{ key: 'explainsWell', yes: 8, no: 2 }" /></ul></div>
    <h2>«En conjunto»</h2>
    <p>Suma las asignaturas de un docente que ya tienen {{ MIN_REVIEWS }} reseñas o más. Mezcla cosas distintas, así que para elegir mira antes la asignatura que te toca.</p>
    <h2>Qué no te dice</h2>
    <p>Es la opinión de quienes han querido participar, no de toda la clase ni una evaluación oficial. Quien suspendió y quien sacó un diez no suelen ver lo mismo.</p>
  </InfoPage>
</template>
