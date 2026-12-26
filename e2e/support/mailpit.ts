import { expect, type APIRequestContext } from '@playwright/test'
import { MAILPIT_URL } from './env'

interface MessageSummary {
  ID: string
  Subject: string
}

async function findMessages(request: APIRequestContext, to: string, subject: string): Promise<MessageSummary[]> {
  const res = await request.get(`${MAILPIT_URL}/api/v1/search`, { params: { query: `to:"${to}"` } })
  expect(res.ok(), `Mailpit responde ${res.status()}`).toBe(true)
  const { messages } = (await res.json()) as { messages: MessageSummary[] }
  return messages.filter((m) => m.Subject.includes(subject))
}

/** Espera el correo y devuelve su texto. */
export async function waitForMail(request: APIRequestContext, to: string, subject: string): Promise<string> {
  let id = ''
  await expect
    .poll(async () => (id = (await findMessages(request, to, subject))[0]?.ID ?? ''), {
      message: `correo "${subject}" para ${to}`,
      timeout: 15_000,
    })
    .not.toBe('')
  const res = await request.get(`${MAILPIT_URL}/api/v1/message/${id}`)
  return ((await res.json()) as { Text: string }).Text
}

const LINKS = {
  'verify-email': 'Verifica tu cuenta',
  'reset-password': 'Recupera tu contraseña',
  'confirmar-solicitud': 'Confirma tu solicitud',
}

/** Espera el correo y devuelve la ruta (con token) del enlace que contiene. */
export async function waitForLink(
  request: APIRequestContext,
  to: string,
  kind: keyof typeof LINKS,
): Promise<string> {
  const text = await waitForMail(request, to, LINKS[kind])
  const link = text.match(new RegExp(`https?://\\S+/${kind}\\?token=\\S+`))?.[0]
  expect(link, 'enlace en el correo').toBeTruthy()
  const url = new URL(link!)
  return url.pathname + url.search
}

export async function countMessages(request: APIRequestContext, to: string, subject: string): Promise<number> {
  return (await findMessages(request, to, subject)).length
}
