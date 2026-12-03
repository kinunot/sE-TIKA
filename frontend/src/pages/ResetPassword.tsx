import { useState } from 'react'
import { useNavigate, useSearchParams, Link } from 'react-router-dom'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from 'zod'
import AuthShell from '../components/AuthShell'
import PasswordField from '../components/PasswordField'
import { api, csrf, errorMessage } from '../lib/api'

const schema = z.object({
  password: z.string()
    .min(12, 'Use at least 12 characters.')
    .regex(/[A-Za-z]/, 'Include at least one letter.')
    .regex(/[0-9]/, 'Include at least one number.'),
  password_confirmation: z.string().min(1, 'Confirm your new password.'),
}).refine((value) => value.password === value.password_confirmation, {
  message: 'Passwords do not match.',
  path: ['password_confirmation'],
})

type FormValues = z.infer<typeof schema>

export default function ResetPassword() {
  const [search] = useSearchParams()
  const navigate = useNavigate()
  const token = search.get('token') ?? ''
  const email = search.get('email') ?? ''
  const [serverError, setServerError] = useState('')
  const [expired, setExpired] = useState(!token || !email)
  const [success, setSuccess] = useState(false)
  const { register, handleSubmit, formState: { errors, isSubmitting } } = useForm<FormValues>({
    resolver: zodResolver(schema),
  })

  const submit = async (values: FormValues) => {
    setServerError('')
    try {
      await csrf()
      await api.post('/auth/reset-password', { token, email, ...values })
      setSuccess(true)
      window.setTimeout(() => {
        navigate('/login', {
          replace: true,
          state: { message: 'Your password has been reset. Sign in with your new password.' },
        })
      }, 1200)
    } catch (error) {
      const typed = error as { response?: { status?: number; data?: { errors?: Record<string, string[]> } } }
      if (typed.response?.data?.errors?.email) {
        setExpired(true)
      } else {
        setServerError(errorMessage(error))
      }
    }
  }

  return (
    <AuthShell>
      <section className="card auth">
        <h1>Create a new password</h1>
        {success ? (
          <p className="success-message" role="status">Password reset complete. Redirecting to sign in…</p>
        ) : expired ? (
          <>
            <p className="error" role="alert">This reset link is invalid, expired, or already used.</p>
            <p><Link to="/forgot-password">Request a new reset link</Link></p>
          </>
        ) : (
          <>
            <p className="lede small">Use at least 12 characters, including a letter and a number.</p>
            <form onSubmit={handleSubmit(submit)} noValidate>
              <PasswordField
                label="New password"
                autoComplete="new-password"
                aria-invalid={Boolean(errors.password)}
                error={errors.password?.message}
                {...register('password')}
              />
              <PasswordField
                label="Confirm new password"
                autoComplete="new-password"
                aria-invalid={Boolean(errors.password_confirmation)}
                error={errors.password_confirmation?.message}
                {...register('password_confirmation')}
              />
              {serverError && <p className="error" role="alert">{serverError}</p>}
              <button type="submit" disabled={isSubmitting}>
                {isSubmitting ? 'Saving…' : 'Reset password'}
              </button>
            </form>
          </>
        )}
      </section>
    </AuthShell>
  )
}
