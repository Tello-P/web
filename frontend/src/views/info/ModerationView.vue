<script setup lang="ts">
import InfoPage from '../../components/info/InfoPage.vue'
</script>

<template>
  <InfoPage title="Cómo moderamos" lead="Decide siempre una persona. Ninguna denuncia borra nada por sí sola.">
    <h2>Denunciar</h2>
    <p>Cualquiera puede avisar de un error o denunciar una reseña, un docente, una asignatura o un grado, sin cuenta. Si crees que algo es ilegal, te pediremos una explicación y un correo para contestarte.</p>
    <p>Lo que escribes solo lo lee quien modera. Tu correo no lo ve nadie: lo usa el sistema para enviarte el acuse y la decisión.</p>
    <h2>El aviso público</h2>
    <p>Mientras una denuncia está pendiente, junto al contenido sale: «Alguien ha denunciado este contenido. Puede contener errores». Es automático. No significa que la denuncia sea cierta, no cambia la nota y no dice quién la ha puesto ni por qué.</p>
    <p>Si la revisamos y no tiene razón, el aviso desaparece y las denuncias nuevas sobre lo mismo no lo reactivan solas durante 30 días. Así nadie puede usarlo para acosar.</p>
    <h2>Qué puede pasar</h2>
    <ul>
      <li>Una reseña se queda como está o se oculta. Oculta, deja de verse y de contar en la nota.</li>
      <li>Un dato del catálogo se corrige o se retira.</li>
      <li>Una cuenta que hace trampas se suspende, y sus reseñas dejan de contar.</li>
    </ul>
    <p>Las decisiones se pueden revisar. No retiramos una reseña por ser negativa ni la editamos.</p>
    <h2>Lo que se propone</h2>
    <p>Los docentes, grados y asignaturas que propone un estudiante no se publican hasta que alguien los revisa. Quien los propuso recibe la decisión por correo.</p>
    <h2>Campañas</h2>
    <p>Si un docente recibe diez reseñas o más en un día, nos salta una alerta y lo miramos.</p>
    <h2>Docentes</h2>
    <p>Pueden responder, corregir y oponerse a aparecer desde <RouterLink to="/para-docentes">Para docentes</RouterLink>.</p>
  </InfoPage>
</template>
