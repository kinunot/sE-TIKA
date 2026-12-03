import { useState } from 'react'
import { Link } from 'react-router-dom'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from 'zod'
import AuthShell from '../components/AuthShell'
import { api, csrf, errorMessage } from '../lib/api'

const schema = z.object({
  email: z.string().min(1, 'Enter your email address.').email('Enter a valid email address.'),
})

type FormValues = z.infer<typeof schema>

export default function ForgotPassword() {
  const [submitted, setSubmitted] = useState(false)
  const [serverError, setServerError] = useState('')
  const { register, handleSubmit, formState: { errors, isSubmitting } } = useForm<FormValues>({
    resolver: zodResolver(schema),
  })

  const submit = async ({ email }: FormValues) => {
    setServerError('')
    try {
      await csrf()
      await api.post('/auth/forgot-password', { email })
      setSubmitted(true)
    } catch (error) {
      setServerError(errorMessage(error))
    }
  }

  return (
    <AuthShell>
      <section className="card auth">
        <h1>Forgot password?</h1>
        {submitted ? (
          <>
            <p className="success-message" role="status">
              If an active, verified account exists for that email, a password reset link will be sent.
            </p>
            <Link to="/login">Return to sign in</Link>
          </>
        ) : (
          <>
            <p className="lede small">Enter your account email and we will send a reset link if it can be verified.</p>
            <form onSubmit={handleSubmit(submit)} noValidate>
              <label htmlFor="reset-email">Email address</label>
              <input
                id="reset-email"
                type="email"
                autoComplete="email"
                aria-invalid={Boolean(errors.email)}
                aria-describedby={errors.email ? 'reset-email-error' : undefined}
                {...register('email')}
              />
              {errors.email && <p className="error" id="reset-email-error" role="alert">{errors.email.message}</p>}
              {serverError && <p className="error" role="alert">{serverError}</p>}
              <button type="submit" disabled={isSubmitting}>
                {isSubmitting ? 'Sending…' : 'Send reset link'}
              </button>
            </form>
            <p><Link to="/login">Return to sign in</Link></p>
          </>
        )}
      </section>
    </AuthShell>
  )
}
