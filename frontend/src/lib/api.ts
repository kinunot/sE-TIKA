import axios from 'axios'

export const api = axios.create({
  baseURL: '/api/v1',
  withCredentials: true,
  withXSRFToken: true,
  headers: { Accept: 'application/json' },
})

export async function csrf() {
  await axios.get('/sanctum/csrf-cookie', { withCredentials: true })
}

export function errorMessage(e: unknown): string {
  const err = e as { response?: { status?: number; data?: { message?: string; errors?: Record<string, string[]> } } }
  const data = err.response?.data
  if (data?.errors) return Object.values(data.errors)[0]?.[0] ?? 'Please check your input.'
  if (err.response?.status === 429) return 'Too many attempts. Please wait a minute and try again.'
  return data?.message ?? 'Something went wrong. Please try again.'
}