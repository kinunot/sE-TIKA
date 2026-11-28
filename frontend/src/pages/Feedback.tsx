import { useState } from 'react'
import { Link } from 'react-router-dom'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from 'zod'
import { api, errorMessage } from '../lib/api'

const feedbackSchema = z.object({
  category: z.enum(['bug', 'content', 'idea', 'other'], {
    error: 'Choose a feedback category.',
  }),
  message: z.string()
    .trim()
    .min(1, 'Enter a message.')
    .max(1000, 'Message must be 1000 characters or fewer.'),
})

type FeedbackValues = z.infer<typeof feedbackSchema>

export default function Feedback() {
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
        setServerError('You are sending feedback too quickly. Please wait a minute and try again.')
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
          <h1>Thank you for your feedback.</h1>
          <p className="muted">Your message has been recorded.</p>
          <div className="feedback-actions">
            <Link className="btn secondary" to="/">Back to dashboard</Link>
            <button type="button" className="btn" onClick={() => setSent(false)}>Send another</button>
          </div>
        </section>
      </div>
    )
  }

  return (
    <div className="feedback-page">
      <span className="eyebrow">Send feedback</span>
      <h1>Share your feedback</h1>
      <p className="lede">
        Tell us what worked, what was confusing, and what should change.
        Your feedback helps improve this research prototype.
      </p>

      <section className="feedback-card card">
        <form onSubmit={form.handleSubmit(submit)} noValidate>
          <label htmlFor="feedback-category">
            Category
            <select id="feedback-category" {...form.register('category')}>
              <option value="bug">Bug</option>
              <option value="content">Scenario content</option>
              <option value="idea">Idea</option>
              <option value="other">Other</option>
            </select>
          </label>
          {form.formState.errors.category && (
            <p className="field-error" role="alert">{form.formState.errors.category.message}</p>
          )}

          <label htmlFor="feedback-message">
            Message
            <textarea
              id="feedback-message"
              rows={8}
              maxLength={1000}
              placeholder="Describe your feedback"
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
            Do not include names, real incident details, confidential records, or personal data in your feedback.
          </p>

          {serverError && <p className="feedback-server-error error" role="alert">{serverError}</p>}

          <div className="feedback-actions">
            <Link className="btn secondary" to="/">Cancel</Link>
            <button type="submit" className="btn" disabled={sending}>
              {sending ? 'Sending...' : 'Send feedback'}
            </button>
          </div>
        </form>
      </section>
    </div>
  )
}
