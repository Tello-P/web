import { useAuthStore } from '../../src/stores/auth'

const b64 = (o: unknown) => Buffer.from(JSON.stringify(o)).toString('base64url')

export function makeToken(roles: string[] | undefined = ['ROLE_USER'], id = 'ana@udp.test', mark = ''): string {
  return `${b64({ alg: 'none' })}.${b64({ user_identifier: id, roles, exp: 4_102_444_800, mark })}.firma`
}

export type Session = 'anon' | 'user' | 'admin'

export function signIn(session: Session): void {
  if (session === 'anon') return
  useAuthStore().setAccessToken(makeToken(session === 'admin' ? ['ROLE_USER', 'ROLE_ADMIN'] : ['ROLE_USER']))
}
