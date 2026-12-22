import { expect, it } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { useLatest } from '../../src/composables/useLatest'
import { useLoad } from '../../src/composables/useLoad'

/** Peticiones que se contestan a mano y en el orden que convenga. */
function manual() {
  const calls: { ok: (v: string[]) => void; fail: () => void }[] = []
  const fetch = () => new Promise<string[]>((ok, no) => { calls.push({ ok, fail: () => no(new Error('red')) }) })
  return { calls, fetch }
}

it('useLoad: gana la última recarga, llegue antes lo que llegue', async () => {
  const { calls, fetch } = manual()
  const { data, loading, error, reload } = useLoad(fetch, 'No carga.')
  void reload(); void reload(); void reload()
  calls[2].ok(['nueva'])
  await flushPromises()
  calls[0].ok(['vieja'])
  calls[1].fail()
  await flushPromises()
  expect([data.value, loading.value, error.value]).toEqual([['nueva'], false, ''])
})

it('useLoad: un fallo al recargar no quita lo que ya se ve, y no lanza', async () => {
  const { calls, fetch } = manual()
  const { data, error, reload } = useLoad(fetch, 'No carga.')
  void reload()
  calls[0].ok(['a'])
  await flushPromises()
  const again = reload()
  calls[1].fail()
  await expect(again).resolves.toBeUndefined()
  expect([data.value, error.value]).toEqual([['a'], 'No carga.'])
})

it('useLatest: descarta lo que llega tarde, bien o mal', async () => {
  const { calls, fetch } = manual()
  const { items, loading, error, load } = useLatest(fetch, 'No carga.')
  void load(1); void load(2); void load(3)
  calls[2].ok(['nueva'])
  await flushPromises()
  calls[0].ok(['vieja'])
  calls[1].fail()
  await flushPromises()
  expect([items.value, loading.value, error.value]).toEqual([['nueva'], false, ''])
})
