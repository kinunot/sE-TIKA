import { Link } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { api } from '../lib/api'
import type { Dashboard } from '../lib/types'
import Icon from '../components/Icon'

function ago(iso: string | null) {
  if (!iso) return 'no attempts yet'
  const d = Math.floor((Date.now() - new Date(iso).getTime()) / 86400000)
  if (d < 0) return 'today'
  return d <= 0 ? 'today' : d === 1 ? '1 day ago' : `${d} days ago`
}

function Ring({ pct, done, total }: { pct: number; done: number; total: number }) {
  const r = 52, c = 2 * Math.PI * r
  return (
    <div className="ring" aria-label={`${pct}% complete`}>
      <svg width="132" height="132" viewBox="0 0 132 132">
        <circle cx="66" cy="66" r={r} fill="none" stroke="rgba(255,255,255,.2)" strokeWidth="5" />
        <circle cx="66" cy="66" r={r} fill="none" stroke="#b7d1cb" strokeWidth="5" strokeLinecap="round"
          strokeDasharray={c} strokeDashoffset={c * (1 - pct / 100)} transform="rotate(-90 66 66)" />
      </svg>
      <div className="ring-text"><strong>{pct}%</strong><span>{done} of {total}</span></div>
    </div>
  )
}

export default function Home() {
  const { data, isLoading, isError } = useQuery({
    queryKey: ['dashboard'],
    queryFn: async () => (await api.get<Dashboard>('/dashboard')).data,
  })

  if (isLoading) return <p className="muted">Loading...</p>
  if (isError || !data) return <p className="error">Could not load your dashboard.</p>

  const total = data.scenario_total
  const done = data.attempts_total
  const pct = total ? Math.round((done / total) * 100) : 0
  const firstTryPct = done ? Math.round((data.first_try_best / done) * 100) : 0
  const msPct = data.milestone
    ? Math.min(100, Math.round((done / data.milestone.target) * 100))
    : 100

  return (
    <div className="dashboard-page">
      <h1>Welcome to E-TIKA</h1>
      <p className="lede">Practice ethical judgment through realistic scenarios and reflect on professional decision-making.</p>

      <section className="stats">
        <div className="card">
          <h3 className="stat-title">Training attempts</h3>
          <div className="big">{done}</div>
          <div className="meter"><div style={{ width: `${pct}%` }} /></div>
          <p className="muted small">
            {done} of {total}{data.last_attempt_at ? ` \u00b7 last attempt ${ago(data.last_attempt_at)}` : ' \u00b7 no attempts yet'}
          </p>
        </div>
        <div className="card">
          <h3 className="stat-title">Best-practice choice, first try</h3>
          <div className="big">{firstTryPct}%</div>
          <p className="muted small">{data.first_try_best} of {done} scenarios</p>
        </div>
        <div className="card">
          <h3 className="stat-title">Reflections saved</h3>
          <div className="big">{data.reflections_saved}</div>
          {data.waiting_for_reflection > 0 && <span className="chip orange">{data.waiting_for_reflection} waiting for a reflection</span>}
        </div>
      </section>

      <section className="upnext">
        <div className="upnext-copy">
          <span className="small-label">{data.next ? 'Up next' : 'All done'}</span>
          {data.next ? (
            <>
              <h2>Scenario {data.next.position}: {data.next.title}</h2>
              <p className="tagline-row"><Icon name="tag" size={16} /> {data.next.module}</p>
              <div className="btn-row">
                <Link className="btn light" to={`/training/${data.next.slug}`}>Start scenario</Link>
                <Link className="btn ghost" to="/knowledge">Knowledge check</Link>
              </div>
            </>
          ) : (
            <>
              <h2>You have completed every available scenario.</h2>
              <div className="btn-row"><Link className="btn ghost" to="/knowledge">Knowledge check</Link></div>
            </>
          )}
        </div>
        <Ring pct={pct} done={done} total={total} />
      </section>

      {data.milestone ? (
        <section className="card milestone">
          <span className="m-icon"><Icon name="trophy" size={24} /></span>
          <strong className="m-title">Next milestone: {data.milestone.target} scenarios</strong>
          <div className="m-bar"><div style={{ width: `${msPct}%` }} /></div>
          <span className="m-togo">{data.milestone.to_go} to go</span>
          <Link to="/achievements" className="m-link">View achievements</Link>
        </section>
      ) : (
        <section className="card milestone">
          <span className="m-icon"><Icon name="trophy" size={24} /></span>
          <strong className="m-title">All milestones completed</strong>
          <Link to="/achievements" className="m-link">View achievements</Link>
        </section>
      )}

      <h2 className="section">Your progress</h2>
      <p className="muted">Continue with the next unanswered scenario in any module.</p>

      <section className="modgrid">
        {data.modules.map((m) => {
          const p = m.total ? Math.round((m.completed / m.total) * 100) : 0
          const label = m.total === 0 ? 'Coming soon' : m.completed >= m.total ? 'Review' : m.completed === 0 ? 'Start' : 'Continue'
          return (
            <div className="card modcard" key={m.slug}>
              <h3>{m.title}</h3>
              <p className="muted">{m.description}</p>
              <div className="modcard-bottom">
                <div className="meter"><div style={{ width: `${p}%` }} /></div>
                <p className="small">{m.completed} of {m.total}</p>
                {m.total > 0
                  ? <Link className="pill" to={`/training?module=${m.slug}`}>{label}</Link>
                  : <span className="muted small">{label}</span>}
              </div>
            </div>
          )
        })}
      </section>

      <section className="linkgrid">
        <Link to="/training" className="card linkcard">
          <h3>Scenario training</h3>
          <p className="muted">Work through ethical dilemmas with structured debriefs.</p>
        </Link>
        <Link to="/records" className="card linkcard">
          <h3>My training records</h3>
          <p className="muted">Review past decisions, feedback, and written reflections.</p>
        </Link>
      </section>

      <p className="notice-box">
        Not a disciplinary or individual ranking system. Do not enter names, real incident details,
        confidential records, or personal data. Progress is saved to your account for training purposes only.
      </p>
    </div>
  )
}
