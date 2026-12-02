import { useEffect, useState } from 'react'
import { api, errorMessage } from '../../lib/api'

type AuditEntry = {
  id: number
  user_id: number | null
  action: string
  entity_type: string | null
  entity_id: number | null
  changes: Record<string, unknown> | null
  ip: string | null
  user_agent: string | null
  created_at: string
}
type AuditPage = {
  data: AuditEntry[]
  current_page: number
  last_page: number
}

export default function AdminAuditLog() {
  const [rows, setRows] = useState<AuditEntry[]>([])
  const [from, setFrom] = useState('')
  const [to, setTo] = useState('')
  const [actor, setActor] = useState('')
  const [action, setAction] = useState('')
  const [entity, setEntity] = useState('')
  const [page, setPage] = useState(1)
  const [lastPage, setLastPage] = useState(1)
  const [error, setError] = useState('')

  useEffect(() => {
    const load = async () => {
      setError('')
      try {
        const response = await api.get<AuditPage>('/admin/audit-logs', {
          params: { from: from || undefined, to: to || undefined, actor: actor || undefined,
            action: action || undefined, entity: entity || undefined, page, per_page: 25 },
        })
        setRows(response.data.data)
        setLastPage(response.data.last_page)
      } catch (loadError) {
        setError(errorMessage(loadError))
      }
    }
    void load()
  }, [from, to, actor, action, entity, page])

  const resetPage = (setValue: (value: string) => void) => (value: string) => {
    setPage(1)
    setValue(value)
  }

  return (
    <div className="admin-page">
      <div className="admin-page-heading">
        <div><span className="admin-eyebrow">Administration</span><h1>Audit Log</h1></div>
      </div>
      <p className="muted">Read-only record of administrator changes and existing authentication events.</p>
      {error && <p className="error" role="alert">{error}</p>}
      <section className="admin-panel">
        <div className="admin-toolbar admin-filters">
          <label htmlFor="audit-from">From<input id="audit-from" type="date" value={from} onChange={(event) => resetPage(setFrom)(event.target.value)} /></label>
          <label htmlFor="audit-to">To<input id="audit-to" type="date" value={to} onChange={(event) => resetPage(setTo)(event.target.value)} /></label>
          <label htmlFor="audit-actor">Actor ID<input id="audit-actor" type="number" min={1} value={actor} onChange={(event) => resetPage(setActor)(event.target.value)} /></label>
          <label htmlFor="audit-action">Action contains<input id="audit-action" value={action} onChange={(event) => resetPage(setAction)(event.target.value)} /></label>
          <label htmlFor="audit-entity">Entity type<input id="audit-entity" value={entity} onChange={(event) => resetPage(setEntity)(event.target.value)} /></label>
        </div>
        <div className="admin-table-wrap">
          <table>
            <thead><tr><th>When</th><th>Actor ID</th><th>Action</th><th>Entity</th><th>Changes</th><th>IP</th><th>User agent</th></tr></thead>
            <tbody>
              {rows.map((row) => (
                <tr key={row.id}>
                  <td>{new Date(row.created_at).toLocaleString()}</td>
                  <td>{row.user_id ?? '—'}</td><td>{row.action}</td>
                  <td>{row.entity_type ? `${row.entity_type} #${row.entity_id ?? '—'}` : '—'}</td>
                  <td>{row.changes && Object.keys(row.changes).length > 0
                    ? <details><summary>View changes</summary><pre className="admin-audit-changes">{JSON.stringify(row.changes, null, 2)}</pre></details>
                    : '—'}</td>
                  <td>{row.ip ?? '—'}</td><td className="admin-audit-agent">{row.user_agent ?? '—'}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
        {!rows.length && <p className="muted admin-empty">No audit entries match these filters.</p>}
        <div className="admin-pagination" aria-label="Audit log pages">
          <button type="button" className="secondary-btn small-btn" disabled={page <= 1} onClick={() => setPage(page - 1)}>Previous</button>
          <span>Page {page} of {lastPage}</span>
          <button type="button" className="secondary-btn small-btn" disabled={page >= lastPage} onClick={() => setPage(page + 1)}>Next</button>
        </div>
      </section>
    </div>
  )
}
