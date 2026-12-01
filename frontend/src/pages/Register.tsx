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
import { useT } from '../i18n/LanguageContext'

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
  const { t } = useT()
  const schema = z.object({
    name: z.string().min(1, t('register_name_required')).max(100),
    email: z.string().min(1, t('login_email_required')).email(t('login_email_valid')),
    password: z.string().min(12, t('register_password_min'))
      .regex(/[A-Za-z]/, t('register_password_letter')).regex(/[0-9]/, t('register_password_number')),
    password_confirmation: z.string(),
    privacy_consent: z.boolean().refine((accepted) => accepted, t('register_consent_required')),
  }).refine((v) => v.password === v.password_confirmation, {
    path: ['password_confirmation'], message: t('register_password_match'),
  })
  type Form = z.infer<typeof schema>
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
      setCodeError(t('register_enter_code'))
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
          <span className="eyebrow">{t('register_create')}</span>
          <h1>{t('register_heading')}</h1>
          <p className="lede small">{t('register_lede')}</p>
          {error && <p className="error" role="alert">{error}</p>}
          <label>{t('register_full_name')}<input autoComplete="name" {...register('name')} /></label>
          {errors.name && <span className="error">{errors.name.message}</span>}
          <label>{t('login_email')}<input type="email" autoComplete="email" {...register('email')} /></label>
          {errors.email && <span className="error">{errors.email.message}</span>}
          <PasswordField
            label={t('login_password')}
            autoComplete="new-password"
            error={errors.password?.message}
            resetKey={passwordResetKey}
            {...register('password')}
          />
          <PasswordField
            label={t('register_confirm_password')}
            autoComplete="new-password"
            error={errors.password_confirmation?.message}
            resetKey={passwordResetKey}
            {...register('password_confirmation')}
          />
          <label className="privacy-consent-check">
            <input type="checkbox" {...register('privacy_consent')} />
            <span>
              {t('register_consent')}
              {' '}<PrivacyNoticeLink>{t('settings_read_privacy')}</PrivacyNoticeLink>.
            </span>
          </label>
          {errors.privacy_consent && <span className="error">{errors.privacy_consent.message}</span>}
          <div><button disabled={isSubmitting}>{isSubmitting ? t('register_sending') : t('common_continue')}</button></div>
          <p className="muted">{t('register_already')} <Link to="/login">{t('register_sign_in')}</Link></p>
        </form>
      ) : (
        <section className="card auth">
          <span className="eyebrow">{t('register_verification')}</span>
          <h1>{t('register_check_email')}</h1>
          <p className="lede small">{t('register_code_sent', { email })}</p>
          {error && <p className="error" role="alert">{error}</p>}
          <form onSubmit={onVerify} noValidate>
            <label htmlFor="verification-code">{t('register_verification_code')}</label>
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
                {isVerifying ? t('register_verifying') : t('register_verify')}
              </button>
              <button
                type="button"
                className="secondary-btn"
                onClick={onResend}
                disabled={isResending || resendSeconds > 0}
              >
                {isResending ? t('register_resend_sending') : resendSeconds > 0 ? t('register_resend_in', { seconds: resendSeconds }) : t('register_resend')}
              </button>
            </div>
          </form>
          <a className="auth-text-link" href="#register-details" onClick={(event) => {
            event.preventDefault()
            returnToDetails()
          }}>
            {t('register_different_email')}
          </a>
        </section>
      )}
    </AuthShell>
  )
}
