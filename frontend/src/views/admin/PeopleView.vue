<script setup lang="ts">
import { onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { getAccount, getOwnId, listAccounts } from '../../api/admin'
import AdminPage from '../../components/admin/AdminPage.vue'
import BanAction from '../../components/admin/BanAction.vue'
import LoadState from '../../components/admin/LoadState.vue'
import BaseButton from '../../components/ui/BaseButton.vue'
import SelectField from '../../components/ui/SelectField.vue'
import TextField from '../../components/ui/TextField.vue'
import { useLoad } from '../../composables/useLoad'
import type { Account } from '../../types/admin'
import { plural } from '../../utils/ratings'

const UUID = /^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i
const route = useRoute()
const router = useRouter()

const wanted = () => (typeof route.query.cuenta === 'string' ? route.query.cuenta : '')
const query = ref(wanted())
const queryError = ref('')
const show = ref<'all' | 'banned'>(route.query.estado === 'suspendidas' ? 'banned' : 'all')
const pages = ref(1)
const own = ref('')

async function load(): Promise<{ accounts: Account[]; total: number; more: boolean }> {
  const id = wanted()
  if (id) return { accounts: [await getAccount(id)], total: 1, more: false }
  // Se vuelven a leer las páginas abiertas: tras suspender, los datos cambian.
  const read = await Promise.all(Array.from({ length: pages.value }, (_, i) => listAccounts(i + 1, show.value === 'banned')))
  return { accounts: read.flatMap((p) => p.accounts), total: read[0].total, more: read[read.length - 1].more }
}
const { data, loading, error, reload } = useLoad(load, 'No se han podido cargar las cuentas.')

onMounted(async () => { own.value = await getOwnId().catch(() => '') })
watch(() => route.query, () => {
  query.value = wanted()
  pages.value = 1
  data.value = null
  void reload()
}, { immediate: true })
watch(show, (value) => router.replace({ query: value === 'banned' ? { estado: 'suspendidas' } : {} }))

function search() {
  const id = query.value.trim()
  queryError.value = !id || UUID.test(id) ? '' : 'Pega el identificador completo, como el que sale en la lista.'
  if (!queryError.value) void router.push({ query: id ? { cuenta: id } : {} })
}
function clear() {
  queryError.value = ''
  void router.push({ query: {} })
}
async function more() {
  pages.value++
  await reload()
}
</script>

<template>
  <AdminPage title="Personas">
    <p class="max-w-reading text-ink-soft">Las cuentas se reconocen por su identificador. El correo no se ve en la web, tampoco aquí.</p>
    <form role="search" novalidate class="mt-6 flex max-w-reading flex-wrap items-end gap-3" @submit.prevent="search">
      <div class="min-w-0 flex-[1_1_16rem]"><TextField v-model="query" label="Identificador de la cuenta" autocomplete="off" spellcheck="false" :error="queryError" /></div>
      <BaseButton type="submit" variant="secondary">Buscar</BaseButton>
    </form>
    <div class="mt-4 max-w-60">
      <BaseButton v-if="route.query.cuenta" variant="secondary" @click="clear">Ver todas las cuentas</BaseButton>
      <SelectField v-else v-model="show" label="Mostrar" :options="[{ value: 'all', text: 'Todas' }, { value: 'banned', text: 'Suspendidas' }]" />
    </div>

    <LoadState :loading="loading" :error="error" :ready="!!data" @retry="reload">
      <p class="mt-6 text-note text-ink-soft" role="status">{{ plural(data!.total, 'cuenta', 'cuentas') }}</p>
      <ul class="mt-2">
        <li v-for="a in data!.accounts" :key="a.id" data-row tabindex="-1" class="grid items-center gap-x-8 border-t border-line py-3 sm:grid-cols-[1fr_auto] lg:grid-cols-[1fr_12rem_10rem]" :aria-label="`Cuenta ${a.id}`">
          <div class="min-w-0">
            <p class="text-note break-all tabular-nums select-all">{{ a.id }}</p>
            <p><strong v-if="a.isBanned" class="font-bold">Suspendida. </strong>{{ a.isVerified ? 'Verificada' : 'Sin verificar' }}</p>
          </div>
          <p class="text-ink-soft sm:col-start-1 lg:col-start-auto">{{ a.university?.acronym ?? 'Sin universidad' }}, {{ plural(a.reviewCount ?? 0, 'reseña', 'reseñas') }}</p>
          <p v-if="a.id === own" class="sm:col-start-2 sm:row-start-1 sm:row-end-3 lg:col-start-auto lg:row-auto py-2.5 text-note text-ink-soft">Es tu cuenta</p>
          <div v-else class="sm:col-start-2 sm:row-start-1 sm:row-end-3 lg:col-start-auto lg:row-auto"><BanAction :account="a" :reload="reload" /></div>
        </li>
      </ul>
      <BaseButton v-if="data!.more" variant="secondary" class="mt-4" :loading="loading" @click="more">Ver más</BaseButton>
    </LoadState>
  </AdminPage>
</template>
