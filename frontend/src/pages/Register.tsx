import { useEffect, useState } from 'react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from 'zod'
import { Link, Navigate, useNavigate } from 'react-router-dom'
import { useAuth } from '../auth/AuthContext'
import { errorMessage, resendRegistrationCode } from '../lib/api'
import AuthShell from '../components/AuthShell'
import PasswordField from '../components/PasswordField'
import PrivacyNoticeLink from '../components/PrivacyNoticeLink'

const schema = z.object({
  name: z.string().min(1, 'Name is required').max(100),
  email: z.string().min(1, 'Email is required').email('Enter a valid email'),
  password: z.string().min(12, 'At least 12 characters')
    .regex(/[A-Za-z]/, 'Include a letter').regex(/[0-9]/, 'Include a number'),
  password_confirmation: z.string(),
  privacy_consent: z.boolean().refine((accepted) => accepted, 'You must agree to the privacy notice.'),
}).refine((v) => v.password === v.password_confirmation, {
  path: ['password_confirmation'], message: 'Passwords do not match',
})
type Form = z.infer<typeof schema>

function responseDetails(error: unknown) {
  if (typeof error !== 'object' || error === null || !('response' in error)) {
    return { status: undefined, retryAfter: undefined }
  }
  const response = (error as {
    response?: {
      status?: number
      data?: { retry_after?: number }
    }
  }).response

  return { status: response?.status, retryAfter: response?.data?.retry_after }
}

export default function Register() {
  const { user, register: signUp, verifyEmail } = useAuth()
  const nav = useNavigate()
  const [step, setStep] = useState<'details' | 'verification'>('details')
  const [email, setEmail] = useState('')
  const [error, setError] = useState('')
  const [codeError, setCodeError] = useState('')
  const [code, setCode] = useState('')
  const [resendSeconds, setResendSeconds] = useState(0)
  const [isVerifying, setIsVerifying] = useState(false)
  const [isResending, setIsResending] = useState(false)
  const [passwordResetKey, setPasswordResetKey] = useState(0)
  const { register, handleSubmit, reset, getValues, formState: { errors, isSubmitting } } =
    useForm<Form>({ resolver: zodResolver(schema) })

  useEffect(() => {
    if (step !== 'verification' || resendSeconds <= 0) return
    const timer = window.setTimeout(() => {
      setResendSeconds((seconds) => Math.max(0, seconds - 1))
    }, 1000)
    return () => window.clearTimeout(timer)
  }, [step, resendSeconds])

  if (user) return <Navigate to="/" replace />

  const startCountdown = (seconds: number) => {
    setResendSeconds(seconds)
  }

  const onSubmit = async (values: Form) => {
    setError('')
    try {
      const response = await signUp(values)
      setEmail(response.email)
      setCode('')
      setCodeError('')
      reset({
        name: values.name,
        email: response.email,
        password: '',
        password_confirmation: '',
        privacy_consent: false,
      })
      setPasswordResetKey((key) => key + 1)
      startCountdown(response.resend_after)
      setStep('verification')
    } catch (e) {
      const details = responseDetails(e)
      setError(details.status === 429 ? 'Too many attempts. Please wait a minute.' : errorMessage(e))
    }
  }

  const onVerify = async (event: React.FormEvent<HTMLFormElement>) => {
    event.preventDefault()
    setError('')
    setCodeError('')

    if (!/^\d{6}$/.test(code)) {
      setCodeError('Enter the 6-digit code.')
      return
    }

    setIsVerifying(true)
    try {
      await verifyEmail(email, code)
      nav('/', { replace: true })
    } catch (e) {
      const details = responseDetails(e)
      setCodeError(details.status === 429 ? 'Too many attempts. Please wait a minute.' : errorMessage(e))
      if (details.status === 429) startCountdown(details.retryAfter ?? 60)
    } finally {
      setIsVerifying(false)
    }
  }

  const onResend = async () => {
    setError('')
    setCodeError('')
    setIsResending(true)
    try {
      const response = await resendRegistrationCode(email)
      setCode('')
      startCountdown(response.resend_after)
    } catch (e) {
      const details = responseDetails(e)
      setCodeError(details.status === 429 ? 'Too many attempts. Please wait a minute.' : errorMessage(e))
      if (details.status === 429) startCountdown(details.retryAfter ?? 60)
    } finally {
      setIsResending(false)
    }
  }

  const returnToDetails = () => {
    reset({
      name: getValues('name'),
      email,
      password: '',
      password_confirmation: '',
      privacy_consent: false,
    })
    setCode('')
    setCodeError('')
    setError('')
    setResendSeconds(0)
    setStep('details')
  }

  return (
    <AuthShell>
      {step === 'details' ? (
        <form className="card auth" onSubmit={handleSubmit(onSubmit)} noValidate>
          <span className="eyebrow">Create account</span>
          <h1>Create your account</h1>
          <p className="lede small">Use a work-neutral name. Do not enter real incident details or personal data.</p>
          {error && <p className="error" role="alert">{error}</p>}
          <label>Full name<input autoComplete="name" {...register('name')} /></label>
          {errors.name && <span className="error">{errors.name.message}</span>}
          <label>Email<input type="email" autoComplete="email" {...register('email')} /></label>
          {errors.email && <span className="error">{errors.email.message}</span>}
          <PasswordField
            label="Password"
            autoComplete="new-password"
            error={errors.password?.message}
            resetKey={passwordResetKey}
            {...register('password')}
          />
          <PasswordField
            label="Confirm password"
            autoComplete="new-password"
            error={errors.password_confirmation?.message}
            resetKey={passwordResetKey}
            {...register('password_confirmation')}
          />
          <label className="privacy-consent-check">
            <input type="checkbox" {...register('privacy_consent')} />
            <span>
              I have read the privacy notice and I freely and knowingly agree to the processing of my personal data as described.
              {' '}<PrivacyNoticeLink>Read the privacy notice</PrivacyNoticeLink>.
            </span>
          </label>
          {errors.privacy_consent && <span className="error">{errors.privacy_consent.message}</span>}
          <div><button disabled={isSubmitting}>{isSubmitting ? 'Sending code...' : 'Continue'}</button></div>
          <p className="muted">Already registered? <Link to="/login">Sign in</Link></p>
        </form>
      ) : (
        <section className="card auth">
          <span className="eyebrow">Email verification</span>
          <h1>Check your email</h1>
          <p className="lede small">We sent a 6-digit code to {email}. It expires in 10 minutes.</p>
          {error && <p className="error" role="alert">{error}</p>}
          <form onSubmit={onVerify} noValidate>
            <label htmlFor="verification-code">Verification code</label>
            <input
              id="verification-code"
              className="verification-code-input"
              type="text"
              inputMode="numeric"
              autoComplete="one-time-code"
              maxLength={6}
              value={code}
              onChange={(event) => {
                setCode(event.target.value.replace(/\D/g, '').slice(0, 6))
                setCodeError('')
              }}
              aria-invalid={Boolean(codeError)}
              aria-describedby={codeError ? 'verification-code-error' : undefined}
            />
            {codeError && <span className="error" id="verification-code-error" role="alert">{codeError}</span>}
            <div className="verification-actions">
              <button type="submit" disabled={isVerifying || code.length !== 6}>
                {isVerifying ? 'Verifying...' : 'Verify and create account'}
              </button>
              <button
                type="button"
                className="secondary-btn"
                onClick={onResend}
                disabled={isResending || resendSeconds > 0}
              >
                {isResending ? 'Sending...' : resendSeconds > 0 ? `Resend in ${resendSeconds}s` : 'Resend code'}
              </button>
            </div>
          </form>
          <a className="auth-text-link" href="#register-details" onClick={(event) => {
            event.preventDefault()
            returnToDetails()
          }}>
            Use a different email
          </a>
        </section>
      )}
    </AuthShell>
  )
}
