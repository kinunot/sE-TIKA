import { useEffect, useMemo, useState, type FormEvent } from 'react'
import { Link } from 'react-router-dom'
import { api, errorMessage } from '../../lib/api'
import Modal from '../../components/Modal'

type ModuleRow = {
  id: number
  slug: string
  title: string
  description: string
  sort: number
  is_active: boolean
  scenarios_count: number
  drafts_count: number
}

type ModuleDraft = { title: string; description: string; slug: string; sort: number }
const emptyDraft = (): ModuleDraft => ({ title: '', description: '', slug: '', sort: 0 })

export default function AdminScenarios() {
  const [modules, setModules] = useState<ModuleRow[]>([])
  const [draft, setDraft] = useState<ModuleDraft>(emptyDraft())
  const [editingId, setEditingId] = useState<number | null>(null)
  const [formOpen, setFormOpen] = useState(false)
  const [showArchived, setShowArchived] = useState(false)
  const [error, setError] = useState('')
  const [message, setMessage] = useState('')
  const [saving, setSaving] = useState(false)
  const [dirty, setDirty] = useState(false)

  const load = async () => {
    try {
      const response = await api.get<ModuleRow[]>('/admin/modules')
      setError('')
      setModules(response.data)
    } catch (loadError) {
      setError(errorMessage(loadError))
    }
  }

  useEffect(() => {
    let active = true
    api.get<ModuleRow[]>('/admin/modules')
      .then((response) => {
        if (active) setModules(response.data)
      })
      .catch((loadError: unknown) => {
        if (active) setError(errorMessage(loadError))
      })
    return () => { active = false }
  }, [])

  const visibleModules = useMemo(
    () => modules.filter((module) => showArchived || module.is_active),
    [modules, showArchived],
  )

  const startCreate = () => {
    setEditingId(null)
    setDraft({ ...emptyDraft(), sort: modules.length + 1 })
    setFormOpen(true)
    setDirty(false)
    setError('')
  }

  const startEdit = (module: ModuleRow) => {
    setEditingId(module.id)
    setDraft({
      title: module.title,
      description: module.description,
      slug: module.slug,
      sort: module.sort,
    })
    setFormOpen(true)
    setDirty(false)
    setError('')
  }

  const closeForm = () => {
    setFormOpen(false)
    setEditingId(null)
    setDraft(emptyDraft())
    setDirty(false)
    setError('')
  }

  const save = async (event: FormEvent) => {
    event.preventDefault()
    if (saving) return
    setError('')
    setMessage('')
    setSaving(true)
    const wasEditing = editingId !== null
    const payload = {
      title: draft.title,
      description: draft.description,
      slug: draft.slug || undefined,
      sort: draft.sort,
    }
    try {
      if (!wasEditing) await api.post('/admin/modules', payload)
      else await api.patch(`/admin/modules/${editingId}`, payload)
      closeForm()
      setMessage(wasEditing ? 'Module updated.' : 'Module created.')
      await load()
    } catch (saveError) {
      setError(errorMessage(saveError))
    } finally { setSaving(false) }
  }

  const toggleActive = async (module: ModuleRow) => {
    setError('')
    setMessage('')
    try {
      await api.patch(`/admin/modules/${module.id}`, { is_active: !module.is_active })
      setMessage(module.is_active ? 'Module archived. Its content and records were kept.' : 'Module restored.')
      await load()
    } catch (saveError) {
      setError(errorMessage(saveError))
    }
  }

  const totalScenarios = visibleModules.reduce((total, module) => total + module.scenarios_count, 0)

  return (
    <div className="admin-page">
      <div className="admin-page-heading">
        <div><span className="admin-eyebrow">Administration</span><h1>Scenario Management</h1></div>
        <button className="primary-btn small-btn" type="button" onClick={startCreate}>Add New Module</button>
      </div>
      {message && <p className="admin-notice" role="status">{message}</p>}
      {error && !formOpen && <p className="error" role="alert">{error}</p>}

      <div className="admin-module-toolbar">
        <label className="admin-checkbox-label">
          <input type="checkbox" checked={showArchived} onChange={(event) => setShowArchived(event.target.checked)} />
          Show archived
        </label>
      </div>

      {formOpen && <Modal
        title={editingId === null ? 'Add New Module' : 'Edit Module'}
        onClose={closeForm}
        dirty={dirty}
        footer={<>
          <button type="button" className="secondary-btn" onClick={closeForm}>Cancel</button>
          <button type="submit" form="module-form" disabled={saving || !draft.title.trim() || !draft.description.trim()}>
            {saving ? 'Saving...' : 'Save module'}
          </button>
        </>}
      >
        <form id="module-form" className="admin-form admin-modal-form" onSubmit={(event) => void save(event)}>
          {error && <p className="error" role="alert">{error}</p>}
          <div className="admin-form-grid">
            <label htmlFor="module-title">Title
              <input id="module-title" value={draft.title} maxLength={255} required
                onChange={(event) => { setDraft({ ...draft, title: event.target.value }); setDirty(true) }} />
            </label>
            <label htmlFor="module-slug">Slug
              <input id="module-slug" value={draft.slug} pattern="[a-z0-9]+(?:-[a-z0-9]+)*"
                placeholder="Generated from title for new modules"
                onChange={(event) => { setDraft({ ...draft, slug: event.target.value }); setDirty(true) }} />
            </label>
            <label htmlFor="module-sort">Order
              <input id="module-sort" type="number" min={0} step={1} required value={draft.sort}
                onChange={(event) => { setDraft({ ...draft, sort: Number(event.target.value) }); setDirty(true) }} />
            </label>
          </div>
          <label htmlFor="module-description">Description
            <textarea id="module-description" required value={draft.description}
              onChange={(event) => { setDraft({ ...draft, description: event.target.value }); setDirty(true) }} />
          </label>
        </form>
      </Modal>}

      <section className="admin-module-grid" aria-label="Training modules">
        {visibleModules.map((module) => (
          <article className="admin-module-card" key={module.id}>
            <div className="admin-module-card-heading">
              <div>
                <span className={`admin-chip ${module.is_active ? 'green' : 'orange'}`}>
                  {module.is_active ? 'Active' : 'Archived'}
                </span>
                <h2>{module.title}</h2>
              </div>
              <details className="admin-module-menu">
                <summary aria-label={`Actions for ${module.title}`} title={`Actions for ${module.title}`}>•••</summary>
                <div className="admin-module-menu-items">
                  <button type="button" onClick={() => startEdit(module)}>Edit / reorder</button>
                  <button type="button" onClick={() => void toggleActive(module)}>
                    {module.is_active ? 'Archive module' : 'Restore module'}
                  </button>
                </div>
              </details>
            </div>
            <dl className="admin-module-counts">
              <div><dt>Scenarios</dt><dd>{module.scenarios_count}</dd></div>
              <div><dt>Drafts</dt><dd>{module.drafts_count}</dd></div>
            </dl>
            <Link className="btn secondary admin-module-manage"
              to={`/admin/scenarios/modules/${module.id}`}>
              Manage Questions
            </Link>
          </article>
        ))}
        {!showArchived && modules.some((module) => !module.is_active) && (
          <p className="sr-only" role="status">Archived modules are hidden. Enable Show archived to view them.</p>
        )}
        {showArchived && visibleModules.length === 0 && (
          <p className="muted admin-empty">No modules found.</p>
        )}
        <button className="admin-module-add" type="button" onClick={startCreate}>
          <span aria-hidden="true">+</span>
          <strong>Add New Module</strong>
        </button>
      </section>

      <footer className="admin-module-totals" aria-label="Module and scenario totals">
        <span>Totals</span>
        <strong>{visibleModules.length} modules</strong>
        <strong>{totalScenarios} scenarios</strong>
      </footer>
    </div>
  )
}
