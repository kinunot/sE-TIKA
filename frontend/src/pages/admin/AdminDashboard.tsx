import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import Icon, { type IconName } from '../../components/Icon'
import { api, errorMessage } from '../../lib/api'

type Stat = {
  value: number | null
  change_percent?: number
  change_context: string
}

type TraineeMetric = { id: number; name: string; score: number | null }
type DistributionCategory = {
  key: string
  label: string
  count: number
  percent: number
  members: TraineeMetric[]
}
type ModuleMetric = {
  id: number
  title: string
  published_scenarios: number
  answers: number
  best_answers: number
  trainees: number
  score: number | null
  completion: number | null
  incorrect_rate: number | null
  below_target_count: number | null
  below_target_percent: number | null
  classification: string
  enough_data: boolean
  recommended_action: string | null
}
type Overview = {
  range: string
  generated_at: string
  thresholds: {
    excellent: number
    good: number
    needs_improvement: number
    target: number
    minimum_attempts: number
    minimum_answers_per_trainee: number
    minimum_trainees: number
  }
  answer_keys_validated: boolean
  stats: {
    total_trainees: Stat
    active_trainees: Stat
    published_scenarios: Stat
    attempts: Stat
    average_performance: Stat
    certificates_earned: Stat
  }
  trend: { bucket: string; label: string; answers: number; score: number | null }[]
  domains: {
    module_id: number
    title: string
    score: number | null
    attempts: number
    trainees: number
    completion: number | null
    classification: string
    is_highest: boolean
    is_lowest: boolean
  }[]
  modules: ModuleMetric[]
  distribution: {
    total_trainees: number
    not_enough_data_count: number
    not_enough_data_percent: number
    enough_data: boolean
    categories: DistributionCategory[]
    not_enough_data_members: TraineeMetric[]
  }
  top_performers: (TraineeMetric & { answers: number })[]
  activities: {
    id: string
    kind: string
    title: string
    trainee: string
    module: string | null
    created_at: string
    url: string
  }[]
  modules_requiring_attention: ModuleMetric[]
  system: {
    status: 'Operational' | 'Degraded'
    database: string
    cache: string
    last_updated_at: string | null
  }
}

const RANGE_OPTIONS = [
  ['7d', 'Last 7 days'],
  ['30d', 'Last 30 days'],
  ['90d', 'Last 90 days'],
  ['12m', 'Last 12 months'],
  ['all', 'All time'],
]

const CATEGORY_COLORS = ['#1e6b5c', '#538d79', '#cf8a3c', '#b4530a']

function percentage(value: number | null): string {
  return value === null ? 'Not enough training data yet' : `${value.toFixed(1)}%`
}

function countText(value: number | null): string {
  return value === null ? 'Not enough training data yet' : value.toLocaleString()
}

function pluralCount(value: number, singular: string): string {
  return `${value.toLocaleString()} ${singular}${value === 1 ? '' : 's'}`
}

function relativeTime(value: string): string {
  const seconds = Math.min(0, Math.round((new Date(value).getTime() - Date.now()) / 1000))
  const units: [Intl.RelativeTimeFormatUnit, number][] = [
    ['year', 60 * 60 * 24 * 365],
    ['month', 60 * 60 * 24 * 30],
    ['week', 60 * 60 * 24 * 7],
    ['day', 60 * 60 * 24],
    ['hour', 60 * 60],
    ['minute', 60],
  ]
  const formatter = new Intl.RelativeTimeFormat(undefined, { numeric: 'auto' })
  for (const [unit, duration] of units) {
    if (Math.abs(seconds) >= duration) return formatter.format(Math.round(seconds / duration), unit)
  }
  return formatter.format(seconds, 'second')
}

function TrendChart({ points, target }: { points: Overview['trend']; target: number }) {
  const width = 720
  const height = 250
  const left = 44
  const right = 18
  const top = 18
  const bottom = 38
  const chartWidth = width - left - right
  const chartHeight = height - top - bottom
  const x = (index: number) => left + (points.length <= 1 ? chartWidth / 2 : index * chartWidth / (points.length - 1))
  const y = (score: number) => top + (100 - score) * chartHeight / 100
  const segments: string[] = []
  let segment: string[] = []

  points.forEach((point, index) => {
    if (point.score === null) {
      if (segment.length) segments.push(segment.join(' '))
      segment = []
    } else {
      segment.push(`${x(index)},${y(point.score)}`)
    }
  })
  if (segment.length) segments.push(segment.join(' '))

  const step = points.length > 14 ? Math.ceil(points.length / 7) : 1

  return (
    <>
      <div className="analytics-chart-scroll">
        <svg className="analytics-trend-svg" viewBox={`0 0 ${width} ${height}`} role="img" aria-labelledby="trend-chart-title trend-chart-desc">
          <title id="trend-chart-title">Trainee performance trend</title>
          <desc id="trend-chart-desc">Average best-practice answer score by {points.length ? 'time bucket' : 'period'}. Buckets with fewer than three answers are gaps.</desc>
          {[0, 25, 50, 75, 100].map((score) => (
            <g key={score}>
              <line x1={left} x2={width - right} y1={y(score)} y2={y(score)} className="analytics-grid-line" />
              <text x={left - 8} y={y(score) + 4} textAnchor="end" className="analytics-axis-label">{score}</text>
            </g>
          ))}
          <line x1={left} x2={width - right} y1={y(target)} y2={y(target)} className="analytics-target-line" />
          {segments.map((coordinates, index) => (
            <polyline key={index} points={coordinates} fill="none" className="analytics-trend-line" />
          ))}
          {points.map((point, index) => point.score === null ? null : (
            <circle key={point.bucket} cx={x(index)} cy={y(point.score)} r="3.5" className="analytics-trend-point">
              <title>{`${point.label}: ${point.score.toFixed(1)}% from ${pluralCount(point.answers, 'answer')}`}</title>
            </circle>
          ))}
          {points.map((point, index) => index % step === 0 || index === points.length - 1 ? (
            <text key={point.bucket} x={x(index)} y={height - 10} textAnchor="middle" className="analytics-axis-label">{point.label}</text>
          ) : null)}
        </svg>
      </div>
      <p className="analytics-chart-note"><span className="analytics-target-key" /> Dashed line: {target}% target. Gaps mean fewer than three answers.</p>
      <table className="sr-only analytics-sr-table">
        <caption>Trainee performance trend data</caption>
        <thead><tr><th>Period</th><th>Eligible answers</th><th>Average performance</th></tr></thead>
        <tbody>{points.map((point) => <tr key={point.bucket}><td>{point.label}</td><td>{point.answers}</td><td>{percentage(point.score)}</td></tr>)}</tbody>
      </table>
    </>
  )
}

function DomainChart({ rows }: { rows: Overview['domains'] }) {
  if (!rows.length) return <p className="analytics-empty">No active modules to compare.</p>
  return (
    <>
      <div className="analytics-domain-list" role="list">
        {rows.map((row) => (
          <div className="analytics-domain-row" key={row.module_id} role="listitem">
            <div className="analytics-domain-heading">
              <strong>{row.title}</strong>
              <span>{percentage(row.score)}</span>
            </div>
            <div className="analytics-meter" role="progressbar" aria-label={`${row.title} performance`} aria-valuemin={0} aria-valuemax={100} aria-valuenow={row.score ?? undefined}>
              {row.score !== null && <span style={{ width: `${Math.min(100, row.score)}%` }} />}
            </div>
            <div className="analytics-domain-meta">
              <span>{pluralCount(row.attempts, 'answer')}</span><span>{pluralCount(row.trainees, 'trainee')}</span>
              {row.is_highest && <span className="analytics-rank-label">Highest</span>}
              {row.is_lowest && <span className="analytics-rank-label">Lowest</span>}
            </div>
          </div>
        ))}
      </div>
      <table className="sr-only analytics-sr-table">
        <caption>Performance by active ethical domain</caption>
        <thead><tr><th>Module</th><th>Performance</th><th>Answers</th><th>Trainees</th><th>Completion</th></tr></thead>
        <tbody>{rows.map((row) => <tr key={row.module_id}><td>{row.title}</td><td>{percentage(row.score)}</td><td>{row.attempts}</td><td>{row.trainees}</td><td>{percentage(row.completion)}</td></tr>)}</tbody>
      </table>
    </>
  )
}

function Doughnut({ overview, onSelect }: { overview: Overview['distribution']; onSelect: (key: string) => void }) {
  const total = overview.total_trainees
  const noDataStart = total > 0
    ? overview.categories.reduce((sum, category) => sum + category.count * 100 / total, 0)
    : 0
  const stops = overview.categories.map((category, index) => {
    const start = total > 0
      ? overview.categories.slice(0, index).reduce((sum, item) => sum + item.count * 100 / total, 0)
      : 0
    const end = start + (total > 0 ? category.count * 100 / total : 0)
    return `${CATEGORY_COLORS[index]} ${start}% ${end}%`
  })
  const noDataEnd = total > 0 ? noDataStart + overview.not_enough_data_count * 100 / total : 100
  stops.push(`#ddd8cd ${noDataStart}% ${noDataEnd}%`)
  const categories = [
    ...overview.categories.map((category) => ({ ...category, members: category.members })),
    {
      key: 'not_enough_data',
      label: 'Not enough data',
      count: overview.not_enough_data_count,
      percent: overview.not_enough_data_percent,
      members: overview.not_enough_data_members,
    },
  ]

  return (
    <>
      <div className="analytics-doughnut-wrap">
        <div className="analytics-doughnut" style={{ background: total ? `conic-gradient(${stops.join(', ')})` : '#ddd8cd' }} role="img" aria-label={`Performance distribution for ${pluralCount(total, 'trainee')}`}>
          <div><strong>{total}</strong><span>Trainees</span></div>
        </div>
        <ul className="analytics-legend">
          {categories.map((category, index) => (
            <li key={category.key}>
              <button type="button" className="analytics-legend-button" onClick={() => onSelect(category.key)}>
                <span className="analytics-legend-swatch" style={{ backgroundColor: CATEGORY_COLORS[index] ?? '#ddd8cd' }} />
                <span>{category.label}</span><strong>{category.count}</strong><small>{category.percent.toFixed(1)}%</small>
              </button>
            </li>
          ))}
        </ul>
      </div>
      {!overview.enough_data && <p className="analytics-empty">Not enough training data yet to classify performance.</p>}
      <table className="sr-only analytics-sr-table">
        <caption>Trainee performance distribution</caption>
        <thead><tr><th>Category</th><th>Trainees</th><th>Percentage</th></tr></thead>
        <tbody>{categories.map((category) => <tr key={category.key}><td>{category.label}</td><td>{category.count}</td><td>{category.percent.toFixed(1)}%</td></tr>)}</tbody>
      </table>
    </>
  )
}

function AdminDashboard() {
  const [data, setData] = useState<Overview | null>(null)
  const [dateRange, setDateRange] = useState('30d')
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [retry, setRetry] = useState(0)
  const [selectedGroup, setSelectedGroup] = useState<string | null>(null)

  useEffect(() => {
    let active = true
    api.get<Overview>('/admin/analytics/overview', { params: { range: dateRange } })
      .then((response) => {
        if (active) {
          setData(response.data)
          setError('')
          setLoading(false)
        }
      })
      .catch((cause: unknown) => {
        if (active) {
          setError(errorMessage(cause))
          setLoading(false)
        }
      })
    return () => { active = false }
  }, [dateRange, retry])

  const selectRange = (value: string) => {
    setDateRange(value)
    setLoading(true)
    setError('')
    setSelectedGroup(null)
  }

  const retryLoad = () => {
    setLoading(true)
    setError('')
    setRetry((value) => value + 1)
  }

  const selectedCategory = data && selectedGroup
    ? selectedGroup === 'not_enough_data'
      ? {
          label: 'Not enough data',
          members: data.distribution.not_enough_data_members,
        }
      : (() => {
          const category = data.distribution.categories.find((item) => item.key === selectedGroup)
          return category ? { label: category.label, members: category.members } : null
        })()
    : null

  const stats: [string, Stat, 'count' | 'percent', IconName][] = data ? [
    ['Total Trainees', data.stats.total_trainees, 'count', 'users'],
    ['Active Trainees', data.stats.active_trainees, 'count', 'chart'],
    ['Total Scenarios', data.stats.published_scenarios, 'count', 'doc'],
    ['Total Attempts', data.stats.attempts, 'count', 'records'],
    ['Avg Performance', data.stats.average_performance, 'percent', 'medal'],
    ['Certificates Earned', data.stats.certificates_earned, 'count', 'trophy'],
  ] : []

  return (
    <div className="admin-page etika-analytics">
      <div className="admin-dashboard-heading">
        <div>
          <span className="admin-eyebrow">ADMINISTRATOR</span>
          <h1>Dashboard</h1>
          <p className="admin-dashboard-subtitle">Comprehensive analytics and insights for the E-TIKA Police Training System.</p>
        </div>
        <label className="admin-date-range" htmlFor="dashboard-date-range">
          <Icon name="calendar" size={18} />
          <span className="sr-only">Dashboard date range</span>
          <select className="admin-select" id="dashboard-date-range" value={dateRange} onChange={(event) => selectRange(event.target.value)}>
            {RANGE_OPTIONS.map(([value, label]) => <option key={value} value={value}>{label}</option>)}
          </select>
        </label>
      </div>

      {loading && <p className="analytics-state" role="status">Loading dashboard analytics…</p>}
      {!loading && error && (
        <section className="analytics-state analytics-state-error" role="alert">
          <h2>Dashboard data is unavailable</h2>
          <p>{error}</p>
          <button type="button" className="analytics-action-button" onClick={retryLoad}>Try again</button>
        </section>
      )}

      {!loading && !error && data && (
        <>
          {!data.answer_keys_validated && (
            <p className="analytics-validation-note" role="note">
              <Icon name="info" size={18} />
              Based on answer keys that are not yet expert-validated. Treat difficulty results as indicative.
            </p>
          )}

          <section className="analytics-stats" aria-label="Training statistics">
            {stats.map(([label, stat, format, icon]) => (
              <article className="analytics-stat-card" key={label}>
                <div className="analytics-stat-top"><span>{label}</span><Icon name={icon} size={18} /></div>
                <strong className={stat.value === null ? 'analytics-stat-value analytics-stat-unavailable' : 'analytics-stat-value'}>
                  {format === 'percent' ? percentage(stat.value) : countText(stat.value)}
                </strong>
                {stat.change_percent !== undefined && (
                  <p className="analytics-change">
                    <span aria-hidden="true">{stat.change_percent >= 0 ? '↑' : '↓'}</span>
                    <span>{Math.abs(stat.change_percent).toFixed(1)}% vs previous period</span>
                  </p>
                )}
                {stat.change_percent !== undefined && <span className="analytics-change-context">{stat.change_context}</span>}
              </article>
            ))}
          </section>

          <div className="analytics-row analytics-row-two">
            <section className="analytics-card analytics-trend-card" aria-labelledby="trend-heading">
              <div className="analytics-card-heading"><div><span className="analytics-kicker">PERFORMANCE</span><h2 id="trend-heading">Trainee Performance Trend</h2></div></div>
              {data.trend.some((point) => point.score !== null)
                ? <TrendChart points={data.trend} target={data.thresholds.target} />
                : <p className="analytics-empty">Not enough training data yet to show a trend.</p>}
            </section>
            <section className="analytics-card" aria-labelledby="domain-heading">
              <div className="analytics-card-heading"><div><span className="analytics-kicker">BY ACTIVE MODULE</span><h2 id="domain-heading">Performance by Ethical Domain</h2></div></div>
              <DomainChart rows={data.domains} />
            </section>
          </div>

          <div className="analytics-row analytics-row-three">
            <section className="analytics-card" aria-labelledby="difficulty-heading">
              <div className="analytics-card-heading"><div><span className="analytics-kicker">CONTENT INSIGHT</span><h2 id="difficulty-heading">Module Difficulty Analysis</h2></div></div>
              {data.modules.length ? (
                <div className="analytics-module-list">
                  {data.modules.map((module) => (
                    <article className="analytics-module-analysis" key={module.id}>
                      <div className="analytics-module-title"><strong>{module.title}</strong><span className="analytics-status-label">{module.classification}</span></div>
                      <div className="analytics-meter" role="progressbar" aria-label={`${module.title} score`} aria-valuemin={0} aria-valuemax={100} aria-valuenow={module.score ?? undefined}>
                        {module.score !== null && <span style={{ width: `${Math.min(100, module.score)}%` }} />}
                      </div>
                      <div className="analytics-module-facts">
                        <span>Score: {percentage(module.score)}</span>
                        <span>Incorrect answers: {percentage(module.incorrect_rate)}</span>
                        <span>Below target: {module.below_target_count === null ? 'Not enough training data yet' : `${module.below_target_count} (${percentage(module.below_target_percent)})`}</span>
                      </div>
                    </article>
                  ))}
                </div>
              ) : <p className="analytics-empty">No active modules are available.</p>}
              <table className="sr-only analytics-sr-table">
                <caption>Module difficulty data</caption>
                <thead><tr><th>Module</th><th>Classification</th><th>Score</th><th>Incorrect answers</th><th>Trainees below target</th></tr></thead>
                <tbody>{data.modules.map((module) => <tr key={module.id}><td>{module.title}</td><td>{module.classification}</td><td>{percentage(module.score)}</td><td>{percentage(module.incorrect_rate)}</td><td>{module.below_target_count ?? 'Not enough training data yet'}</td></tr>)}</tbody>
              </table>
            </section>

            <section className="analytics-card" aria-labelledby="distribution-heading">
              <div className="analytics-card-heading"><div><span className="analytics-kicker">TRAINEES</span><h2 id="distribution-heading">Performance Distribution</h2></div></div>
              <Doughnut overview={data.distribution} onSelect={setSelectedGroup} />
              {selectedCategory && (
                <div className="analytics-roster" role="region" aria-label={`${selectedCategory.label} trainees`}>
                  <div className="analytics-roster-heading"><h3>{selectedCategory.label} {selectedCategory.members.length === 1 ? 'trainee' : 'trainees'}</h3><button className="analytics-close-button" type="button" onClick={() => setSelectedGroup(null)}>Close</button></div>
                  {selectedCategory.members.length ? (
                    <ul>{selectedCategory.members.map((member) => (
                      <li key={member.id}>
                        <Link to={`/admin/users/${member.id}`}>{member.name}</Link>
                        <span>{percentage(member.score)}</span>
                      </li>
                    ))}</ul>
                  ) : <p className="analytics-empty">No trainees in this category.</p>}
                </div>
              )}
            </section>

            <section className="analytics-card" aria-labelledby="top-heading">
              <div className="analytics-card-heading"><div><span className="analytics-kicker">RECOGNITION</span><h2 id="top-heading">Top Performing Trainees</h2></div></div>
              {data.top_performers.length ? (
                <ol className="analytics-top-list">
                  {data.top_performers.map((trainee, index) => (
                    <li key={trainee.id}>
                      <span className="analytics-rank">{index + 1}</span>
                      <div className="analytics-top-info">
                        <Link to={`/admin/users/${trainee.id}/performance`}>{trainee.name}</Link>
                        <div className="analytics-meter" role="progressbar" aria-label={`${trainee.name} performance`} aria-valuemin={0} aria-valuemax={100} aria-valuenow={trainee.score ?? 0}>
                          <span style={{ width: `${Math.min(100, trainee.score ?? 0)}%` }} />
                        </div>
                      </div>
                      <strong>{percentage(trainee.score)}</strong>
                    </li>
                  ))}
                </ol>
              ) : <p className="analytics-empty">Not enough training data yet to rank trainees.</p>}
              <Link className="analytics-view-all" to="/admin/users">View All Trainees <span aria-hidden="true">→</span></Link>
            </section>
          </div>

          <div className="analytics-row analytics-row-bottom">
            <section className="analytics-card" aria-labelledby="activities-heading">
              <div className="analytics-card-heading"><div><span className="analytics-kicker">LATEST EVENTS</span><h2 id="activities-heading">Recent Activities</h2></div></div>
              {data.activities.length ? (
                <ul className="analytics-activity-list">
                  {data.activities.map((activity) => (
                    <li key={activity.id}>
                      <span className="analytics-activity-mark" aria-hidden="true"><Icon name={activity.kind === 'registration' ? 'users' : activity.kind === 'achievement' ? 'trophy' : activity.kind === 'knowledge' ? 'help' : 'check'} size={17} /></span>
                      <div><Link to={activity.url}>{activity.title}</Link><span>{activity.trainee} · {activity.module ?? '—'}</span></div>
                      <time dateTime={activity.created_at}>{relativeTime(activity.created_at)}</time>
                    </li>
                  ))}
                </ul>
              ) : <p className="analytics-empty">No recent trainee activity.</p>}
              <Link className="analytics-view-all" to="/admin/records">View All Training Records <span aria-hidden="true">→</span></Link>
            </section>

            <section className="analytics-card" aria-labelledby="attention-heading">
              <div className="analytics-card-heading"><div><span className="analytics-kicker">REVIEW NEEDED</span><h2 id="attention-heading">Modules Requiring Attention</h2></div></div>
              {data.modules_requiring_attention.length ? (
                <div className="analytics-attention-list">
                  {data.modules_requiring_attention.map((module) => (
                    <article key={module.id}>
                      <div className="analytics-module-title"><h3>{module.title}</h3><span className="analytics-status-label">{module.classification}</span></div>
                      <p>Score: {percentage(module.score)} · {module.below_target_count === null ? 'Not enough training data yet' : `${pluralCount(module.below_target_count, 'trainee')} below target (${percentage(module.below_target_percent)})`}</p>
                      <p>Incorrect answers: {percentage(module.incorrect_rate)}</p>
                      <p className="muted">{module.recommended_action}</p>
                      <Link className="analytics-action-link" to={`/admin/scenarios/modules/${module.id}`}>Review Questions</Link>
                    </article>
                  ))}
                </div>
              ) : <p className="analytics-empty">No modules with enough data are below the Good threshold.</p>}
            </section>

            <section className="analytics-card" aria-labelledby="system-heading">
              <div className="analytics-card-heading"><div><span className="analytics-kicker">SERVICE HEALTH</span><h2 id="system-heading">System Overview</h2></div></div>
              <div className={`analytics-system-status ${data.system.status === 'Operational' ? 'is-operational' : 'is-degraded'}`}>
                <Icon name={data.system.status === 'Operational' ? 'check' : 'info'} size={19} />
                <strong>{data.system.status}</strong>
              </div>
              <dl className="analytics-system-list">
                <div><dt>Database</dt><dd>{data.system.database}</dd></div>
                <div><dt>Cache read check</dt><dd>{data.system.cache}</dd></div>
                <div><dt>Last updated</dt><dd>{data.generated_at ? new Date(data.generated_at).toLocaleString() : 'Unavailable'}</dd></div>
              </dl>
            </section>
          </div>

          <details className="analytics-calculation-panel">
            <summary>How these numbers are calculated</summary>
            <ul>
              <li>Eligible score data counts answers by trainee-role users only when the related scenario still exists. Admin accounts are excluded; historical answers are retained.</li>
              <li>Score is best-practice answers divided by eligible answers, using the value stored on each attempt.</li>
              <li>Module completion is the average, across trainees who started a module with enough answers, of distinct active published scenarios answered divided by active published scenarios in that module. Draft and archived modules do not count toward completion.</li>
              <li>Performance is shown only when there are at least five eligible attempts and two trainees with at least three answers. Module completion and trainee classifications apply the same minimum-data safeguards.</li>
              <li>Period changes are omitted unless the current and equivalent previous periods both have enough training data. Certificates are counted from certificates earned, not achievements.</li>
              <li>Active trainees have scenario or completed knowledge-check activity in the selected range. A knowledge check covers active questions across modules.</li>
            </ul>
          </details>
        </>
      )}
    </div>
  )
}

export default AdminDashboard
