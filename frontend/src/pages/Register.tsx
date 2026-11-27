import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from 'zod'
import { Link, Navigate, useNavigate } from 'react-router-dom'
import { useAuth } from '../auth/AuthContext'
import { errorMessage } from '../lib/api'
import AuthShell from '../components/AuthShell'

const schema = z.object({
  name: z.string().min(1, 'Name is required').max(100),
  email: z.string().min(1, 'Email is required').email('Enter a valid email'),
  password: z.string().min(12, 'At least 12 characters')
    .regex(/[A-Za-z]/, 'Include a letter').regex(/[0-9]/, 'Include a number'),
  password_confirmation: z.string(),
}).refine((v) => v.password === v.password_confirmation, {
  path: ['password_confirmation'], message: 'Passwords do not match',
})
type Form = z.infer<typeof schema>

export default function Register() {
  const { user, register: signUp } = useAuth()
  const nav = useNavigate()
  const [error, setError] = useState('')
  const { register, handleSubmit, formState: { errors, isSubmitting } } =
    useForm<Form>({ resolver: zodResolver(schema) })

  if (user) return <Navigate to="/" replace />

  const onSubmit = async (v: Form) => {
    setError('')
    try { await signUp(v); nav('/') }
    catch (e) { setError(errorMessage(e)) }
  }

  return (
    <AuthShell>
      <form className="card auth" onSubmit={handleSubmit(onSubmit)} noValidate>
        <span className="eyebrow">Create account</span>
        <h1>Register</h1>
        <p className="lede small">Use a work-neutral name. Do not enter real incident details or personal data.</p>
        {error && <p className="error" role="alert">{error}</p>}
        <label>Full name<input autoComplete="name" {...register('name')} /></label>
        {errors.name && <span className="error">{errors.name.message}</span>}
        <label>Email<input type="email" autoComplete="email" {...register('email')} /></label>
        {errors.email && <span className="error">{errors.email.message}</span>}
        <label>Password<input type="password" autoComplete="new-password" {...register('password')} /></label>
        {errors.password && <span className="error">{errors.password.message}</span>}
        <label>Confirm password<input type="password" autoComplete="new-password" {...register('password_confirmation')} /></label>
        {errors.password_confirmation && <span className="error">{errors.password_confirmation.message}</span>}
        <div><button disabled={isSubmitting}>{isSubmitting ? 'Creating...' : 'Create account'}</button></div>
        <p className="muted">Already registered? <Link to="/login">Sign in</Link></p>
      </form>
    </AuthShell>
  )
}
