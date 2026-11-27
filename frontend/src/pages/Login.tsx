import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from 'zod'
import { Link, Navigate, useNavigate } from 'react-router-dom'
import { useAuth } from '../auth/AuthContext'
import { errorMessage } from '../lib/api'

const schema = z.object({
  email: z.string().min(1, 'Email is required').email('Enter a valid email'),
  password: z.string().min(1, 'Password is required'),
})
type Form = z.infer<typeof schema>

export default function Login() {
  const { user, login } = useAuth()
  const nav = useNavigate()
  const [error, setError] = useState('')
  const { register, handleSubmit, formState: { errors, isSubmitting } } =
    useForm<Form>({ resolver: zodResolver(schema) })

  if (user) return <Navigate to="/" replace />

  const onSubmit = async (v: Form) => {
    setError('')
    try { await login(v.email, v.password); nav('/') }
    catch (e) { setError(errorMessage(e)) }
  }

  return (
    <div className="auth-wrap">
      <form className="card" onSubmit={handleSubmit(onSubmit)} noValidate>
        <h1>E-TIKA Police</h1>
        <p className="muted">Sign in to continue your training.</p>
        {error && <p className="error" role="alert">{error}</p>}
        <label>Email<input type="email" autoComplete="email" {...register('email')} /></label>
        {errors.email && <span className="error">{errors.email.message}</span>}
        <label>Password<input type="password" autoComplete="current-password" {...register('password')} /></label>
        {errors.password && <span className="error">{errors.password.message}</span>}
        <button disabled={isSubmitting}>{isSubmitting ? 'Signing in…' : 'Sign in'}</button>
        <p className="muted">No account? <Link to="/register">Register</Link></p>
        <p className="notice">Research prototype. Not an official PNP system.</p>
      </form>
    </div>
  )
}