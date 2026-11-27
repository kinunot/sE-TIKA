import { Link } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { api } from '../lib/api'
import type { Dashboard } from '../lib/types'
import { useAuth } from '../auth/AuthContext'

export default function Home() {
  const { user } = useAuth()
  const { data, isLoading, isError } = useQuery({
    queryKey: ['dashboard'],
    queryFn: async () => (await api.get<Dashboard>('/dashboard')).data,
  })

  if (isLoading) return <p className="muted">Loading...</p>
  if (isError || !data) return <p className="error">Could not load your dashboard.</p>

  const stats = [
    { label: 'Scenarios completed', value: `${data.attempts_total} / ${data.scenario_total}` },
    { label: 'Best-practice on first try', value: data.first_try_best },
    { label: 'Reflections saved', value: data.reflections_saved },
    { label: 'Waiting for reflection', value: data.waiting_for_reflection },
  ]

  return (
    <>
      <h1>Welcome back, {user?.name.split(' ')[0]}</h1>
      <p className="muted">
        {data.milestone.to_go > 0
          ? `${data.milestone.to_go} more scenarios to reach your next milestone (${data.milestone.target}).`
          : 'Milestone reached.'}
      </p>

      <section className="stats">
        {stats.map((s) => (
          <div className="stat" key={s.label}>
            <div className="stat-value">{s.value}</div>
            <div className="stat-label">{s.label}</div>
          </div>
        ))}
      </section>

      {data.next && (
        <section className="panel">
          <h2>Continue training</h2>
          <p>
            <strong>{data.next.module}</strong> - Scenario {data.next.position}: {data.next.title}
          </p>
          <Link className="btn" to={`/training/${data.next.slug}`}>Start next scenario</Link>
        </section>
      )}

      <section className="panel">
        <h2>Modules</h2>
        <div className="modules">
          {data.modules.map((m) => {
            const pct = m.total ? Math.round((m.completed / m.total) * 100) : 0
            return (
              <Link key={m.slug} to={`/training?module=${m.slug}`} className="module">
                <strong>{m.title}</strong>
                <span className="muted">{m.description}</span>
                <div className="bar"><div style={{ width: `${pct}%` }} /></div>
                <small>{m.completed} / {m.total} completed</small>
              </Link>
            )
          })}
        </div>
      </section>

      <section className="panel">
        <h2>Knowledge check</h2>
        <p className="muted">
          {data.knowledge.last
            ? `Last score: ${data.knowledge.last}`
            : `${data.knowledge.questions} questions. Not taken yet.`}
        </p>
        <Link className="btn secondary" to="/knowledge">Open knowledge check</Link>
      </section>
    </>
  )
}
