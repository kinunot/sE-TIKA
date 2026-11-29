import { createContext, useContext, useEffect, useState, type ReactNode } from 'react'
import {
  api,
  csrf,
  startRegistration,
  verifyRegistration,
  type AuthUser,
  type AuthUserResponse,
  type RegistrationInput,
  type RegistrationResponse,
} from '../lib/api'

export type User = AuthUser

type Ctx = {
  user: User | null
  loading: boolean
  login: (email: string, password: string) => Promise<void>
  register: (v: RegistrationInput) => Promise<RegistrationResponse>
  verifyEmail: (email: string, code: string) => Promise<void>
  consentToPrivacy: () => Promise<void>
  updateProfile: (name: string) => Promise<User>
  deleteAccount: (password: string) => Promise<void>
  logout: () => Promise<void>
}

const AuthContext = createContext<Ctx | null>(null)
const unwrap = (response: AuthUserResponse): User => ('data' in response ? response.data : response)

export function AuthProvider({ children }: { children: ReactNode }) {
  const [user, setUser] = useState<User | null>(null)
  const [loading, setLoading] = useState(true)

  useEffect(() => {
    api.get('/me')
      .then((r) => setUser(unwrap(r.data)))
      .catch(() => setUser(null))
      .finally(() => setLoading(false))
  }, [])

  const login: Ctx['login'] = async (email, password) => {
    await csrf()
    const r = await api.post<AuthUserResponse>('/login', { email, password })
    setUser(unwrap(r.data))
  }

  const register: Ctx['register'] = async (v) => startRegistration(v)

  const verifyEmail: Ctx['verifyEmail'] = async (email, code) => {
    const response = await verifyRegistration(email, code)
    setUser(unwrap(response))
  }

  const consentToPrivacy: Ctx['consentToPrivacy'] = async () => {
    const response = await api.post<AuthUserResponse>('/me/privacy-consent')
    setUser(unwrap(response.data))
  }

  const updateProfile: Ctx['updateProfile'] = async (name) => {
    const response = await api.patch<AuthUserResponse>('/me', { name })
    const updatedUser = unwrap(response.data)
    setUser(updatedUser)
    return updatedUser
  }

  const deleteAccount: Ctx['deleteAccount'] = async (password) => {
    await api.delete('/me', { data: { password } })
    setUser(null)
  }

  const logout = async () => {
    await api.post('/logout')
    setUser(null)
  }

  return (
    <AuthContext.Provider value={{
      user, loading, login, register, verifyEmail, consentToPrivacy, updateProfile, deleteAccount, logout,
    }}>
      {children}
    </AuthContext.Provider>
  )
}

export function useAuth() {
  const c = useContext(AuthContext)
  if (!c) throw new Error('useAuth must be used inside AuthProvider')
  return c
}