import { useState } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { api } from '../lib/api'
import type { ModuleInfo, ScenarioListItem } from '../lib/types'

export default function Training() {
  const [params, setParams] = useSearchParams()
  const [filter, setFilter] = useState('')

  const modules = useQuery({
    queryKey: ['modules'],
    queryFn: async () => (await api.get<ModuleInfo[]>('/modules')).data,
  })

  const current = params.get('module') ?? modules.data?.[0]?.slug

  const scenarios = useQuery({
    queryKey: ['module-scenarios', current],
    enabled: !!current,
    queryFn: async () => (await api.get<ScenarioListItem[]>(`/modules/${current}/scenarios`)).data,
  })

  if (modules.isLoading) return <p className="muted">Loading...</p>
  if (modules.isError || !modules.data) return <p className="error">Could not load the modules.</p>

  const active = modules.data.find((m) => m.slug === current)
  const q = filter.trim().toLowerCase()
  const list = (scenarios.data ?? []).filter(
    (s) => !q || s.title.toLowerCase().includes(q) || s.summary.toLowerCase().includes(q),
  )

  return (
    <>
      <h1>Scenario Training</h1>
      <p className="muted">Choose a module, then a scenario. Scenarios can be repeated.</p>

      <div className="tabs" role="tablist">
        {modules.data.map((m) => (
          <button
            key={m.slug}
            role="tab"
            aria-selected={m.slug === current}
            className={`tab ${m.slug === current ? 'on' : ''}`}
            onClick={() => { setParams({ module: m.slug }); setFilter('') }}
          >
            {m.title} <small>{m.completed}/{m.total}</small>
          </button>
        ))}
      </div>

      {active && <p className="muted">{active.description}</p>}

      <input
        className="search"
        type="search"
        placeholder="Filter scenarios in this module"
        value={filter}
        onChange={(e) => setFilter(e.target.value)}
        aria-label="Filter scenarios"
      />

      {scenarios.isLoading && <p className="muted">Loading scenarios...</p>}
      {scenarios.isError && <p className="error">Could not load the scenarios.</p>}
      {scenarios.data && scenarios.data.length === 0 && (
        <p className="panel muted">Scenarios for this module have not been added yet.</p>
      )}
      {scenarios.data && scenarios.data.length > 0 && list.length === 0 && (
        <p className="muted">No scenarios match your filter.</p>
      )}

      <div className="scenario-list">
        {list.map((s) => (
          <Link key={s.slug} to={`/training/${s.slug}`} className="scenario-row">
            <span className="num">{s.number}</span>
            <span className="grow">
              <strong>{s.title}</strong>
              <span className="muted">{s.summary}</span>
            </span>
            <span className="badge">{s.level}</span>
            {s.attempted && <span className="badge done">Completed</span>}
          </Link>
        ))}
      </div>
    </>
  )
}
