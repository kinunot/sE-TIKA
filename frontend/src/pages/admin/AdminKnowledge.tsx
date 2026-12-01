import { useEffect, useState } from 'react'
import { api } from '../../lib/api'

type Question = { id:number; question:string; is_active:boolean; module?:{title:string}; options?:{label:string}[] }
export default function AdminKnowledge() {
  const [rows, setRows] = useState<Question[]>([])
  const [search, setSearch] = useState('')
  const load = () => api.get('/admin/knowledge', { params:{ search } }).then((r) => setRows(r.data.data ?? r.data))
  useEffect(() => { load() }, [search])
  const toggle = async (row: Question) => { await api.patch(`/admin/knowledge/${row.id}`, { is_active: !row.is_active }); load() }
  const remove = async (row: Question) => { if (!confirm('Delete this knowledge question?')) return; await api.delete(`/admin/knowledge/${row.id}`); load() }
  return <div className="admin-page">
    <div className="admin-page-heading"><div><span className="admin-eyebrow">Administration</span><h1>Knowledge Check Management</h1></div></div>
    <section className="admin-panel">
      <div className="admin-toolbar"><input placeholder="Search questions..." value={search} onChange={(e) => setSearch(e.target.value)} /></div>
      <div className="admin-table-wrap"><table><thead><tr><th>Question</th><th>Domain</th><th>Status</th><th>Actions</th></tr></thead><tbody>
        {rows.map((row) => <tr key={row.id}><td>{row.question}</td><td>{row.module?.title ?? 'General'}</td><td><span className={`admin-chip ${row.is_active?'green':'orange'}`}>{row.is_active?'Active':'Inactive'}</span></td><td><div className="admin-actions"><button className="secondary-btn small-btn" type="button" onClick={() => toggle(row)}>{row.is_active?'Deactivate':'Activate'}</button><button className="danger-btn small-btn" type="button" onClick={() => remove(row)}>Delete</button></div></td></tr>)}
      </tbody></table></div>
      {!rows.length && <p className="muted admin-empty">No knowledge questions found.</p>}
    </section>
  </div>
}
