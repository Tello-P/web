<script setup lang="ts">
import { ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { getProfessor } from '../../api/professors'
import DataRequestForm from '../../components/info/DataRequestForm.vue'
import InfoPage from '../../components/info/InfoPage.vue'
import PendingValue from '../../components/info/PendingValue.vue'
import { legal } from '../../config/legal'
import { MIN_REVIEWS } from '../../utils/ratings'

// Desde la ficha se llega con ?docente=id. Si ya no es pública, el formulario sale en blanco.
const route = useRoute()
const professor = ref<{ id: string; fullName: string } | null>(null)
watch(() => route.query.docente, async (id) => {
  professor.value = typeof id === 'string' ? await getProfessor(id).catch(() => null) : null
}, { immediate: true })
</script>

<template>
  <InfoPage title="Para docentes" lead="Puedes responder, corregir lo que esté mal y oponerte a aparecer. No hace falta tener cuenta.">
    <h2>Qué se publica de ti</h2>
    <p>Tu nombre, tu universidad y las asignaturas que das. Nada de fotos, contacto ni vida personal.</p>
    <p>De cada asignatura, tres notas y diez preguntas de sí o no, contestadas por estudiantes con el correo de la universidad comprobado que declaran haberla cursado contigo. No pueden escribir texto, así que no hay comentarios sobre ti.</p>
    <p>La media sale desde la primera reseña, y con menos de {{ MIN_REVIEWS }} avisamos de que es poco fiable. No hay clasificaciones ni comparaciones entre docentes, y pedimos a los buscadores que no muestren tu ficha.</p>
    <h2>Responder</h2>
    <p>Puedes publicar un texto de hasta 1000 caracteres junto a cada asignatura, aunque no tenga reseñas. Lo hablamos contigo, comprobamos que eres tú y lo publicamos nosotros. Se puede cambiar o retirar cuando quieras.</p>
    <h2>Si algo está mal</h2>
    <p>En cada ficha hay un enlace para avisar, sin cuenta. Desde ese momento el contenido suele llevar un aviso de que puede contener errores, y una persona lo revisa. Una denuncia no borra nada por sí sola.</p>
    <h2>Cuánto tardamos</h2>
    <p>Las solicitudes sobre tus datos se contestan en un mes como máximo. Para que nadie actúe en tu nombre, primero confirmas tu correo con un enlace y después comprobamos quién eres. El correo de tu universidad ayuda, pero no basta. Además te pediremos: <PendingValue :value="legal.identityProof" what="documentación para acreditar la identidad" />.</p>
    <p>Si no estás conforme con la respuesta, puedes reclamar ante la <a href="https://www.aepd.es/">Agencia Española de Protección de Datos</a>.</p>
    <template #after>
      <section id="solicitud" class="mt-14 max-w-reading" aria-labelledby="solicitud-titulo">
        <h2 id="solicitud-titulo" class="mb-6 text-title font-bold tracking-tight">Escríbenos</h2>
        <DataRequestForm :key="professor?.id" subject="professor" :professor="professor" @detach="professor = null" />
      </section>
    </template>
  </InfoPage>
</template>
