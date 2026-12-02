import { useEffect, useState } from 'react'
import { api } from '../../lib/api'

type Summary = {
  trainees: number; active_trainees: number; scenarios: number; attempts: number
  average_performance: number; knowledge: { completed: number; average_percent: number }
  pending_reflections: number; achievements_earned: number; certificates_earned: number
  modules: { title: string; scenarios: number; attempts: number; participants: number }[]
}

export default function AdminDashboard() {
  const [data, setData] = useState<Summary | null>(null)
  const [analytics, setAnalytics] = useState<any>(null)

  useEffect(() => {
    api.get('/admin/summary').then((r) => setData(r.data))
    api.get('/admin/analytics').then((r) => setAnalytics(r.data))
  }, [])

  const cards = data ? [
    ['Total Trainees', data.trainees],
    ['Active Trainees', data.active_trainees],
    ['Total Training Scenarios', data.scenarios],
    ['Total Training Attempts', data.attempts],
    ['Average Training Performance', `${data.average_performance}%`],
    ['Completed Knowledge Checks', data.knowledge.completed],
    ['Pending Reflections', data.pending_reflections],
    ['Certificates Earned', data.certificates_earned],
  ] : []

  return (
    <div className="admin-page">
      <div className="admin-page-heading">
        <div><span className="admin-eyebrow">Administrator</span><h1>Dashboard</h1></div>
      </div>
      <div className="admin-stats">
        {cards.map(([label, value]) => <article className="admin-stat" key={String(label)}><span>{label}</span><strong>{value}</strong></article>)}
      </div>
      <div className="admin-grid">
        <section className="admin-panel">
          <h2>Trainee Registration Activity</h2>
          {analytics?.registrations?.length ? (
            <div className="admin-table-wrap"><table><thead><tr><th>Date</th><th>Registrations</th></tr></thead><tbody>
              {analytics.registrations.map((row: any) => <tr key={row.date}><td>{row.date}</td><td>{row.count}</td></tr>)}
            </tbody></table></div>
          ) : <p className="muted">No registration activity yet.</p>}
        </section>
        <section className="admin-panel">
          <h2>Ethical Domain Performance</h2>
          {analytics?.domain_performance?.length ? analytics.domain_performance.map((row: any) => (
            <div className="admin-progress" key={row.domain}>
              <div><span>{row.domain}</span><strong>{row.percent}%</strong></div>
              <div className="meter"><div style={{ width: `${row.percent}%` }} /></div>
            </div>
          )) : <p className="muted">No training attempts yet.</p>}
        </section>
      </div>
      <section className="admin-panel">
        <h2>Recent Training Attempts</h2>
        {analytics?.recent_attempts?.length ? (
          <div className="admin-table-wrap"><table><thead><tr><th>Trainee</th><th>Scenario</th><th>Result</th><th>Date</th></tr></thead><tbody>
            {analytics.recent_attempts.map((attempt: any) => (
              <tr key={attempt.id}><td>{attempt.user?.name ?? 'Unknown'}</td><td>{attempt.scenario_title_snapshot ?? attempt.scenario?.title ?? 'Deleted scenario'}</td><td>{attempt.is_best_practice ? 'Best practice' : 'Needs review'}</td><td>{new Date(attempt.created_at).toLocaleString()}</td></tr>
            ))}
          </tbody></table></div>
        ) : <p className="muted">No training attempts yet.</p>}
      </section>
    </div>
  )
}
