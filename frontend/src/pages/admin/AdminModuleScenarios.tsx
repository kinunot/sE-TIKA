import { useEffect, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { api, errorMessage } from '../../lib/api'

type ModuleRow = { id: number; slug: string; title: string; is_active: boolean }
type ScenarioRow = {
  id: number
  title: string
  slug: string
  draft: boolean
  level: 'foundation' | 'intermediate' | 'advanced'
  options_count: number
  attempts_count: number
}
type PageResult<T> = { data: T[]; current_page: number; last_page: number }

export default function AdminModuleScenarios() {
  const { moduleId } = useParams()
  const [module, setModule] = useState<ModuleRow | null>(null)
  const [rows, setRows] = useState<ScenarioRow[]>([])
  const [search, setSearch] = useState('')
  const [level, setLevel] = useState('')
  const [status, setStatus] = useState('')
  const [page, setPage] = useState(1)
  const [lastPage, setLastPage] = useState(1)
  const [error, setError] = useState('')

  useEffect(() => {
    let active = true
    const loadModule = async () => {
      try {
        const response = await api.get<ModuleRow[]>('/admin/modules')
        const found = response.data.find((item) => item.id === Number(moduleId))
        if (!found) {
          if (active) setError('Module not found.')
          return
        }
        if (active) setModule(found)
      } catch (loadError) {
        if (active) setError(errorMessage(loadError))
      }
    }
    void loadModule()
    return () => { active = false }
  }, [moduleId])

  useEffect(() => {
    if (!module) return
    let active = true
    const load = async () => {
      setError('')
      try {
        const response = await api.get<PageResult<ScenarioRow>>('/admin/scenarios', {
          params: { search, module: module.slug, level, status, page, per_page: 50 },
        })
        if (!active) return
        setRows(response.data.data ?? [])
        setLastPage(response.data.last_page ?? 1)
      } catch (loadError) {
        if (active) setError(errorMessage(loadError))
      }
    }
    void load()
    return () => { active = false }
  }, [module, search, level, status, page])

  const reload = async () => {
    if (!module) return
    try {
      const response = await api.get<PageResult<ScenarioRow>>('/admin/scenarios', {
        params: { search, module: module.slug, level, status, page, per_page: 50 },
      })
      setRows(response.data.data ?? [])
      setLastPage(response.data.last_page ?? 1)
    } catch (loadError) {
      setError(errorMessage(loadError))
    }
  }

  const toggleDraft = async (row: ScenarioRow) => {
    setError('')
    try {
      await api.patch(`/admin/scenarios/${row.id}`, { draft: !row.draft })
      await reload()
    } catch (saveError) {
      setError(errorMessage(saveError))
    }
  }

  const archiveOrDelete = async (row: ScenarioRow) => {
    const message = row.attempts_count > 0
      ? `Archive "${row.title}"? Existing attempts will be retained.`
      : `Permanently delete "${row.title}"? It has no attempts.`
    if (!confirm(message)) return
    setError('')
    try {
      await api.delete(`/admin/scenarios/${row.id}`)
      await reload()
    } catch (deleteError) {
      setError(errorMessage(deleteError))
    }
  }

  return (
    <div className="admin-page">
      <nav className="admin-breadcrumb" aria-label="Breadcrumb">
        <Link to="/admin/dashboard">Administration</Link>
        <span aria-hidden="true">/</span>
        <Link to="/admin/scenarios">Scenario Management</Link>
        {module && <><span aria-hidden="true">/</span><span aria-current="page">{module.title}</span></>}
      </nav>
      <div className="admin-page-heading">
        <div><span className="admin-eyebrow">Scenario Management</span><h1>{module?.title ?? 'Module scenarios'}</h1></div>
        {module?.is_active && (
          <Link className="btn" to={`/admin/scenarios/new?moduleId=${module.id}`}>Create Scenario</Link>
        )}
      </div>
      {!module?.is_active && module && (
        <p className="admin-warning" role="status">
          This module is archived and hidden from trainees. Restore it before creating or publishing scenarios.
        </p>
      )}
      {error && <p className="error" role="alert">{error}</p>}
      <section className="admin-panel">
        <div className="admin-toolbar admin-filters">
          <label htmlFor="scenario-search">Search
            <input id="scenario-search" placeholder="Title or slug" value={search}
              onChange={(event) => { setPage(1); setSearch(event.target.value) }} />
          </label>
          <label htmlFor="scenario-level-filter">Level
            <select className="admin-select" id="scenario-level-filter" value={level}
              onChange={(event) => { setPage(1); setLevel(event.target.value) }}>
              <option value="">All levels</option>
              <option value="foundation">Foundation</option>
              <option value="intermediate">Intermediate</option>
              <option value="advanced">Advanced</option>
            </select>
          </label>
          <label htmlFor="scenario-status-filter">Status
            <select className="admin-select" id="scenario-status-filter" value={status}
              onChange={(event) => { setPage(1); setStatus(event.target.value) }}>
              <option value="">All statuses</option>
              <option value="published">Published</option>
              <option value="draft">Draft</option>
            </select>
          </label>
        </div>
        <div className="admin-table-wrap">
          <table>
            <thead><tr><th>Scenario</th><th>Level</th><th>Options</th><th>Attempts</th><th>Status</th><th>Actions</th></tr></thead>
            <tbody>
              {rows.map((row) => (
                <tr key={row.id}>
                  <td><strong>{row.title}</strong><br /><span className="muted">{row.slug}</span></td>
                  <td>{row.level}</td><td>{row.options_count}</td><td>{row.attempts_count}</td>
                  <td><span className={`admin-chip ${row.draft ? 'orange' : 'green'}`}>{row.draft ? 'Draft' : 'Published'}</span></td>
                  <td><div className="admin-actions">
                    <Link className="secondary-btn small-btn"
                      to={`/admin/scenarios/${row.id}/edit?moduleId=${module?.id}`}>Edit</Link>
                    <button className="secondary-btn small-btn" type="button" onClick={() => void toggleDraft(row)}>
                      {row.draft ? 'Publish' : 'Move to draft'}
                    </button>
                    <button className="danger-btn small-btn" type="button" onClick={() => void archiveOrDelete(row)}>
                      {row.attempts_count > 0 ? 'Archive' : 'Delete'}
                    </button>
                  </div></td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
        {!rows.length && <p className="muted admin-empty">No scenarios found.</p>}
        <div className="admin-pagination" aria-label="Scenario pages">
          <button type="button" className="secondary-btn small-btn" disabled={page <= 1}
            onClick={() => setPage(page - 1)}>Previous</button>
          <span>Page {page} of {lastPage}</span>
          <button type="button" className="secondary-btn small-btn" disabled={page >= lastPage}
            onClick={() => setPage(page + 1)}>Next</button>
        </div>
      </section>
    </div>
  )
}
