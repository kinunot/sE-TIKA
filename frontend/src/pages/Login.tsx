import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from 'zod'
import { Link, Navigate, useLocation, useNavigate } from 'react-router-dom'
import { useAuth } from '../auth/AuthContext'
import { errorMessage } from '../lib/api'
import AuthShell from '../components/AuthShell'
import PasswordField from '../components/PasswordField'
import { useT } from '../i18n/LanguageContext'

export default function Login() {
  const { t } = useT()
  const schema = z.object({
    email: z.string().min(1, t('login_email_required')).email(t('login_email_valid')),
    password: z.string().min(1, t('login_password_required')),
  })
  type Form = z.infer<typeof schema>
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
      nav(v.email ? '/' : '/')
    }
    catch (e) { setError(errorMessage(e)) }
  }

  return (
    <AuthShell>
      <form className="card auth" onSubmit={handleSubmit(onSubmit)} noValidate>
        <span className="eyebrow">{t('login_secure')}</span>
        <h1>{t('login_heading')}</h1>
        <p className="lede small">{t('login_lede')}</p>
        {notice && <p className="success-message" role="status">{notice}</p>}
        {error && <p className="error" role="alert">{error}</p>}
        <label>{t('login_email')}<input type="email" autoComplete="email" {...register('email')} /></label>
        {errors.email && <span className="error">{errors.email.message}</span>}
        <PasswordField
          label={t('login_password')}
          autoComplete="current-password"
          error={errors.password?.message}
          resetKey={passwordResetKey}
          {...register('password')}
        />
        <div><button disabled={isSubmitting}>{isSubmitting ? t('login_signing') : t('login_sign_in')}</button></div>
        <p><Link to="/forgot-password">Forgot password?</Link></p>
        <p className="muted">{t('login_no_account')} <Link to="/register">{t('login_create')}</Link></p>
      </form>
    </AuthShell>
  )
}
