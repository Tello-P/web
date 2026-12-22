<script setup lang="ts">
import { setBanned } from '../../api/admin'
import AdminAction from './AdminAction.vue'

/** Suspender o reactivar una cuenta. Suspender pregunta antes: retira todas sus reseñas de golpe. */
const { account, reload } = defineProps<{ account: { id: string; isBanned: boolean; reviewCount?: number | null }; reload: () => Promise<void> }>()

async function run() {
  const banned = !account.isBanned
  await setBanned(account.id, banned)
  await reload()
  return banned
    ? 'Cuenta suspendida. Sus reseñas ya no se ven ni cuentan en las notas.'
    : 'Cuenta reactivada. Sus reseñas vuelven a contar, salvo las que estén ocultas.'
}
</script>

<template>
  <AdminAction
    :label="account.isBanned ? 'Reactivar la cuenta' : 'Suspender la cuenta'" variant="quiet" :about="account.id" :run="run"
    :confirm="account.isBanned ? undefined : {
      title: '¿Suspender esta cuenta?', text: 'No podrá entrar.',
      points: [
        account.reviewCount ? `Se retiran de la web y de las notas todas sus reseñas, que son ${account.reviewCount}.` : 'No tiene reseñas publicadas.',
        'Puedes reactivarla cuando quieras.',
      ],
    }"
  />
</template>
