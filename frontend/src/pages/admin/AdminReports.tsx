import { useEffect, useState, type KeyboardEvent } from 'react'
import AdminQuestionDifficulty from './AdminQuestionDifficulty'
import AdminTraineesNeedingSupport from './AdminTraineesNeedingSupport'
import { api, errorMessage } from '../../lib/api'

export default function AdminReports() {
  const [tab, setTab] = useState<'overview' | 'support' | 'difficulty'>('overview')
  const [data, setData] = useState<{
    attempt_completion: { attempts: number; best_practice: number }
    knowledge: { completed: number; average_percent: number }
  } | null>(null)
  const [from, setFrom] = useState('')
  const [to, setTo] = useState('')
  const [error, setError] = useState('')

  useEffect(() => {
    let active = true
    api.get('/admin/analytics', { params: { from: from || undefined, to: to || undefined } })
      .then((response) => {
        if (active) setData(response.data)
      })
      .catch((cause: unknown) => {
        if (active) setError(errorMessage(cause))
      })
    return () => { active = false }
  }, [from, to])

  const tabs: { id: typeof tab; label: string }[] = [
    { id: 'overview', label: 'Overview' },
    { id: 'support', label: 'Trainees Needing Support' },
    { id: 'difficulty', label: 'Question Difficulty' },
  ]

  const handleTabKeyDown = (event: KeyboardEvent<HTMLButtonElement>) => {
    if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight' && event.key !== 'Home' && event.key !== 'End') return
    event.preventDefault()
    const currentIndex = tabs.findIndex((item) => item.id === tab)
    const nextIndex = event.key === 'Home'
      ? 0
      : event.key === 'End'
        ? tabs.length - 1
        : (currentIndex + (event.key === 'ArrowRight' ? 1 : tabs.length - 1)) % tabs.length
    const nextTab = tabs[nextIndex]
    setTab(nextTab.id)
    document.getElementById(`reports-tab-${nextTab.id}`)?.focus()
  }

  return (
    <div className="admin-page">
      <div className="admin-page-heading">
        <div><span className="admin-eyebrow">Administration</span><h1>Reports &amp; Analytics</h1></div>
      </div>
      <div className="admin-analytics-tabs" role="tablist" aria-label="Reports and analytics views">
        {tabs.map((item) => (
          <button key={item.id} id={`reports-tab-${item.id}`} type="button" role="tab"
            aria-selected={tab === item.id} aria-controls={`reports-panel-${item.id}`}
            tabIndex={tab === item.id ? 0 : -1} onClick={() => setTab(item.id)} onKeyDown={handleTabKeyDown}>
            {item.label}
          </button>
        ))}
      </div>
      {tab === 'overview' && (
        <section className="admin-panel" id="reports-panel-overview" role="tabpanel" aria-labelledby="reports-tab-overview">
          <h2>Training overview</h2>
          <div className="admin-toolbar admin-analytics-filters">
            <label htmlFor="reports-from">From<input id="reports-from" type="date" value={from} onChange={(event) => { setFrom(event.target.value); setError('') }} /></label>
            <label htmlFor="reports-to">To<input id="reports-to" type="date" value={to} onChange={(event) => { setTo(event.target.value); setError('') }} /></label>
          </div>
          {error && <p className="error" role="alert">{error}</p>}
          {data ? <div className="admin-stats">
            <article className="admin-stat"><span>Training Attempts</span><strong>{data.attempt_completion.attempts}</strong></article>
            <article className="admin-stat"><span>Best-Practice Decisions</span><strong>{data.attempt_completion.best_practice}</strong></article>
            <article className="admin-stat"><span>Completed Knowledge Checks</span><strong>{data.knowledge.completed}</strong></article>
            <article className="admin-stat"><span>Knowledge Average</span><strong>{data.knowledge.average_percent}%</strong></article>
          </div> : !error && <p className="muted" role="status">Loading report data…</p>}
        </section>
      )}
      {tab === 'support' && (
        <div id="reports-panel-support" role="tabpanel" aria-labelledby="reports-tab-support">
          <AdminTraineesNeedingSupport />
        </div>
      )}
      {tab === 'difficulty' && (
        <div id="reports-panel-difficulty" role="tabpanel" aria-labelledby="reports-tab-difficulty">
          <AdminQuestionDifficulty />
        </div>
      )}
    </div>
  )
}
