<script setup lang="ts">
import InfoPage from '../../components/info/InfoPage.vue'
</script>

<template>
  <InfoPage draft title="Normas" lead="Son pocas y se resumen en una: cuenta lo que has vivido en clase.">
    <h2>Al reseñar</h2>
    <ul>
      <li>Reseña solo asignaturas que has cursado con ese docente.</li>
      <li>Una reseña por docente y asignatura. Puedes editarla o borrarla cuando quieras.</li>
      <li>Valora la clase y la evaluación, no a la persona.</li>
      <li>Si no sabes la respuesta a una pregunta, déjala en blanco.</li>
    </ul>
    <h2>Con tu cuenta</h2>
    <ul>
      <li>Una cuenta por persona, con tu propio correo de la universidad.</li>
      <li>No reseñes en nombre de otros ni organices campañas a favor o en contra de nadie.</li>
      <li>Si das clase, no te reseñes: tienes <RouterLink to="/para-docentes">otra forma de responder</RouterLink>.</li>
    </ul>
    <h2>Al proponer</h2>
    <ul>
      <li>Escribe el nombre completo, como aparece en la web de la universidad.</li>
      <li>Solo docentes que dan clase. Nada de motes ni datos personales.</li>
    </ul>
    <h2>Si no se cumplen</h2>
    <p>Podemos ocultar una reseña, rechazar una propuesta o suspender una cuenta. Está explicado en <RouterLink to="/como-moderamos">Cómo moderamos</RouterLink>.</p>
  </InfoPage>
</template>
