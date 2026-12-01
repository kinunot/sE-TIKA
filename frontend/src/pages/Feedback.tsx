import { useState } from 'react'
import { Link } from 'react-router-dom'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from 'zod'
import { api, errorMessage } from '../lib/api'
import { useT } from '../i18n/LanguageContext'

export default function Feedback() {
  const { t } = useT()
  const feedbackSchema = z.object({
    category: z.enum(['bug', 'content', 'idea', 'other'], { error: t('feedback_category_error') }),
    message: z.string().trim().min(1, t('feedback_message_required')).max(1000, t('feedback_message_max')),
  })
  type FeedbackValues = z.infer<typeof feedbackSchema>
  const [sent, setSent] = useState(false)
  const [serverError, setServerError] = useState('')
  const [sending, setSending] = useState(false)

  const form = useForm<FeedbackValues>({
    resolver: zodResolver(feedbackSchema),
    defaultValues: { category: 'other', message: '' },
  })

  const message = form.watch('message') ?? ''

  const submit = async (values: FeedbackValues) => {
    setServerError('')
    setSending(true)
    try {
      await api.post('/feedback', values)
      setSent(true)
      form.reset({ category: 'other', message: '' })
    } catch (error) {
      const typed = error as {
        response?: {
          status?: number
          data?: { message?: string; errors?: Record<string, string[]> }
        }
      }
      if (typed.response?.status === 429) {
        setServerError(t('feedback_throttle'))
      } else {
        const errors = typed.response?.data?.errors
        if (errors) {
          for (const field of ['category', 'message'] as const) {
            if (errors[field]?.[0]) form.setError(field, { message: errors[field][0] })
          }
        }
        setServerError(errorMessage(error))
      }
    } finally {
      setSending(false)
    }
  }

  if (sent) {
    return (
      <div className="feedback-page">
        <section className="feedback-success card">
          <h1>{t('feedback_thanks')}</h1>
          <p className="muted">{t('feedback_recorded')}</p>
          <div className="feedback-actions">
            <Link className="btn secondary" to="/">{t('common_back_dashboard')}</Link>
            <button type="button" className="btn" onClick={() => setSent(false)}>{t('feedback_another')}</button>
          </div>
        </section>
      </div>
    )
  }

  return (
    <div className="feedback-page">
      <span className="eyebrow">{t('feedback_title')}</span>
      <h1>{t('feedback_heading')}</h1>
      <p className="lede">{t('feedback_lede')}</p>

      <section className="feedback-card card">
        <form onSubmit={form.handleSubmit(submit)} noValidate>
          <label htmlFor="feedback-category">
            {t('feedback_category')}
            <select id="feedback-category" {...form.register('category')}>
              <option value="bug">{t('feedback_bug')}</option>
              <option value="content">{t('feedback_content')}</option>
              <option value="idea">{t('feedback_idea')}</option>
              <option value="other">{t('feedback_other')}</option>
            </select>
          </label>
          {form.formState.errors.category && (
            <p className="field-error" role="alert">{form.formState.errors.category.message}</p>
          )}

          <label htmlFor="feedback-message">
            {t('feedback_message')}
            <textarea
              id="feedback-message"
              rows={8}
              maxLength={1000}
              placeholder={t('feedback_placeholder')}
              aria-describedby="feedback-counter"
              {...form.register('message')}
            />
          </label>
          <div className="feedback-message-meta">
            {form.formState.errors.message
              ? <p className="field-error" role="alert">{form.formState.errors.message.message}</p>
              : <span />}
            <span id="feedback-counter" className="char-count">{message.length} / 1000</span>
          </div>

          <p className="feedback-privacy notice-box">
            {t('feedback_privacy')}
          </p>

          {serverError && <p className="feedback-server-error error" role="alert">{serverError}</p>}

          <div className="feedback-actions">
            <Link className="btn secondary" to="/">{t('common_cancel')}</Link>
            <button type="submit" className="btn" disabled={sending}>
              {sending ? t('feedback_sending') : t('feedback_send')}
            </button>
          </div>
        </form>
      </section>
    </div>
  )
}
