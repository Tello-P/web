import { readFileSync } from 'node:fs'
import { expect, it } from 'vitest'
import router from '../../src/router'

// nginx decide si una dirección es un 404 antes de que cargue la aplicación.
const map = readFileSync('nginx.conf', 'utf8').match(/map \$uri \$app_route \{([^}]*)\}/)![1]
const listed = [...map.matchAll(/^\s*(~\*\S+)\s+1;$/gm)].map((m) => m[1])
const pattern = (path: string) => `~*^${path.replace(/:\w+/g, '[^/]+')}/?$`

it('nginx.conf conoce exactamente las rutas del router', () => {
  const expected = router.getRoutes().map((r) => r.path)
    // La portada la sirve `index`; el comodín es el propio 404, y /_diseno no llega a producción.
    .filter((p) => p !== '/' && !p.includes('pathMatch') && !p.startsWith('/_diseno'))
    .map(pattern)
  expect(listed.sort()).toEqual(expected.sort())
})

it('una dirección inventada no coincide con ninguna', () => {
  const known = (uri: string) => listed.some((r) => new RegExp(r.slice(2), 'i').test(uri))
  expect(['/browse', '/professors/abc', '/mis-resenas/r1/editar', '/Normas/'].every(known)).toBe(true)
  expect(['/nada', '/professors', '/professors/abc/otra', '/browse2', '/.env'].some(known)).toBe(false)
})
