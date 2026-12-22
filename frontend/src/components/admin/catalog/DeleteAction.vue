<script setup lang="ts">
import { deleteCatalogItem } from '../../../api/admin'
import type { CatalogTypes } from '../../../types/admin'
import AdminAction from '../AdminAction.vue'

const { kind, id, name, reload } = defineProps<{
  kind: keyof CatalogTypes
  id: string
  name: string
  text?: string
  /** Por qué no se puede borrar si algo depende de ello. */
  conflict: string
  reload: () => Promise<void>
}>()

async function run() {
  await deleteCatalogItem(kind, id)
  await reload()
  return `Borrado: ${name}.`
}
</script>

<template>
  <AdminAction label="Borrar" variant="quiet" :about="name" :run="run" :conflict="conflict" :confirm="{ title: `¿Borrar «${name}»?`, text: text ?? 'No se puede deshacer.' }" />
</template>
