import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { api, errorMessage } from '../../lib/api'

type SupportReason = { key: string; label: string }
type SupportTrainee = {
  id: number
  name: string
  overall_score: number | null
  weakest_module: string | null
  unsuccessful_attempts: number
  completion_percent: number | null
  last_activity_at: string | null
  reasons: SupportReason[]
  not_started: boolean
}
type SupportResponse = {
  modules: { id: number; title: string }[]
  not_started_count: number
  data: SupportTrainee[]
  total: number
  current_page: number
  last_page: number
}

const RANGES = [
  ['7d', 'Last 7 days'],
  ['30d', 'Last 30 days'],
  ['90d', 'Last 90 days'],
  ['12m', 'Last 12 months'],
  ['all', 'All time'],
]

const REASONS = [
  ['overall_below_threshold', 'Overall score below threshold'],
  ['multiple_modules_below_threshold', 'Below threshold in multiple modules'],
  ['repeated_non_best_practice', 'Repeated non-best-practice answers'],
  ['low_completion', 'Low completion'],
  ['inactive', 'No recent activity'],
]

function percentage(value: number | null): string {
  return value === null ? 'Not enough data yet' : `${value.toFixed(1)}%`
}

function SupportList() {
  const [range, setRange] = useState('30d')
  const [moduleId, setModuleId] = useState('')
  const [reason, setReason] = useState('')
  const [notStarted, setNotStarted] = useState(false)
  const [page, setPage] = useState(1)
  const [data, setData] = useState<SupportResponse | null>(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')

  useEffect(() => {
    let active = true
    api.get<SupportResponse>('/admin/analytics/trainees-needing-support', {
      params: {
        range,
        module_id: moduleId || undefined,
        reason: reason || undefined,
        not_started: notStarted || undefined,
        page,
        per_page: 25,
      },
    }).then(({ data: response }) => {
      if (active) setData(response)
    }).catch((cause: unknown) => {
      if (active) setError(errorMessage(cause))
    }).finally(() => {
      if (active) setLoading(false)
    })
    return () => { active = false }
  }, [range, moduleId, reason, notStarted, page])

  const updateFilters = (update: () => void) => {
    setLoading(true)
    setError('')
    setPage(1)
    update()
  }

  return (
    <section className="analytics-card" aria-labelledby="support-heading">
      <div className="analytics-card-heading">
        <div>
          <span className="analytics-kicker">TRAINEE GUIDANCE</span>
          <h2 id="support-heading">Trainees who may benefit from additional guidance</h2>
        </div>
      </div>
      <div className="admin-analytics-filters">
        <label htmlFor="support-range">Range
          <select className="admin-select" id="support-range" value={range} onChange={(event) => updateFilters(() => setRange(event.target.value))}>
            {RANGES.map(([value, label]) => <option key={value} value={value}>{label}</option>)}
          </select>
        </label>
        <label htmlFor="support-module">Module
          <select className="admin-select" id="support-module" value={moduleId} onChange={(event) => updateFilters(() => setModuleId(event.target.value))}>
            <option value="">All modules</option>
            {data?.modules.map((module) => <option key={module.id} value={module.id}>{module.title}</option>)}
          </select>
        </label>
        <label htmlFor="support-reason">Reason
          <select className="admin-select" id="support-reason" value={reason} onChange={(event) => updateFilters(() => setReason(event.target.value))} disabled={notStarted}>
            <option value="">All reasons</option>
            {REASONS.map(([value, label]) => <option key={value} value={value}>{label}</option>)}
          </select>
        </label>
        <label className="admin-not-started-filter" htmlFor="support-not-started">
          <input id="support-not-started" type="checkbox" checked={notStarted}
            onChange={(event) => updateFilters(() => {
              setNotStarted(event.target.checked)
              if (event.target.checked) setReason('')
            })} />
          Not started yet ({data?.not_started_count ?? '—'})
        </label>
      </div>

      {error && <p className="error" role="alert">{error}</p>}
      {loading && <p className="analytics-empty" role="status">Loading trainee guidance data…</p>}
      {!loading && !error && data && (
        <>
          <p className="muted">{notStarted
            ? `${data.total.toLocaleString()} trainees have not started scenario training.`
            : `${data.total.toLocaleString()} trainees match these filters.`}</p>
          <div className="admin-table-wrap">
            <table className="admin-support-table">
              <thead>
                <tr>
                  <th scope="col">Name</th>
                  <th scope="col">Overall score</th>
                  <th scope="col">Weakest module</th>
                  <th scope="col">Unsuccessful attempts</th>
                  <th scope="col">Completion</th>
                  <th scope="col">Last training activity</th>
                  <th scope="col">Reasons</th>
                  <th scope="col">Profile</th>
                </tr>
              </thead>
              <tbody>
                {data.data.map((trainee) => (
                  <tr key={trainee.id}>
                    <th scope="row">{trainee.name}</th>
                    <td>{percentage(trainee.overall_score)}</td>
                    <td>{trainee.weakest_module ?? 'Not enough data yet'}</td>
                    <td>{trainee.unsuccessful_attempts}</td>
                    <td>{percentage(trainee.completion_percent)}</td>
                    <td>{trainee.last_activity_at ? new Date(trainee.last_activity_at).toLocaleString() : 'No recorded activity'}</td>
                    <td>
                      {trainee.reasons.length
                        ? <ul className="admin-reason-chips">{trainee.reasons.map((item) => <li key={item.key}>{item.label}</li>)}</ul>
                        : <span className="muted">Not started</span>}
                    </td>
                    <td><Link className="analytics-action-link" to={`/admin/users/${trainee.id}/performance`}>View profile</Link></td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          {data.data.length === 0 && <p className="analytics-empty">{notStarted ? 'Everyone has started scenario training.' : 'No trainees match these filters.'}</p>}
          <div className="admin-pagination" aria-label="Trainee guidance pages">
            <button type="button" className="secondary-btn small-btn" disabled={page <= 1} onClick={() => { setLoading(true); setPage(page - 1) }}>Previous</button>
            <span>Page {data.current_page} of {data.last_page}</span>
            <button type="button" className="secondary-btn small-btn" disabled={page >= data.last_page} onClick={() => { setLoading(true); setPage(page + 1) }}>Next</button>
          </div>
        </>
      )}
    </section>
  )
}

export default SupportList
