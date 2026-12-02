import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { api, errorMessage } from '../../lib/api'

type ModuleOption = { id: number; slug: string; title: string }
type ScenarioRow = {
  id: number
  title: string
  slug: string
  draft: boolean
  level: 'foundation' | 'intermediate' | 'advanced'
  module?: { slug: string; title: string }
  options_count: number
  attempts_count: number
}
type PageResult<T> = {
  data: T[]
  current_page: number
  last_page: number
}

export default function AdminScenarios() {
  const [rows, setRows] = useState<ScenarioRow[]>([])
  const [modules, setModules] = useState<ModuleOption[]>([])
  const [search, setSearch] = useState('')
  const [module, setModule] = useState('')
  const [level, setLevel] = useState('')
  const [status, setStatus] = useState('')
  const [page, setPage] = useState(1)
  const [lastPage, setLastPage] = useState(1)
  const [error, setError] = useState('')

  const load = async () => {
    setError('')
    try {
      const [scenarioResponse, moduleResponse] = await Promise.all([
        api.get<PageResult<ScenarioRow>>('/admin/scenarios', {
          params: { search, module, level, status, page, per_page: 50 },
        }),
        api.get<ModuleOption[]>('/admin/modules'),
      ])
      setRows(scenarioResponse.data.data ?? [])
      setLastPage(scenarioResponse.data.last_page ?? 1)
      setModules(moduleResponse.data)
    } catch (loadError) {
      setError(errorMessage(loadError))
    }
  }

  useEffect(() => { void load() }, [search, module, level, status, page])

  const toggle = async (row: ScenarioRow) => {
    setError('')
    try {
      await api.patch(`/admin/scenarios/${row.id}`, { draft: !row.draft })
      await load()
    } catch (saveError) {
      setError(errorMessage(saveError))
    }
  }

  const removeOrArchive = async (row: ScenarioRow) => {
    const message = row.attempts_count > 0
      ? `Archive "${row.title}"? Existing attempts will be retained.`
      : `Permanently delete "${row.title}"? It has no attempts.`
    if (!confirm(message)) return
    setError('')
    try {
      await api.delete(`/admin/scenarios/${row.id}`)
      await load()
    } catch (deleteError) {
      setError(errorMessage(deleteError))
    }
  }

  return (
    <div className="admin-page">
      <div className="admin-page-heading">
        <div><span className="admin-eyebrow">Administration</span><h1>Scenario Management</h1></div>
        <Link className="btn" to="/admin/scenarios/new">Create scenario</Link>
      </div>
      {error && <p className="error" role="alert">{error}</p>}
      <section className="admin-panel">
        <div className="admin-toolbar admin-filters">
          <label htmlFor="scenario-search">Search
            <input id="scenario-search" placeholder="Title or slug" value={search}
              onChange={(event) => { setPage(1); setSearch(event.target.value) }} />
          </label>
          <label htmlFor="scenario-module-filter">Module
            <select id="scenario-module-filter" value={module} onChange={(event) => { setPage(1); setModule(event.target.value) }}>
              <option value="">All modules</option>
              {modules.map((item) => <option key={item.id} value={item.slug}>{item.title}</option>)}
            </select>
          </label>
          <label htmlFor="scenario-level-filter">Level
            <select id="scenario-level-filter" value={level} onChange={(event) => { setPage(1); setLevel(event.target.value) }}>
              <option value="">All levels</option>
              <option value="foundation">Foundation</option>
              <option value="intermediate">Intermediate</option>
              <option value="advanced">Advanced</option>
            </select>
          </label>
          <label htmlFor="scenario-status-filter">Status
            <select id="scenario-status-filter" value={status} onChange={(event) => { setPage(1); setStatus(event.target.value) }}>
              <option value="">All statuses</option>
              <option value="published">Published</option>
              <option value="draft">Draft</option>
            </select>
          </label>
        </div>
        <div className="admin-table-wrap">
          <table>
            <thead><tr><th>Scenario</th><th>Module</th><th>Level</th><th>Options</th><th>Attempts</th><th>Status</th><th>Actions</th></tr></thead>
            <tbody>
              {rows.map((row) => (
                <tr key={row.id}>
                  <td><strong>{row.title}</strong><br /><span className="muted">{row.slug}</span></td>
                  <td>{row.module?.title ?? '—'}</td><td>{row.level}</td><td>{row.options_count}</td><td>{row.attempts_count}</td>
                  <td><span className={`admin-chip ${row.draft ? 'orange' : 'green'}`}>{row.draft ? 'Draft' : 'Published'}</span></td>
                  <td><div className="admin-actions">
                    <Link className="secondary-btn small-btn" to={`/admin/scenarios/${row.id}/edit`}>Edit</Link>
                    <button className="secondary-btn small-btn" type="button" onClick={() => void toggle(row)}>
                      {row.draft ? 'Publish' : 'Move to draft'}
                    </button>
                    <button className="danger-btn small-btn" type="button" onClick={() => void removeOrArchive(row)}>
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
          <button type="button" className="secondary-btn small-btn" disabled={page <= 1} onClick={() => setPage(page - 1)}>Previous</button>
          <span>Page {page} of {lastPage}</span>
          <button type="button" className="secondary-btn small-btn" disabled={page >= lastPage} onClick={() => setPage(page + 1)}>Next</button>
        </div>
      </section>
    </div>
  )
}
