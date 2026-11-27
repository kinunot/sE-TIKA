import { createContext, useContext, useEffect, useState, type ReactNode } from 'react'
import { api, csrf } from '../lib/api'

export type User = { id: number; name: string; email: string; role: string; initials: string }

type Ctx = {
  user: User | null
  loading: boolean
  login: (email: string, password: string) => Promise<void>
  register: (v: { name: string; email: string; password: string; password_confirmation: string }) => Promise<void>
  logout: () => Promise<void>
}

const AuthContext = createContext<Ctx | null>(null)
const unwrap = (d: { data?: User } & Partial<User>) => (d.data ?? d) as User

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
    const r = await api.post('/login', { email, password })
    setUser(unwrap(r.data))
  }

  const register: Ctx['register'] = async (v) => {
    await csrf()
    const r = await api.post('/register', v)
    setUser(unwrap(r.data))
  }

  const logout = async () => {
    await api.post('/logout')
    setUser(null)
  }

  return <AuthContext.Provider value={{ user, loading, login, register, logout }}>{children}</AuthContext.Provider>
}

export function useAuth() {
  const c = useContext(AuthContext)
  if (!c) throw new Error('useAuth must be used inside AuthProvider')
  return c
}