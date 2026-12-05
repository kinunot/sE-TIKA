import { useEffect, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { api, errorMessage } from '../../lib/api'

type ModulePerformance = {
  id: number
  title: string
  score: number | null
  answers: number
  enough_data: boolean
  cohort_score: number | null
  cohort_trainees: number
  published_scenarios: number
  completed_scenarios: number
  remaining_scenarios: number
}

type Profile = {
  range: string
  generated_at: string
  trainee: { id: number; name: string }
  overall_score: number | null
  answers_in_range: number
  cohort_average: number | null
  cohort_trainees: number
  total_attempts: number
  strongest_module: string | null
  weakest_module: string | null
  modules: ModulePerformance[]
  knowledge_checks: { completed: number; passed: number; average_percent: number | null }
  achievements_earned: number
  certificates_earned: number
}

const RANGES = [
  ['7d', 'Last 7 days'],
  ['30d', 'Last 30 days'],
  ['90d', 'Last 90 days'],
  ['12m', 'Last 12 months'],
  ['all', 'All time'],
]

function percentage(value: number | null): string {
  return value === null ? 'Not enough data yet' : `${value.toFixed(1)}%`
}

export default function AdminTraineePerformance() {
  const { id } = useParams()
  const [range, setRange] = useState('30d')
  const [result, setResult] = useState<{ key: string; profile: Profile } | null>(null)
  const [requestState, setRequestState] = useState<{ key: string; error: string } | null>(null)
  const [reload, setReload] = useState(0)
  const requestKey = `${id ?? ''}:${range}:${reload}`
  const loading = requestState?.key !== requestKey
  const error = requestState?.key === requestKey ? requestState.error : ''
  const profile = result?.key === requestKey ? result.profile : null

  useEffect(() => {
    if (!id) return
    let active = true
    api.get<Profile>(`/admin/analytics/trainees/${id}/performance`, { params: { range } })
      .then(({ data }) => {
        if (active) {
          setResult({ key: requestKey, profile: data })
          setRequestState({ key: requestKey, error: '' })
        }
      })
      .catch((cause: unknown) => {
        if (active) setRequestState({ key: requestKey, error: errorMessage(cause) })
      })
    return () => { active = false }
  }, [id, range, reload, requestKey])

  return (
    <div className="admin-page etika-analytics">
      <div className="admin-page-heading">
        <div>
          <span className="admin-eyebrow">Reports &amp; Analytics</span>
          <h1>Trainee performance</h1>
          {profile && <p className="muted">{profile.trainee.name}</p>}
        </div>
        <div className="admin-performance-actions">
          <label htmlFor="performance-range">Date range
            <select className="admin-select" id="performance-range" value={range} onChange={(event) => setRange(event.target.value)}>
              {RANGES.map(([value, label]) => <option key={value} value={value}>{label}</option>)}
            </select>
          </label>
          {id && <Link className="secondary-btn" to={`/admin/users/${id}`}>Trainee detail</Link>}
        </div>
      </div>

      {loading && <p className="analytics-state" role="status">Loading performance profile…</p>}
      {!loading && error && (
        <section className="analytics-state analytics-state-error" role="alert">
          <h2>Performance data is unavailable</h2>
          <p>{error}</p>
          <button type="button" className="secondary-btn" onClick={() => setReload((value) => value + 1)}>Try again</button>
        </section>
      )}
      {!loading && !error && profile && (
        <>
          <section className="admin-performance-summary" aria-label="Trainee performance summary">
            <article><span>Overall score</span><strong>{percentage(profile.overall_score)}</strong></article>
            <article><span>Total attempts</span><strong>{profile.total_attempts.toLocaleString()}</strong></article>
            <article><span>Strongest module</span><strong>{profile.strongest_module ?? 'Not enough data yet'}</strong></article>
            <article><span>Weakest module</span><strong>{profile.weakest_module ?? 'Not enough data yet'}</strong></article>
          </section>

          <section className="analytics-card admin-performance-card" aria-labelledby="performance-modules-heading">
            <div className="analytics-card-heading">
              <div><span className="analytics-kicker">TRAINING OUTCOMES</span><h2 id="performance-modules-heading">Module performance</h2></div>
            </div>
            {!profile.modules.length ? <p className="analytics-empty">No active modules are available.</p> : (
              <>
                <div className="admin-performance-chart" role="img" aria-label="Trainee and cohort score comparison by module">
                  {profile.modules.map((module) => (
                    <div className="admin-performance-chart-row" key={module.id}>
                      <strong>{module.title}</strong>
                      <div className="admin-performance-bar-row">
                        <span>Trainee</span>
                        <div className="admin-performance-bar" role="progressbar" aria-label={`${module.title} trainee score`} aria-valuemin={0} aria-valuemax={100} aria-valuenow={module.score ?? undefined}>
                          {module.score !== null && <span style={{ width: `${Math.min(100, module.score)}%` }} />}
                        </div>
                        <b>{percentage(module.score)}</b>
                      </div>
                      {module.cohort_score !== null && (
                        <div className="admin-performance-bar-row cohort">
                          <span>Cohort</span>
                          <div className="admin-performance-bar" role="progressbar" aria-label={`${module.title} cohort average`} aria-valuemin={0} aria-valuemax={100} aria-valuenow={module.cohort_score}>
                            <span style={{ width: `${Math.min(100, module.cohort_score)}%` }} />
                          </div>
                          <b>{percentage(module.cohort_score)}</b>
                        </div>
                      )}
                    </div>
                  ))}
                </div>
                <div className="admin-performance-table-wrap">
                  <table className="admin-performance-table">
                    <caption>Module scores and scenario completion</caption>
                    <thead><tr><th>Module</th><th>Trainee score</th><th>Cohort average</th><th>Completed scenarios</th><th>Remaining scenarios</th></tr></thead>
                    <tbody>{profile.modules.map((module) => (
                      <tr key={module.id}>
                        <th scope="row">{module.title}</th>
                        <td>{percentage(module.score)}</td>
                        <td>{module.cohort_score === null ? 'Not enough comparison data' : percentage(module.cohort_score)}</td>
                        <td>{module.completed_scenarios} / {module.published_scenarios}</td>
                        <td>{module.remaining_scenarios}</td>
                      </tr>
                    ))}</tbody>
                  </table>
                </div>
              </>
            )}
          </section>

          <div className="admin-performance-summary secondary">
            <article><span>Knowledge checks completed</span><strong>{profile.knowledge_checks.completed}</strong></article>
            <article><span>Knowledge checks passed</span><strong>{profile.knowledge_checks.passed}</strong></article>
            <article><span>Knowledge average</span><strong>{percentage(profile.knowledge_checks.average_percent)}</strong></article>
            <article><span>Achievements earned</span><strong>{profile.achievements_earned}</strong></article>
            <article><span>Certificates earned</span><strong>{profile.certificates_earned}</strong></article>
          </div>
          <p className="muted">This view contains aggregate results only. Individual answers and option choices are not shown.</p>
        </>
      )}
    </div>
  )
}
