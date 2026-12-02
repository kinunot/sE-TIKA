import { useEffect, useState } from 'react'
import { api } from '../../lib/api'

export default function AdminRecords() {
  const [rows, setRows] = useState<any[]>([])
  const [search, setSearch] = useState('')
  useEffect(() => { api.get('/admin/records', { params:{ search } }).then((r) => setRows(r.data.data ?? r.data)) }, [search])
  return <div className="admin-page">
    <div className="admin-page-heading"><div><span className="admin-eyebrow">Administration</span><h1>Training Records</h1></div></div>
    <section className="admin-panel">
      <div className="admin-toolbar"><input placeholder="Search by trainee..." value={search} onChange={(e) => setSearch(e.target.value)} /></div>
      <div className="admin-table-wrap"><table><thead><tr><th>Trainee</th><th>Scenario</th><th>Domain</th><th>Choice</th><th>Outcome</th><th>Result</th><th>Date</th></tr></thead><tbody>
        {rows.map((row) => <tr key={row.id}><td>{row.user?.name}</td><td>{row.scenario_title_snapshot ?? row.scenario?.title}</td><td>{row.scenario?.module?.title ?? '—'}</td><td>{row.option_label_snapshot ?? row.scenario_option?.label ?? '—'}</td><td>{row.outcome_snapshot ?? row.scenario_option?.outcome_text ?? '—'}</td><td>{row.is_best_practice ? 'Best practice':'Needs review'}</td><td>{new Date(row.created_at).toLocaleString()}</td></tr>)}
      </tbody></table></div>
      {!rows.length && <p className="muted admin-empty">No training records found.</p>}
    </section>
  </div>
}
