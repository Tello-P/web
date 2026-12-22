<script setup lang="ts">
import { reactive, ref } from 'vue'
import { createCatalogItem, updateCatalogItem } from '../../../api/admin'
import type { DomainKind } from '../../../types/admin'
import type { University, UniversityDomain } from '../../../types/api'
import { DOMAIN_KINDS } from '../../../utils/admin'
import SelectField from '../../ui/SelectField.vue'
import TextField from '../../ui/TextField.vue'
import EditToggle from '../EditToggle.vue'
import InlineForm from '../InlineForm.vue'
import DeleteAction from './DeleteAction.vue'

/** Dominios de correo de una universidad: quién puede registrarse. */
const { university, reload } = defineProps<{ university: University; domains: UniversityDomain[]; reload: () => Promise<void> }>()

const kinds = Object.entries(DOMAIN_KINDS).map(([value, text]) => ({ value: value as DomainKind, text }))
const TAKEN = 'Ese dominio ya está dado de alta, aquí o en otra universidad.'
const added = reactive({ domain: '', kind: 'student' as DomainKind })
const edited = reactive({ domain: '', kind: 'student' as DomainKind })
const errors = ref({ added: '', edited: '' })

function domainError(text: string): string {
  const domain = text.trim()
  if (!domain) return 'Escribe el dominio.'
  return /^[a-z0-9-]+(\.[a-z0-9-]+)+$/i.test(domain) ? '' : 'Escribe solo el dominio, sin arroba: alumnos.universidad.es'
}
function check(which: 'added' | 'edited') {
  errors.value[which] = domainError((which === 'added' ? added : edited).domain)
  return !errors.value[which]
}
const bodyOf = (form: typeof added) => ({ domain: form.domain.trim().toLowerCase(), kind: form.kind, university: university['@id'] })

async function add() {
  const body = bodyOf(added)
  await createCatalogItem('university_domains', body)
  added.domain = ''
  await reload()
  return `Dominio añadido: ${body.domain}.`
}
async function save(id: string) {
  const body = bodyOf(edited)
  await updateCatalogItem('university_domains', id, body)
  await reload()
  return `Guardado: ${body.domain}.`
}
function start(d: UniversityDomain) {
  Object.assign(edited, { domain: d.domain, kind: d.kind })
  errors.value.edited = ''
}
</script>

<template>
  <div class="mt-2 mb-3 rounded-panel bg-petrol-wash p-4">
    <p v-if="!domains.length">Sin dominios: nadie de {{ university.acronym }} puede registrarse.</p>
    <ul>
      <li v-for="d in domains" :key="d.id" class="flex flex-wrap items-center gap-x-5 gap-y-1" data-row tabindex="-1">
        <p class="min-w-0 break-all"><strong class="font-semibold">{{ d.domain }}</strong> <span class="text-note text-ink-soft">{{ DOMAIN_KINDS[d.kind] }}</span></p>
        <EditToggle :about="d.domain" :start="() => start(d)" :check="() => check('edited')" :run="() => save(d.id)" :conflict="TAKEN">
          <div class="min-w-0 flex-[1_1_14rem]"><TextField v-model="edited.domain" label="Dominio" :error="errors.edited" /></div>
          <div class="min-w-0 flex-[1_1_14rem]"><SelectField v-model="edited.kind" label="De quién es" :options="kinds" /></div>
        </EditToggle>
        <DeleteAction kind="university_domains" :id="d.id" :name="d.domain" text="Quien tenga ese correo ya no podrá registrarse. Las cuentas que ya existen siguen igual." conflict="No se puede borrar." :reload="reload" />
      </li>
    </ul>
    <InlineForm label="Añadir dominio" class="mt-3 max-w-reading" :check="() => check('added')" :run="add" :conflict="TAKEN">
      <div class="min-w-0 flex-[1_1_14rem]"><TextField v-model="added.domain" label="Dominio nuevo" placeholder="alumnos.universidad.es" autocomplete="off" :error="errors.added" /></div>
      <div class="min-w-0 flex-[1_1_14rem]"><SelectField v-model="added.kind" label="De quién es" :options="kinds" /></div>
    </InlineForm>
  </div>
</template>
