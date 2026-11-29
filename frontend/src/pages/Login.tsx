import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from 'zod'
import { Link, Navigate, useLocation, useNavigate } from 'react-router-dom'
import { useAuth } from '../auth/AuthContext'
import { errorMessage } from '../lib/api'
import AuthShell from '../components/AuthShell'
import PasswordField from '../components/PasswordField'

const schema = z.object({
  email: z.string().min(1, 'Email is required').email('Enter a valid email'),
  password: z.string().min(1, 'Password is required'),
})
type Form = z.infer<typeof schema>

export default function Login() {
  const { user, login } = useAuth()
  const location = useLocation()
  const nav = useNavigate()
  const [error, setError] = useState('')
  const [passwordResetKey, setPasswordResetKey] = useState(0)
  const { register, handleSubmit, formState: { errors, isSubmitting } } =
    useForm<Form>({ resolver: zodResolver(schema) })
  const notice = typeof location.state === 'object' && location.state !== null && 'message' in location.state
    ? String(location.state.message)
    : ''

  if (user) return <Navigate to="/" replace />

  const onSubmit = async (v: Form) => {
    setError('')
    try {
      await login(v.email, v.password)
      setPasswordResetKey((key) => key + 1)
      nav('/')
    }
    catch (e) { setError(errorMessage(e)) }
  }

  return (
    <AuthShell>
      <form className="card auth" onSubmit={handleSubmit(onSubmit)} noValidate>
        <span className="eyebrow">Secure access</span>
        <h1>Sign in</h1>
        <p className="lede small">Sign in to continue your ethics and professional standards training.</p>
        {notice && <p className="success-message" role="status">{notice}</p>}
        {error && <p className="error" role="alert">{error}</p>}
        <label>Email<input type="email" autoComplete="email" {...register('email')} /></label>
        {errors.email && <span className="error">{errors.email.message}</span>}
        <PasswordField
          label="Password"
          autoComplete="current-password"
          error={errors.password?.message}
          resetKey={passwordResetKey}
          {...register('password')}
        />
        <div><button disabled={isSubmitting}>{isSubmitting ? 'Signing in...' : 'Sign in'}</button></div>
        <p className="muted">No account yet? <Link to="/register">Create one</Link></p>
      </form>
    </AuthShell>
  )
}
