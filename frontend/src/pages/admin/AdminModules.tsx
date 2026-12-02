import { useEffect, useState } from 'react'
import { api, errorMessage } from '../../lib/api'

type ModuleRow = {
  id: number
  slug: string
  title: string
  description: string
  sort: number
  is_active: boolean
  scenarios_count: number
  knowledge_questions_count: number
}

type ModuleDraft = { title: string; description: string; slug: string; sort: number }

const emptyDraft = (): ModuleDraft => ({ title: '', description: '', slug: '', sort: 0 })

export default function AdminModules() {
  const [rows, setRows] = useState<ModuleRow[]>([])
  const [draft, setDraft] = useState<ModuleDraft>(emptyDraft())
  const [editingId, setEditingId] = useState<number | null>(null)
  const [formOpen, setFormOpen] = useState(false)
  const [error, setError] = useState('')
  const [message, setMessage] = useState('')

  const load = async () => {
    try {
      const response = await api.get<ModuleRow[]>('/admin/modules')
      setRows(response.data)
    } catch (loadError) {
      setError(errorMessage(loadError))
    }
  }

  useEffect(() => { void load() }, [])

  const startCreate = () => {
    setEditingId(null)
    setDraft({ ...emptyDraft(), sort: rows.length + 1 })
    setFormOpen(true)
    setError('')
  }

  const startEdit = (row: ModuleRow) => {
    setEditingId(row.id)
    setDraft({ title: row.title, description: row.description, slug: row.slug, sort: row.sort })
    setFormOpen(true)
    setError('')
  }

  const save = async (event: React.FormEvent) => {
    event.preventDefault()
    setError('')
    setMessage('')
    const payload = {
      title: draft.title,
      description: draft.description,
      slug: draft.slug || undefined,
      sort: draft.sort,
    }
    try {
      if (editingId === null) await api.post('/admin/modules', payload)
      else await api.patch(`/admin/modules/${editingId}`, payload)
      setFormOpen(false)
      setMessage(editingId === null ? 'Module created.' : 'Module updated.')
      await load()
    } catch (saveError) {
      setError(errorMessage(saveError))
    }
  }

  const setActive = async (row: ModuleRow) => {
    setError('')
    setMessage('')
    try {
      await api.patch(`/admin/modules/${row.id}`, { is_active: !row.is_active })
      setMessage(row.is_active ? 'Module archived. Its content and records were kept.' : 'Module restored.')
      await load()
    } catch (saveError) {
      setError(errorMessage(saveError))
    }
  }

  return (
    <div className="admin-page">
      <div className="admin-page-heading">
        <div><span className="admin-eyebrow">Administration</span><h1>Module Management</h1></div>
        <button type="button" onClick={startCreate}>Add module</button>
      </div>
      {message && <p className="admin-notice" role="status">{message}</p>}
      {error && <p className="error" role="alert">{error}</p>}

      {formOpen && (
        <form className="admin-panel admin-form" onSubmit={save}>
          <h2>{editingId === null ? 'New module' : 'Edit module'}</h2>
          <div className="admin-form-grid">
            <label htmlFor="module-title">Title
              <input id="module-title" value={draft.title} maxLength={255} required
                onChange={(event) => setDraft({ ...draft, title: event.target.value })} />
            </label>
            <label htmlFor="module-slug">Slug
              <input id="module-slug" value={draft.slug} pattern="[a-z0-9]+(?:-[a-z0-9]+)*"
                placeholder="Generated from title for new modules"
                onChange={(event) => setDraft({ ...draft, slug: event.target.value })} />
            </label>
            <label htmlFor="module-sort">Order
              <input id="module-sort" type="number" min={0} step={1} required value={draft.sort}
                onChange={(event) => setDraft({ ...draft, sort: Number(event.target.value) })} />
            </label>
          </div>
          <label htmlFor="module-description">Description
            <textarea id="module-description" required value={draft.description}
              onChange={(event) => setDraft({ ...draft, description: event.target.value })} />
          </label>
          <div className="admin-actions">
            <button type="submit" disabled={!draft.title.trim() || !draft.description.trim()}>Save module</button>
            <button type="button" className="secondary-btn" onClick={() => setFormOpen(false)}>Cancel</button>
          </div>
        </form>
      )}

      <section className="admin-panel">
        <div className="admin-table-wrap">
          <table>
            <thead><tr><th>Order</th><th>Module</th><th>Scenarios</th><th>Knowledge checks</th><th>Status</th><th>Actions</th></tr></thead>
            <tbody>
              {rows.map((row) => (
                <tr key={row.id}>
                  <td>{row.sort}</td><td><strong>{row.title}</strong><br /><span className="muted">{row.slug}</span></td>
                  <td>{row.scenarios_count}</td><td>{row.knowledge_questions_count}</td>
                  <td><span className={`admin-chip ${row.is_active ? 'green' : 'orange'}`}>{row.is_active ? 'Active' : 'Archived'}</span></td>
                  <td><div className="admin-actions">
                    <button className="secondary-btn small-btn" type="button" onClick={() => startEdit(row)}>Edit</button>
                    <button className="secondary-btn small-btn" type="button" onClick={() => void setActive(row)}>
                      {row.is_active ? 'Archive' : 'Restore'}
                    </button>
                  </div></td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
        {!rows.length && <p className="muted admin-empty">No modules found.</p>}
      </section>
    </div>
  )
}
