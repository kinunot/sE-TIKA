import axios from 'axios'

export type AuthUser = {
  id: number
  name: string
  email: string
  role: string
  initials: string
  privacy_consented_at: string | null
  privacy_notice_version: string | null
  locale: 'en' | 'tl' | null
  must_change_password: boolean
}
export type AuthUserResponse = AuthUser | { data: AuthUser }
export type RegistrationResponse = { email: string; expires_in: number; resend_after: number }
export type RegistrationInput = {
  name: string
  email: string
  password: string
  password_confirmation: string
  privacy_consent: boolean
}

export const api = axios.create({
  baseURL: '/api/v1',
  withCredentials: true,
  withXSRFToken: true,
  headers: { Accept: 'application/json' },
})

export async function csrf() {
  await axios.get('/sanctum/csrf-cookie', { withCredentials: true })
}

export async function startRegistration(input: RegistrationInput): Promise<RegistrationResponse> {
  await csrf()
  const response = await api.post<RegistrationResponse>('/auth/register', input)
  return response.data
}

export async function verifyRegistration(email: string, code: string): Promise<AuthUserResponse> {
  await csrf()
  const response = await api.post<AuthUserResponse>('/auth/verify-email', { email, code })
  return response.data
}

export async function resendRegistrationCode(email: string): Promise<RegistrationResponse> {
  await csrf()
  const response = await api.post<RegistrationResponse>('/auth/resend-code', { email })
  return response.data
}

export async function downloadMyData(): Promise<void> {
  const response = await api.get<Blob>('/me/export', { responseType: 'blob' })
  const disposition = response.headers['content-disposition'] as string | undefined
  const filename = disposition?.match(/filename="?([^";]+)"?/i)?.[1]
    ?? `etika-my-data-${new Date().toISOString().slice(0, 10)}.json`
  const url = URL.createObjectURL(response.data)
  const link = document.createElement('a')
  link.href = url
  link.download = filename
  document.body.appendChild(link)
  link.click()
  link.remove()
  window.setTimeout(() => URL.revokeObjectURL(url), 1000)
}

export function errorMessage(e: unknown): string {
  const err = e as { response?: { status?: number; data?: { message?: string; errors?: Record<string, string[]> } } }
  const data = err.response?.data
  if (data?.errors) return Object.values(data.errors)[0]?.[0] ?? 'Please check your input.'
  if (err.response?.status === 429) return 'Too many attempts. Please wait a minute and try again.'
  if ((err.response?.status ?? 0) >= 500) return 'Something went wrong. Please try again.'
  return data?.message ?? 'Something went wrong. Please try again.'
}