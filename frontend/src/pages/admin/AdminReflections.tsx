import { useEffect, useState } from 'react'
import { api } from '../../lib/api'

export default function AdminReflections() {
  const [rows, setRows] = useState<any[]>([])
  const [filter, setFilter] = useState('')
  const load = () => api.get('/admin/reflections', { params:{ reviewed: filter } }).then((r) => setRows(r.data.data ?? r.data))
  useEffect(() => { load() }, [filter])
  const review = async (row:any) => {
    const notes = prompt('Administrative review notes (optional):', row.review_notes ?? '') ?? ''
    await api.patch(`/admin/reflections/${row.id}`, { reviewed:true, review_notes:notes })
    load()
  }
  return <div className="admin-page">
    <div className="admin-page-heading"><div><span className="admin-eyebrow">Administration</span><h1>Reflection Management</h1></div></div>
    <section className="admin-panel">
      <div className="admin-toolbar"><select className="admin-select" value={filter} onChange={(e) => setFilter(e.target.value)}><option value="">All reflections</option><option value="pending">Pending review</option><option value="reviewed">Reviewed</option></select></div>
      {rows.map((row) => <article className="admin-reflection" key={row.id}><div><strong>{row.user?.name}</strong><span>{new Date(row.created_at).toLocaleString()}</span></div><p>{row.body}</p>{row.review_notes && <p className="muted">Review notes: {row.review_notes}</p>}<button className="secondary-btn small-btn" type="button" onClick={() => review(row)}>{row.reviewed?'Update review':'Mark reviewed'}</button></article>)}
      {!rows.length && <p className="muted admin-empty">No reflections found.</p>}
    </section>
  </div>
}
