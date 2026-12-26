<script setup lang="ts">
import { plural } from '../../utils/ratings'
import NoticeBox from '../ui/NoticeBox.vue'

/** La media se enseña siempre; con pocas reseñas, se avisa. No aparece si ya hay bastantes. */
defineProps<{ count: number; min: number }>()
</script>

<template>
  <NoticeBox v-if="count < min" :title="`Solo hay ${plural(count, 'reseña', 'reseñas')}`">Con tan pocas, la nota puede cambiar mucho con cada una nueva. Tómala como una pista.</NoticeBox>
</template>
