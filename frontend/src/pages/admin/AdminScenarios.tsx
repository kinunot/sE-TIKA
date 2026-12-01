import { useEffect, useState } from 'react'
import { api } from '../../lib/api'

type Scenario = { id:number; title:string; slug:string; draft:boolean; level:string; module?:{title:string}; options_count?:number }

export default function AdminScenarios() {
  const [rows, setRows] = useState<Scenario[]>([])
  const [search, setSearch] = useState('')
  const [status, setStatus] = useState('')
  const load = () => api.get('/admin/scenarios', { params:{ search, status } }).then((r) => setRows(r.data.data ?? r.data))
  useEffect(() => { load() }, [search, status])
  const toggle = async (row: Scenario) => { await api.patch(`/admin/scenarios/${row.id}`, { draft: !row.draft }); load() }
  const remove = async (row: Scenario) => { if (!confirm(`Delete or deactivate "${row.title}"?`)) return; await api.delete(`/admin/scenarios/${row.id}`); load() }

  return <div className="admin-page">
    <div className="admin-page-heading"><div><span className="admin-eyebrow">Administration</span><h1>Scenario Management</h1></div></div>
    <section className="admin-panel">
      <div className="admin-toolbar"><input placeholder="Search scenarios..." value={search} onChange={(e) => setSearch(e.target.value)} /><select value={status} onChange={(e) => setStatus(e.target.value)}><option value="">All statuses</option><option value="published">Published</option><option value="draft">Draft</option></select></div>
      <div className="admin-table-wrap"><table><thead><tr><th>Scenario</th><th>Domain</th><th>Level</th><th>Status</th><th>Actions</th></tr></thead><tbody>
        {rows.map((row) => <tr key={row.id}><td>{row.title}</td><td>{row.module?.title ?? '—'}</td><td>{row.level}</td><td><span className={`admin-chip ${row.draft ? 'orange':'green'}`}>{row.draft ? 'Draft':'Published'}</span></td><td><div className="admin-actions"><button className="secondary-btn small-btn" type="button" onClick={() => toggle(row)}>{row.draft ? 'Publish':'Move to draft'}</button><button className="danger-btn small-btn" type="button" onClick={() => remove(row)}>Delete</button></div></td></tr>)}
      </tbody></table></div>
      {!rows.length && <p className="muted admin-empty">No scenarios found.</p>}
    </section>
  </div>
}
