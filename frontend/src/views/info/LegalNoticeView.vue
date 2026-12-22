<script setup lang="ts">
import InfoPage from '../../components/info/InfoPage.vue'
import PendingValue from '../../components/info/PendingValue.vue'
import { legal } from '../../config/legal'
</script>

<template>
  <InfoPage draft title="Aviso legal">
    <h2>Titular</h2>
    <ul>
      <li>Nombre: <PendingValue :value="legal.ownerName" what="nombre o razón social" /></li>
      <li>NIF: <PendingValue :value="legal.ownerTaxId" what="NIF" /></li>
      <li>Domicilio: <PendingValue :value="legal.ownerAddress" what="domicilio" /></li>
      <li>Correo: <PendingValue :value="legal.contactEmail" what="correo de contacto" /></li>
    </ul>
    <h2>Qué es esta web</h2>
    <p>Un sitio donde estudiantes describen cómo es la docencia de las asignaturas que han cursado. No pertenece a ninguna universidad ni la representa, y las notas no son una evaluación oficial.</p>
    <h2>Quién escribe</h2>
    <p>Las reseñas son opinión de sus autores, que contestan preguntas cerradas. Las respuestas de docentes las publicamos nosotros, con el texto acordado con cada uno.</p>
    <h2>Contenido ilícito</h2>
    <p>Puedes avisar desde la propia ficha, sin cuenta, eligiendo «Creo que es ilegal». Lo revisa una persona y te contesta. Más en <RouterLink to="/como-moderamos">Cómo moderamos</RouterLink>.</p>
    <h2>Ley aplicable</h2>
    <p><PendingValue :value="legal.governingLaw" what="ley aplicable y tribunales" />.</p>
  </InfoPage>
</template>
