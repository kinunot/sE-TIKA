import { useState } from 'react'
import { Link } from 'react-router-dom'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { api, downloadMyData, errorMessage } from '../lib/api'
import type { RecordData } from '../lib/types'
import Icon from '../components/Icon'
import { useT } from '../i18n/LanguageContext'

function formatDate(value: string, locale: string) {
  return new Intl.DateTimeFormat(locale, { year: 'numeric', month: 'short', day: 'numeric' })
    .format(new Date(value))
}

export default function Records() {
  const { t, locale } = useT()
  const queryClient = useQueryClient()
  const [editing, setEditing] = useState<{ attemptId: number; reflectionId?: number; body: string } | null>(null)
  const [reflectionError, setReflectionError] = useState('')
  const [exporting, setExporting] = useState(false)
  const [exportError, setExportError] = useState('')

  const records = useQuery({
    queryKey: ['records'],
    queryFn: async () => (await api.get<RecordData>('/records')).data,
  })

  const saveReflection = useMutation({
    mutationFn: async (draft: { attemptId: number; reflectionId?: number; body: string }) => {
      if (draft.reflectionId) {
        return (await api.patch(`/reflections/${draft.reflectionId}`, { body: draft.body })).data
      }
      return (await api.post(`/attempts/${draft.attemptId}/reflection`, { body: draft.body })).data
    },
    onSuccess: () => {
      setEditing(null)
      setReflectionError('')
      for (const key of [['dashboard'], ['records'], ['achievements'], ['modules'], ['module-scenarios']] as const) {
        void queryClient.invalidateQueries({ queryKey: [...key] })
      }
    },
    onError: (error) => setReflectionError(errorMessage(error)),
  })

  const deleteReflection = useMutation({
    mutationFn: async (reflectionId: number) => api.delete(`/reflections/${reflectionId}`),
    onSuccess: () => {
      for (const key of [['dashboard'], ['records'], ['achievements'], ['modules'], ['module-scenarios']] as const) {
        void queryClient.invalidateQueries({ queryKey: [...key] })
      }
    },
  })

  const downloadData = async () => {
    setExportError('')
    setExporting(true)
    try {
      await downloadMyData()
    } catch (error) {
      setExportError(errorMessage(error))
    } finally {
      setExporting(false)
    }
  }

  if (records.isLoading) return <p className="muted">{t('records_loading')}</p>
  if (records.isError || !records.data) return <p className="error">{t('records_load_error')}</p>

  const data = records.data
  return (
    <div className="records-page">
      <div className="page-heading-row">
        <div>
          <span className="eyebrow">{t('records_title')}</span>
          <h1>{t('records_heading')}</h1>
          <p className="lede">{t('records_lede')}</p>
        </div>
        <Link className="btn" to="/training">{t('records_new_attempt')} <span aria-hidden="true"> →</span></Link>
      </div>

      <section className="record-stats">
        <article className="card stat-card"><strong>{data.stats.completed}</strong><span>{t('records_completed')}</span></article>
        <article className="card stat-card"><strong>{data.stats.first_try_best}</strong><span>{t('records_first_try')}</span></article>
        <article className="card stat-card"><strong>{data.stats.reflections}</strong><span>{t('records_reflections')}</span></article>
        <article className="card stat-card"><strong>{data.stats.knowledge_average === null ? '—' : `${data.stats.knowledge_average}%`}</strong><span>{t('records_knowledge_average')}</span></article>
      </section>

      <section id="reflections">
        <h2 className="section-title">{t('records_scenario_attempts')}</h2>
        {data.attempts.length === 0 ? (
          <p className="card muted">{t('records_no_attempts')}</p>
        ) : (
          <div className="attempt-list">
            {data.attempts.map((attempt) => (
              <article className="attempt-card card" key={attempt.id}>
                <Link className="attempt-link" to={`/training/${attempt.slug}`} aria-label={t('records_open', { title: attempt.title })}>
                  <div className="attempt-top">
                    <span className="eyebrow">{attempt.module}</span>
                    <div className="attempt-badges">
                      {attempt.first_try_best && <span className="chip success">{t('records_first_try')}</span>}
                      <time dateTime={attempt.date}>{formatDate(attempt.date, locale)}</time>
                    </div>
                  </div>
                  <h3>{attempt.title}</h3>
                  <p className="recommended-summary">{attempt.recommended_summary}</p>
                  {attempt.option_label && <p><strong>{attempt.option_label}</strong></p>}
                  {attempt.outcome && <p>{attempt.outcome}</p>}
                  {attempt.principle && <p className="muted">{attempt.principle}</p>}
                </Link>

                {attempt.reflection ? (
                  <div className="reflection-view">
                    {editing?.reflectionId === attempt.reflection.id ? (
                      <div className="reflection-editor">
                        <label htmlFor={`reflection-${attempt.reflection.id}`}>{t('records_reflection')}</label>
                        <textarea
                          id={`reflection-${attempt.reflection.id}`}
                          maxLength={500}
                          value={editing.body}
                          onChange={(event) => setEditing({ ...editing, body: event.target.value })}
                        />
                        <div className="reflection-actions">
                          <span className="char-count">{editing.body.length}/500</span>
                          {reflectionError && <span className="error">{reflectionError}</span>}
                          <button type="button" className="pill" onClick={() => setEditing(null)}>{t('common_cancel')}</button>
                          <button type="button" className="btn" disabled={saveReflection.isPending} onClick={() => saveReflection.mutate(editing)}>{t('common_save')}</button>
                        </div>
                      </div>
                    ) : (
                      <>
                        <p>{attempt.reflection.body}</p>
                        <div className="reflection-actions">
                          <button type="button" className="pill" onClick={() => { setReflectionError(''); setEditing({ attemptId: attempt.id, reflectionId: attempt.reflection?.id, body: attempt.reflection?.body ?? '' }) }}>{t('records_edit')}</button>
                          <button type="button" className="pill danger" disabled={deleteReflection.isPending} onClick={() => deleteReflection.mutate(attempt.reflection!.id)}>{t('records_delete')}</button>
                        </div>
                      </>
                    )}
                  </div>
                ) : (
                  editing?.attemptId === attempt.id ? (
                    <div className="reflection-editor">
                      <label htmlFor={`reflection-new-${attempt.id}`}>{t('records_reflection')}</label>
                      <textarea
                        id={`reflection-new-${attempt.id}`}
                        maxLength={500}
                        value={editing.body}
                        onChange={(event) => setEditing({ ...editing, body: event.target.value })}
                      />
                      <div className="reflection-actions">
                        <span className="char-count">{editing.body.length}/500</span>
                        {reflectionError && <span className="error">{reflectionError}</span>}
                        <button type="button" className="pill" onClick={() => setEditing(null)}>{t('common_cancel')}</button>
                        <button type="button" className="btn" disabled={saveReflection.isPending} onClick={() => saveReflection.mutate(editing)}>{t('common_save')}</button>
                      </div>
                    </div>
                  ) : (
                    <button type="button" className="pill add-reflection" onClick={() => { setReflectionError(''); setEditing({ attemptId: attempt.id, body: '' }) }}>{t('records_add_reflection')}</button>
                  )
                )}
              </article>
            ))}
          </div>
        )}
      </section>

      <section className="knowledge-history card">
        <div className="history-heading">
          <h2>{t('records_knowledge_history')}</h2>
          <div className="records-export-actions">
            <button type="button" className="btn secondary" onClick={() => void downloadData()} disabled={exporting}>
              <Icon name="download" size={18} /> {exporting ? t('settings_prepare_download') : t('settings_download')}
            </button>
            <a className="btn secondary" href="/api/v1/records/export"><Icon name="download" size={18} /> {t('records_export_csv')}</a>
          </div>
        </div>
        {exportError && <p className="error" role="alert">{exportError}</p>}
        {data.knowledge.length === 0 ? (
          <p className="muted">{t('records_no_knowledge')}</p>
        ) : (
          data.knowledge.map((item) => {
            const percent = item.total ? Math.round((item.score / item.total) * 100) : 0
            return (
              <div className="knowledge-history-row" key={item.id}>
                <time dateTime={item.completed_at}>{formatDate(item.completed_at, locale)}</time>
                <strong>{item.score} of {item.total} ({percent}%)</strong>
              </div>
            )
          })
        )}
      </section>
    </div>
  )
}
