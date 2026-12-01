import { useEffect, useState } from 'react'
import { api } from '../../lib/api'

export default function AdminReports() {
  const [data, setData] = useState<any>(null)
  const [from, setFrom] = useState('')
  const [to, setTo] = useState('')
  useEffect(() => { api.get('/admin/analytics', { params:{ from, to } }).then((r) => setData(r.data)) }, [from,to])
  return <div className="admin-page">
    <div className="admin-page-heading"><div><span className="admin-eyebrow">Administration</span><h1>Reports & Analytics</h1></div></div>
    <section className="admin-panel"><div className="admin-toolbar"><label>From<input type="date" value={from} onChange={(e)=>setFrom(e.target.value)} /></label><label>To<input type="date" value={to} onChange={(e)=>setTo(e.target.value)} /></label></div>
      {data ? <div className="admin-stats">
        <article className="admin-stat"><span>Training Attempts</span><strong>{data.attempt_completion.attempts}</strong></article>
        <article className="admin-stat"><span>Best-Practice Decisions</span><strong>{data.attempt_completion.best_practice}</strong></article>
        <article className="admin-stat"><span>Completed Knowledge Checks</span><strong>{data.knowledge.completed}</strong></article>
        <article className="admin-stat"><span>Knowledge Average</span><strong>{data.knowledge.average_percent}%</strong></article>
      </div>:<p className="muted">Loading report data...</p>}
    </section>
  </div>
}
