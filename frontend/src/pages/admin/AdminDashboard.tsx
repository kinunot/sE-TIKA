import { useEffect, useState } from 'react'
import { api } from '../../lib/api'
import Icon from '../../components/Icon'

type Summary = {
  trainees: number; active_trainees: number; scenarios: number; attempts: number
  average_performance: number; knowledge: { completed: number; average_percent: number }
  pending_reflections: number; achievements_earned: number; certificates_earned: number
  modules: { title: string; scenarios: number; attempts: number; participants: number }[]
}

export default function AdminDashboard() {
  const [data, setData] = useState<Summary | null>(null)
  const [analytics, setAnalytics] = useState<any>(null)
  const [dateRange, setDateRange] = useState('30d')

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
      <div className="admin-dashboard-heading">
        <div>
          <span className="admin-eyebrow">ADMINISTRATOR</span>
          <h1>Dashboard</h1>
          <p className="admin-dashboard-subtitle">Comprehensive analytics and insights for the E-TIKA Police Training System.</p>
        </div>
        <label className="admin-date-range" htmlFor="dashboard-date-range">
          <Icon name="calendar" size={18} />
          <span className="sr-only">Dashboard date range</span>
          <select id="dashboard-date-range" value={dateRange} onChange={(event) => setDateRange(event.target.value)}>
            <option value="7d">Last 7 days</option>
            <option value="30d">Last 30 days</option>
            <option value="90d">Last 90 days</option>
            <option value="12m">Last 12 months</option>
            <option value="all">All time</option>
          </select>
        </label>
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
    </div>
  )
}
