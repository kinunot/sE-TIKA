import { useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from 'zod'
import { useAuth } from '../auth/AuthContext'
import AuthShell from '../components/AuthShell'
import PasswordField from '../components/PasswordField'
import { errorMessage } from '../lib/api'

const schema = z.object({
  current_password: z.string().min(1, 'Enter your temporary password.'),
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

export default function ChangePassword() {
  const { changePassword } = useAuth()
  const navigate = useNavigate()
  const [serverError, setServerError] = useState('')
  const { register, handleSubmit, formState: { errors, isSubmitting } } = useForm<FormValues>({
    resolver: zodResolver(schema),
  })

  const submit = async (values: FormValues) => {
    setServerError('')
    try {
      await changePassword(values.current_password, values.password, values.password_confirmation)
      navigate('/', { replace: true })
    } catch (error) {
      setServerError(errorMessage(error))
    }
  }

  return (
    <AuthShell>
      <section className="card auth">
        <h1>Change your temporary password</h1>
        <p className="lede small">Choose a password with at least 12 characters, including a letter and a number.</p>
        <form onSubmit={handleSubmit(submit)} noValidate>
          <PasswordField
            label="Temporary password"
            autoComplete="current-password"
            error={errors.current_password?.message}
            {...register('current_password')}
          />
          <PasswordField
            label="New password"
            autoComplete="new-password"
            error={errors.password?.message}
            {...register('password')}
          />
          <PasswordField
            label="Confirm new password"
            autoComplete="new-password"
            error={errors.password_confirmation?.message}
            {...register('password_confirmation')}
          />
          {serverError && <p className="error" role="alert">{serverError}</p>}
          <button type="submit" disabled={isSubmitting}>
            {isSubmitting ? 'Saving…' : 'Save new password'}
          </button>
        </form>
      </section>
    </AuthShell>
  )
}
