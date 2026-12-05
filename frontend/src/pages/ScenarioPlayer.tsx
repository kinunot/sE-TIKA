import { useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { api, errorMessage } from '../lib/api'
import type { AnswerResult, ScenarioDetail } from '../lib/types'
import { useT } from '../i18n/LanguageContext'
import Modal from '../components/Modal'

export default function ScenarioPlayer() {
  const { slug = '' } = useParams()
  // key={slug} resets all local state when the Next button changes the scenario
  return <Player key={slug} slug={slug} />
}

function Player({ slug }: { slug: string }) {
  const { t } = useT()
  const navigate = useNavigate()
  const qc = useQueryClient()
  const { data, isLoading, isError } = useQuery({
    queryKey: ['scenario', slug],
    queryFn: async () => (await api.get<ScenarioDetail>(`/scenarios/${slug}`)).data,
  })

  const [picked, setPicked] = useState<number | null>(null)
  const [result, setResult] = useState<AnswerResult | null>(null)
  const [submitting, setSubmitting] = useState(false)
  const [error, setError] = useState('')
  const [note, setNote] = useState('')
  const [noteState, setNoteState] = useState<'idle' | 'saving' | 'saved'>('idle')
  const [noteError, setNoteError] = useState('')
  const [completionModalOpen, setCompletionModalOpen] = useState(false)
  const [completionModalOpened, setCompletionModalOpened] = useState(false)

  if (isLoading) return <p className="muted">{t('scenario_loading')}</p>
  if (isError || !data) return (
    <>
      <p className="error">{t('scenario_load_error')}</p>
      <Link className="btn secondary" to="/">{t('common_back_dashboard')}</Link>
    </>
  )

  const submit = async () => {
    if (picked === null) return
    setSubmitting(true)
    setError('')
    try {
      const r = await api.post<AnswerResult>(`/scenarios/${slug}/answer`, { option_id: picked })
      setResult(r.data)
      qc.invalidateQueries({ queryKey: ['dashboard'] })
      qc.invalidateQueries({ queryKey: ['scenario', slug] })
      qc.invalidateQueries({ queryKey: ['modules'] })
      qc.invalidateQueries({ queryKey: ['achievements'] })
      qc.invalidateQueries({ queryKey: ['module-scenarios'] })
    } catch (e) {
      setError(errorMessage(e))
    } finally {
      setSubmitting(false)
    }
  }

  const saveNote = async () => {
    if (!result || !note.trim()) return
    setNoteState('saving')
    setNoteError('')
    try {
      await api.post(`/attempts/${result.attempt_id}/reflection`, { body: note })
      setNoteState('saved')
      qc.invalidateQueries({ queryKey: ['dashboard'] })
    } catch (e) {
      setNoteState('idle')
      setNoteError(errorMessage(e))
    }
  }

  return (
    <>
      <p className="muted">{data.module.title} &middot; Scenario {data.number} &middot; <span className="badge">{data.level}</span></p>
      <h1>{result?.scenario_title ?? data.title}</h1>

      <section className="panel">
        <p className="situation">{data.situation}</p>
      </section>

      <section className="panel">
        <h2>{result ? t('scenario_choice') : t('scenario_question')}</h2>
        {result && <p><strong>{result.option_label}</strong></p>}
        <div className="options">
          {data.options.map((o, i) => {
            const classes = ['opt']
            if (picked === o.id) classes.push('picked')
            if (result && result.recommended.id === o.id) classes.push('best')
            return (
              <button
                key={o.id}
                type="button"
                className={classes.join(' ')}
                disabled={!!result || submitting}
                onClick={() => setPicked(o.id)}
                aria-pressed={picked === o.id}
              >
                <span className="letter">{String.fromCharCode(65 + i)}</span>
                <span>{o.label}</span>
              </button>
            )
          })}
        </div>
        {error && <p className="error" role="alert">{error}</p>}
        {!result && (
          <button onClick={submit} disabled={picked === null || submitting}>
            {submitting ? t('scenario_submitting') : t('scenario_submit')}
          </button>
        )}
      </section>

      {result && (
        <>
          <section className={`panel result ${result.is_best_practice ? 'good' : 'bad'}`}>
            <h2>{result.is_best_practice ? t('scenario_best') : t('scenario_not_recommended')}</h2>
            {result.outcome && <p>{result.outcome}</p>}
            {result.principle && <p className="muted"><strong>{t('scenario_principle')}</strong> {result.principle}</p>}
            {!result.is_best_practice && result.recommended.label && (
              <p><strong>{t('scenario_recommended')}</strong> {result.recommended.label}</p>
            )}
            {result.recommended.summary && <p className="muted">{result.recommended.summary}</p>}
          </section>

          <section className="panel">
            <h2>{t('scenario_reflection')} <span className="muted">{t('scenario_optional')}</span></h2>
            <textarea
              rows={4}
              maxLength={500}
              value={note}
              onChange={(e) => { setNote(e.target.value); setNoteState('idle') }}
              placeholder={t('scenario_reflection_placeholder')}
            />
            <div className="row">
              <small className="muted">{note.length} / 500</small>
              <button className="secondary-btn" onClick={saveNote} disabled={!note.trim() || noteState === 'saving'}>
                {noteState === 'saving' ? t('scenario_saving_reflection') : noteState === 'saved' ? t('scenario_reflection_saved') : t('scenario_save_reflection')}
              </button>
            </div>
            {noteError && <p className="error" role="alert">{noteError}</p>}
          </section>

          {result.module_completion.module_just_completed ? (
            <div className="next-row">
              <button
                type="button"
                className="btn"
                onClick={() => {
                  if (completionModalOpened) {
                    navigate(`/training?module=${result.module_completion.module.slug}`)
                    return
                  }
                  setCompletionModalOpened(true)
                  setCompletionModalOpen(true)
                }}
              >
                {completionModalOpened ? 'Review this module' : 'Next'}
              </button>
              <Link className="btn secondary" to="/training">Back to Training</Link>
            </div>
          ) : (
            <div className="next-row">
              {result.next ? (
                <Link className="btn" to={`/training/${result.next.slug}`}>{t('scenario_next', { title: result.next.title })} &rarr;</Link>
              ) : (
                <p className="muted">{t('scenario_completed')}</p>
              )}
              <Link className="btn secondary" to="/">{t('common_back_dashboard')}</Link>
            </div>
          )}

          {completionModalOpen && result.module_completion.module_just_completed && (
            <Modal
              className="module-completion-modal"
              title={`Module complete: ${result.module_completion.module.title}`}
              onClose={() => setCompletionModalOpen(false)}
              maxWidth={520}
              initialFocus="title"
              footer={(
                <div className="module-completion-modal-actions">
                  {result.module_completion.next_module && (
                    <Link className="btn" to={`/training/${result.module_completion.next_module.first_scenario.slug}`}>
                      Continue to {result.module_completion.next_module.title}
                    </Link>
                  )}
                  <Link className="btn secondary" to={`/training?module=${result.module_completion.module.slug}`}>
                    Review this module
                  </Link>
                  <Link className="btn secondary" to="/training">Back to Training</Link>
                </div>
              )}
            >
              <div className="module-completion-modal-content">
                <p>You have completed all {result.module_completion.total} scenarios in this module.</p>
                <p className="module-completion-summary">
                  Best-practice answers: {result.module_completion.best_practice_answers} of {result.module_completion.answers}
                </p>
                {result.module_completion.certificate_earned && (
                  <p>
                    A certificate has been awarded for this module.{' '}
                    <Link to={`/certificates/${result.module_completion.module.slug}`}>View your certificate</Link>
                  </p>
                )}
                {!result.module_completion.next_module && (
                  <p>You have completed all modules. <Link to="/records">View Records</Link>.</p>
                )}
                <div className="module-completion-related-links">
                  <Link to="/knowledge">Take the Knowledge Check</Link>
                  {!result.module_completion.next_module && (
                    <>
                      <Link to="/records#reflections">Review reflections</Link>
                      <Link to="/achievements">View certificates</Link>
                    </>
                  )}
                </div>
              </div>
            </Modal>
          )}
        </>
      )}
    </>
  )
}
