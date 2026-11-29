import { useState } from 'react'
import { Link } from 'react-router-dom'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { api, downloadMyData, errorMessage } from '../lib/api'
import type { RecordData } from '../lib/types'
import Icon from '../components/Icon'

function formatDate(value: string) {
  return new Intl.DateTimeFormat('en-US', { year: 'numeric', month: 'short', day: 'numeric' })
    .format(new Date(value))
}

export default function Records() {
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

  if (records.isLoading) return <p className="muted">Loading training records...</p>
  if (records.isError || !records.data) return <p className="error">Could not load your training records.</p>

  const data = records.data
  return (
    <div className="records-page">
      <div className="page-heading-row">
        <div>
          <span className="eyebrow">My training records</span>
          <h1>Your reflection history</h1>
          <p className="lede">Every attempt and knowledge check is stored against your account, visible only to you.</p>
        </div>
        <Link className="btn" to="/training">New attempt <span aria-hidden="true"> →</span></Link>
      </div>

      <section className="record-stats">
        <article className="card stat-card"><strong>{data.stats.completed}</strong><span>Scenarios completed</span></article>
        <article className="card stat-card"><strong>{data.stats.first_try_best}</strong><span>Recommended on first try</span></article>
        <article className="card stat-card"><strong>{data.stats.reflections}</strong><span>Reflections saved</span></article>
        <article className="card stat-card"><strong>{data.stats.knowledge_average === null ? '—' : `${data.stats.knowledge_average}%`}</strong><span>Knowledge average</span></article>
      </section>

      <section>
        <h2 className="section-title">Scenario attempts</h2>
        {data.attempts.length === 0 ? (
          <p className="card muted">No scenario attempts yet.</p>
        ) : (
          <div className="attempt-list">
            {data.attempts.map((attempt) => (
              <article className="attempt-card card" key={attempt.id}>
                <Link className="attempt-link" to={`/training/${attempt.slug}`} aria-label={`Open ${attempt.title}`}>
                  <div className="attempt-top">
                    <span className="eyebrow">{attempt.module}</span>
                    <div className="attempt-badges">
                      {attempt.first_try_best && <span className="chip success">Recommended on first try</span>}
                      <time dateTime={attempt.date}>{formatDate(attempt.date)}</time>
                    </div>
                  </div>
                  <h3>{attempt.title}</h3>
                  <p className="recommended-summary">{attempt.recommended_summary}</p>
                </Link>

                {attempt.reflection ? (
                  <div className="reflection-view">
                    {editing?.reflectionId === attempt.reflection.id ? (
                      <div className="reflection-editor">
                        <label htmlFor={`reflection-${attempt.reflection.id}`}>Reflection</label>
                        <textarea
                          id={`reflection-${attempt.reflection.id}`}
                          maxLength={500}
                          value={editing.body}
                          onChange={(event) => setEditing({ ...editing, body: event.target.value })}
                        />
                        <div className="reflection-actions">
                          <span className="char-count">{editing.body.length}/500</span>
                          {reflectionError && <span className="error">{reflectionError}</span>}
                          <button type="button" className="pill" onClick={() => setEditing(null)}>Cancel</button>
                          <button type="button" className="btn" disabled={saveReflection.isPending} onClick={() => saveReflection.mutate(editing)}>Save</button>
                        </div>
                      </div>
                    ) : (
                      <>
                        <p>{attempt.reflection.body}</p>
                        <div className="reflection-actions">
                          <button type="button" className="pill" onClick={() => { setReflectionError(''); setEditing({ attemptId: attempt.id, reflectionId: attempt.reflection?.id, body: attempt.reflection?.body ?? '' }) }}>Edit</button>
                          <button type="button" className="pill danger" disabled={deleteReflection.isPending} onClick={() => deleteReflection.mutate(attempt.reflection!.id)}>Delete</button>
                        </div>
                      </>
                    )}
                  </div>
                ) : (
                  editing?.attemptId === attempt.id ? (
                    <div className="reflection-editor">
                      <label htmlFor={`reflection-new-${attempt.id}`}>Reflection</label>
                      <textarea
                        id={`reflection-new-${attempt.id}`}
                        maxLength={500}
                        value={editing.body}
                        onChange={(event) => setEditing({ ...editing, body: event.target.value })}
                      />
                      <div className="reflection-actions">
                        <span className="char-count">{editing.body.length}/500</span>
                        {reflectionError && <span className="error">{reflectionError}</span>}
                        <button type="button" className="pill" onClick={() => setEditing(null)}>Cancel</button>
                        <button type="button" className="btn" disabled={saveReflection.isPending} onClick={() => saveReflection.mutate(editing)}>Save</button>
                      </div>
                    </div>
                  ) : (
                    <button type="button" className="pill add-reflection" onClick={() => { setReflectionError(''); setEditing({ attemptId: attempt.id, body: '' }) }}>Add reflection</button>
                  )
                )}
              </article>
            ))}
          </div>
        )}
      </section>

      <section className="knowledge-history card">
        <div className="history-heading">
          <h2>Knowledge check history</h2>
          <div className="records-export-actions">
            <button type="button" className="btn secondary" onClick={() => void downloadData()} disabled={exporting}>
              <Icon name="download" size={18} /> {exporting ? 'Preparing download...' : 'Download my data'}
            </button>
            <a className="btn secondary" href="/api/v1/records/export"><Icon name="download" size={18} /> Export CSV</a>
          </div>
        </div>
        {exportError && <p className="error" role="alert">{exportError}</p>}
        {data.knowledge.length === 0 ? (
          <p className="muted">No knowledge checks completed yet.</p>
        ) : (
          data.knowledge.map((item) => {
            const percent = item.total ? Math.round((item.score / item.total) * 100) : 0
            return (
              <div className="knowledge-history-row" key={item.id}>
                <time dateTime={item.completed_at}>{formatDate(item.completed_at)}</time>
                <strong>{item.score} of {item.total} ({percent}%)</strong>
              </div>
            )
          })
        )}
      </section>
    </div>
  )
}
