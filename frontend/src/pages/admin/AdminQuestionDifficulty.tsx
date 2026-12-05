import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { api, errorMessage } from '../../lib/api'

type DifficultyOption = {
  option_id: number | 'retired'
  label: string
  is_best_practice: boolean
  answers: number
  best_practice_answers: number
  other_answers: number
  percent: number | null
  retired?: boolean
}
type DifficultyRow = {
  id: number
  title: string
  module_id: number
  module: string
  level: string
  draft: boolean
  answers: number
  best_practice_count: number
  other_answer_count: number
  best_practice_percent: number | null
  other_answer_percent: number | null
  enough_data: boolean
  snapshot_wording_differs_count: number
  options: DifficultyOption[]
}
type DifficultyResponse = {
  minimum_answers: number
  modules: { id: number; title: string }[]
  data: DifficultyRow[]
  total: number
  current_page: number
  last_page: number
}
type ScenarioDetail = {
  id: number
  module_id: number
  module: string
  title: string
  situation: string
  recommended_summary: string
  level: string
  answers: number
  best_practice_count: number
  other_answer_count: number
  best_practice_percent: number | null
  other_answer_percent: number | null
  enough_data: boolean
  snapshot_wording_differs_count: number
  options: (DifficultyOption & { outcome_text: string | null; principle: string | null })[]
  editor_url: string
}

const RANGES = [
  ['7d', 'Last 7 days'],
  ['30d', 'Last 30 days'],
  ['90d', 'Last 90 days'],
  ['12m', 'Last 12 months'],
  ['all', 'All time'],
]

function percentage(value: number | null): string {
  return value === null ? 'Not enough data' : `${value.toFixed(1)}%`
}

export default function AdminQuestionDifficulty() {
  const [range, setRange] = useState('30d')
  const [moduleId, setModuleId] = useState('')
  const [level, setLevel] = useState('')
  const [sort, setSort] = useState('other_rate_desc')
  const [page, setPage] = useState(1)
  const [result, setResult] = useState<DifficultyResponse | null>(null)
  const [selectedId, setSelectedId] = useState<number | null>(null)
  const [detail, setDetail] = useState<ScenarioDetail | null>(null)
  const [loading, setLoading] = useState(true)
  const [detailLoading, setDetailLoading] = useState(false)
  const [error, setError] = useState('')
  const [detailError, setDetailError] = useState('')

  useEffect(() => {
    let active = true
    api.get<DifficultyResponse>('/admin/analytics/question-difficulty', {
      params: {
        range,
        module_id: moduleId || undefined,
        level: level || undefined,
        sort,
        page,
        per_page: 25,
      },
    }).then(({ data }) => {
      if (active) setResult(data)
    }).catch((cause: unknown) => {
      if (active) setError(errorMessage(cause))
    }).finally(() => {
      if (active) setLoading(false)
    })
    return () => { active = false }
  }, [range, moduleId, level, sort, page])

  useEffect(() => {
    if (selectedId === null) return
    let active = true
    api.get<ScenarioDetail>(`/admin/analytics/question-difficulty/${selectedId}`, { params: { range } })
      .then(({ data }) => {
        if (active) setDetail(data)
      }).catch((cause: unknown) => {
        if (active) setDetailError(errorMessage(cause))
      }).finally(() => {
        if (active) setDetailLoading(false)
      })
    return () => { active = false }
  }, [selectedId, range])

  const resetPage = () => {
    setPage(1)
    setLoading(true)
    setError('')
  }
  const changeRange = (value: string) => {
    resetPage()
    setRange(value)
    if (selectedId !== null) {
      setDetailLoading(true)
      setDetailError('')
    }
  }
  const selectScenario = (scenarioId: number) => {
    if (selectedId === scenarioId) return
    setSelectedId(scenarioId)
    setDetail(null)
    setDetailLoading(true)
    setDetailError('')
  }
  const closeDetails = () => {
    setSelectedId(null)
    setDetail(null)
    setDetailLoading(false)
    setDetailError('')
  }

  return (
    <div className="admin-difficulty">
      <p className="admin-difficulty-warning" role="note">
        A high incorrect-answer rate does not automatically mean a question is poorly written; it may reflect a difficult situation, a knowledge gap or an unclear explanation.
      </p>
      <section className="analytics-card" aria-labelledby="difficulty-list-heading">
        <div className="analytics-card-heading">
          <div><span className="analytics-kicker">SCENARIO REVIEW</span><h2 id="difficulty-list-heading">Question difficulty</h2></div>
        </div>
        <div className="admin-analytics-filters">
          <label htmlFor="difficulty-range">Range
            <select className="admin-select" id="difficulty-range" value={range} onChange={(event) => changeRange(event.target.value)}>
              {RANGES.map(([value, label]) => <option key={value} value={value}>{label}</option>)}
            </select>
          </label>
          <label htmlFor="difficulty-module">Module
            <select className="admin-select" id="difficulty-module" value={moduleId} onChange={(event) => { resetPage(); setModuleId(event.target.value) }}>
              <option value="">All modules</option>
              {result?.modules.map((module) => <option key={module.id} value={module.id}>{module.title}</option>)}
            </select>
          </label>
          <label htmlFor="difficulty-level">Level
            <select className="admin-select" id="difficulty-level" value={level} onChange={(event) => { resetPage(); setLevel(event.target.value) }}>
              <option value="">All levels</option>
              <option value="foundation">Foundation</option>
              <option value="intermediate">Intermediate</option>
              <option value="advanced">Advanced</option>
            </select>
          </label>
          <label htmlFor="difficulty-sort">Sort by
            <select className="admin-select" id="difficulty-sort" value={sort} onChange={(event) => { resetPage(); setSort(event.target.value) }}>
              <option value="other_rate_desc">Highest other-answer rate</option>
              <option value="other_rate_asc">Lowest other-answer rate</option>
              <option value="answers_desc">Most answers</option>
              <option value="title_asc">Scenario title</option>
            </select>
          </label>
        </div>

        {error && <p className="error" role="alert">{error}</p>}
        {loading && <p className="analytics-empty" role="status">Loading question data…</p>}
        {!loading && !error && result && (
          <>
            <p className="muted">At least {result.minimum_answers} answers are required to report percentages. Lower counts are labeled “Not enough data.”</p>
            <div className="admin-table-wrap">
              <table className="admin-difficulty-table">
                <thead><tr>
                  <th scope="col">Scenario</th><th scope="col">Module</th><th scope="col">Level</th>
                  <th scope="col">Answers</th><th scope="col">Best practice</th><th scope="col">Other answers</th>
                  <th scope="col">Option distribution</th><th scope="col">Details</th>
                </tr></thead>
                <tbody>{result.data.map((scenario) => (
                  <tr key={scenario.id}>
                    <th scope="row">{scenario.title}{scenario.draft && <span className="admin-chip orange">Draft</span>}</th>
                    <td>{scenario.module}</td>
                    <td>{scenario.level}</td>
                    <td>{scenario.answers}</td>
                    <td>{scenario.best_practice_count} · {percentage(scenario.best_practice_percent)}</td>
                    <td>{scenario.other_answer_count} · {percentage(scenario.other_answer_percent)}</td>
                    <td>
                      <ul className="admin-option-distribution">
                        {scenario.options.map((option) => (
                          <li key={option.option_id}>
                            <span>{option.label}</span>
                            <span>{option.answers} · {percentage(option.percent)}</span>
                            {option.retired
                              ? (
                                <small className="retired-option-label">
                                  Retired option · {option.best_practice_answers} historically scored best-practice, {option.other_answers} other
                                </small>
                              )
                              : option.is_best_practice && <small>Best-practice answer</small>}
                          </li>
                        ))}
                      </ul>
                    </td>
                    <td><button className="secondary-btn small-btn" type="button" onClick={() => selectScenario(scenario.id)}>View details</button></td>
                  </tr>
                ))}</tbody>
              </table>
            </div>
            {result.data.length === 0 && <p className="analytics-empty">No scenarios match these filters.</p>}
            <div className="admin-pagination" aria-label="Question difficulty pages">
              <button type="button" className="secondary-btn small-btn" disabled={page <= 1} onClick={() => { setLoading(true); setPage(page - 1) }}>Previous</button>
              <span>Page {result.current_page} of {result.last_page}</span>
              <button type="button" className="secondary-btn small-btn" disabled={page >= result.last_page} onClick={() => { setLoading(true); setPage(page + 1) }}>Next</button>
            </div>
          </>
        )}
      </section>

      {selectedId !== null && (
        <section className="analytics-card admin-question-detail" aria-labelledby="scenario-detail-heading" aria-live="polite">
          <div className="analytics-card-heading">
            <div><span className="analytics-kicker">CURRENT CONTENT</span><h2 id="scenario-detail-heading">Scenario answer distribution</h2></div>
            <button type="button" className="secondary-btn small-btn" onClick={closeDetails}>Close details</button>
          </div>
          {detailLoading && <p role="status" className="analytics-empty">Loading scenario details…</p>}
          {detailError && <p className="error" role="alert">{detailError}</p>}
          {!detailLoading && !detailError && detail && (
            <>
              <p><strong>{detail.module} · {detail.title}</strong></p>
              <p className="admin-question-situation">{detail.situation}</p>
              <dl className="admin-question-summary">
                <div><dt>Total answers</dt><dd>{detail.answers}</dd></div>
                <div><dt>Best-practice answers</dt><dd>{detail.best_practice_count} · {percentage(detail.best_practice_percent)}</dd></div>
                <div><dt>Other answers</dt><dd>{detail.other_answer_count} · {percentage(detail.other_answer_percent)}</dd></div>
              </dl>
              <ol className="admin-question-options">
                {detail.options.map((option) => (
                  <li key={option.option_id} className={option.retired ? 'retired' : option.is_best_practice ? 'best-practice' : undefined}>
                    <div className="admin-question-option-heading">
                      <strong>{option.label}</strong>
                      {option.retired && <span className="admin-chip orange">Retired option</span>}
                      {option.is_best_practice && <span className="admin-chip green">Best-practice answer</span>}
                      <span>{option.answers} answers · {percentage(option.percent)}</span>
                    </div>
                    {option.retired && (
                      <p className="muted">
                        Historical scoring: {option.best_practice_answers} best-practice, {option.other_answers} other.
                      </p>
                    )}
                    <div className="analytics-meter" role="progressbar" aria-label={`${option.label} answer distribution`} aria-valuemin={0} aria-valuemax={100} aria-valuenow={option.percent ?? undefined}>
                      {option.percent !== null && <span style={{ width: `${option.percent}%` }} />}
                    </div>
                    {option.outcome_text && <p>{option.outcome_text}</p>}
                    {option.principle && <p className="muted">{option.principle}</p>}
                  </li>
                ))}
              </ol>
              {detail.recommended_summary && <p className="admin-question-recommendation"><strong>Recommended outcome:</strong> {detail.recommended_summary}</p>}
              {detail.snapshot_wording_differs_count > 0 && (
                <p className="muted">{detail.snapshot_wording_differs_count} saved attempt(s) used option wording that differs from the current wording. Distributions use the current option wording.</p>
              )}
              <p className="muted">Distributions use the current option wording.</p>
              <Link className="analytics-action-link" to={detail.editor_url}>Open in Scenario Management</Link>
            </>
          )}
        </section>
      )}
    </div>
  )
}
