import { useEffect, useMemo, useState } from 'react'
import { Link, useNavigate, useParams, useSearchParams } from 'react-router-dom'
import { api, errorMessage } from '../../lib/api'

type ModuleOption = { id: number; slug: string; title: string; is_active: boolean }
type ScenarioOptionDraft = { label: string; outcome_text: string; principle: string; is_best_practice: boolean }
type ScenarioDraft = {
  module_id: string
  title: string
  level: 'foundation' | 'intermediate' | 'advanced'
  summary: string
  situation: string
  recommended_summary: string
  options: ScenarioOptionDraft[]
}
type ExistingScenario = ScenarioDraft & {
  id: number
  slug: string
  number: number
  draft: boolean
  options: (ScenarioOptionDraft & { id: number; sort: number })[]
}
type OptionLabel = { label: string; scenario_id: number; scenario_title: string }

const emptyOptions = (): ScenarioOptionDraft[] => Array.from({ length: 4 }, () => ({
  label: '', outcome_text: '', principle: '', is_best_practice: false,
}))
const emptyDraft = (): ScenarioDraft => ({
  module_id: '', title: '', level: 'foundation', summary: '', situation: '',
  recommended_summary: '', options: emptyOptions(),
})

export default function AdminScenarioEditor() {
  const { id } = useParams()
  const [searchParams] = useSearchParams()
  const moduleId = searchParams.get('moduleId')
  const scenarioId = id ? Number(id) : null
  const navigate = useNavigate()
  const [draft, setDraft] = useState<ScenarioDraft>(emptyDraft())
  const [modules, setModules] = useState<ModuleOption[]>([])
  const [existingScenario, setExistingScenario] = useState<ExistingScenario | null>(null)
  const [existingLabels, setExistingLabels] = useState<OptionLabel[]>([])
  const [previewOrder, setPreviewOrder] = useState<number[] | null>(null)
  const [error, setError] = useState('')
  const [saving, setSaving] = useState(false)

  useEffect(() => {
    const load = async () => {
      try {
        const [moduleResponse, labelResponse] = await Promise.all([
          api.get<ModuleOption[]>('/admin/modules'),
          api.get<OptionLabel[]>('/admin/scenario-option-labels'),
        ])
        setModules(moduleResponse.data)
        setExistingLabels(labelResponse.data)
        if (scenarioId === null && moduleId) {
          const selectedModule = moduleResponse.data.find((module) => module.id === Number(moduleId))
          if (selectedModule?.is_active) {
            setDraft((current) => ({ ...current, module_id: String(selectedModule.id) }))
          }
        }
        if (scenarioId !== null) {
          const response = await api.get<ExistingScenario>(`/admin/scenarios/${scenarioId}`)
          const scenario = response.data
          setExistingScenario(scenario)
          setDraft({
            module_id: String(scenario.module_id),
            title: scenario.title,
            level: scenario.level,
            summary: scenario.summary,
            situation: scenario.situation,
            recommended_summary: scenario.recommended_summary,
            options: [...scenario.options]
              .sort((left, right) => left.sort - right.sort)
              .filter((option) => option.sort >= 1 && option.sort <= 4)
              .map(({ label, outcome_text, principle, is_best_practice }) => ({
                label, outcome_text, principle: principle ?? '', is_best_practice,
              })),
          })
        }
      } catch (loadError) {
        setError(errorMessage(loadError))
      }
    }
    void load()
  }, [scenarioId, moduleId])

  const normalizedLabels = draft.options.map((option) => option.label.trim().toLocaleLowerCase())
  const labelLengths = draft.options.map((option) => option.label.trim().length)
  const maxLength = Math.max(0, ...labelLengths)
  const minLength = Math.min(...labelLengths.filter((length) => length > 0), maxLength)
  const correctIndex = draft.options.findIndex((option) => option.is_best_practice)
  const labelsUnique = normalizedLabels.every((label, index) =>
    label !== '' && normalizedLabels.indexOf(label) === index)
  const requiredValid = Boolean(
    draft.module_id && draft.title.trim() && draft.summary.trim() && draft.situation.trim()
    && draft.recommended_summary.trim()
    && draft.options.every((option) => option.label.trim() && option.outcome_text.trim()),
  )
  const canSave = requiredValid && labelsUnique && correctIndex >= 0
    && draft.options.filter((option) => option.is_best_practice).length === 1

  const crossScenarioDuplicates = useMemo(() => {
    const labels = new Set(draft.options.map((option) => option.label.trim().toLocaleLowerCase()).filter(Boolean))
    return existingLabels.filter((item) =>
      item.scenario_id !== scenarioId && labels.has(item.label.trim().toLocaleLowerCase()))
  }, [draft.options, existingLabels, scenarioId])

  const updateOption = (index: number, patch: Partial<ScenarioOptionDraft>) => {
    setDraft((current) => ({
      ...current,
      options: current.options.map((option, optionIndex) =>
        optionIndex === index ? { ...option, ...patch } : option),
    }))
  }

  const preview = () => {
    setPreviewOrder([...draft.options.keys()].sort(() => Math.random() - 0.5))
  }

  const save = async (publish: boolean) => {
    setError('')
    if (!canSave) {
      setError('Complete all required fields, use four unique option labels, and select exactly one correct option.')
      return
    }

    setSaving(true)
    const payload = {
      module_id: Number(draft.module_id),
      title: draft.title.trim(),
      level: draft.level,
      summary: draft.summary.trim(),
      situation: draft.situation.trim(),
      recommended_summary: draft.recommended_summary.trim(),
      options: draft.options.map((option) => ({
        label: option.label.trim(),
        outcome_text: option.outcome_text.trim(),
        principle: option.principle.trim() || null,
        is_best_practice: option.is_best_practice,
      })),
    }

    try {
      if (scenarioId === null) {
        const response = await api.post<ExistingScenario>('/admin/scenarios', payload)
        if (publish) await api.patch(`/admin/scenarios/${response.data.id}`, { draft: false })
      } else {
        await api.patch(`/admin/scenarios/${scenarioId}`, { ...payload, draft: !publish })
      }
      navigate(moduleId ? `/admin/scenarios/modules/${moduleId}` : '/admin/scenarios')
    } catch (saveError) {
      setError(errorMessage(saveError))
    } finally {
      setSaving(false)
    }
  }

  const warnings: string[] = []
  if (draft.summary.trim() && draft.situation.trim()
    && draft.summary.trim().toLocaleLowerCase() === draft.situation.trim().toLocaleLowerCase()) {
    warnings.push('Situation and summary are identical.')
  }
  if (correctIndex >= 0 && labelLengths[correctIndex] === maxLength && maxLength > 0) {
    warnings.push('The correct option is the longest.')
  }
  if (minLength > 0 && (maxLength - minLength) / minLength > 0.25) {
    warnings.push('Option label lengths differ by more than 25%.')
  }

  return (
    <div className="admin-page">
      <div className="admin-page-heading">
        <div>
          <span className="admin-eyebrow">Administration</span>
          <h1>{scenarioId === null ? 'Create Scenario' : 'Edit Scenario'}</h1>
        </div>
        <Link className="btn secondary" to={moduleId ? `/admin/scenarios/modules/${moduleId}` : '/admin/scenarios'}>Back to scenarios</Link>
      </div>

      {existingScenario && !existingScenario.draft && (
        <p className="admin-warning" role="status">
          This scenario is published. Existing attempts retain the wording saved when each answer was submitted.
        </p>
      )}
      {error && <p className="error" role="alert">{error}</p>}

      <form className="admin-form" onSubmit={(event) => { event.preventDefault(); void save(false) }}>
        <section className="admin-panel">
          <h2>Scenario details</h2>
          <div className="admin-form-grid admin-scenario-details-grid">
            <label htmlFor="scenario-module">Module
              <select className="admin-select" id="scenario-module" required value={draft.module_id}
                onChange={(event) => setDraft({ ...draft, module_id: event.target.value })}>
                <option value="">Select a module</option>
                {modules.map((module) => (
                  <option key={module.id} value={module.id} disabled={!module.is_active}>
                    {module.title}{module.is_active ? '' : ' (archived)'}
                  </option>
                ))}
              </select>
            </label>
            <label htmlFor="scenario-title">Title
              <input id="scenario-title" required maxLength={255} value={draft.title}
                onChange={(event) => setDraft({ ...draft, title: event.target.value })} />
            </label>
            <label htmlFor="scenario-level">Level
              <select className="admin-select" id="scenario-level" value={draft.level}
                onChange={(event) => setDraft({ ...draft, level: event.target.value as ScenarioDraft['level'] })}>
                <option value="foundation">Foundation</option>
                <option value="intermediate">Intermediate</option>
                <option value="advanced">Advanced</option>
              </select>
            </label>
            <label htmlFor="scenario-summary">Summary
              <textarea id="scenario-summary" required value={draft.summary}
                onChange={(event) => setDraft({ ...draft, summary: event.target.value })} />
            </label>
            <label htmlFor="scenario-situation">Situation
              <textarea id="scenario-situation" required value={draft.situation}
                onChange={(event) => setDraft({ ...draft, situation: event.target.value })} />
            </label>
            <label htmlFor="scenario-recommended">Recommended summary
              <textarea id="scenario-recommended" required value={draft.recommended_summary}
                onChange={(event) => setDraft({ ...draft, recommended_summary: event.target.value })} />
            </label>
          </div>
          <p className="muted">Slug and scenario number are generated uniquely when saved. New scenarios start as drafts.</p>
        </section>

        <section className="admin-panel">
          <h2>Four answer options</h2>
          <div className="admin-option-grid">
            {draft.options.map((option, index) => (
              <fieldset className="admin-option-card" key={index}>
                <legend>Option {index + 1}</legend>
                <label htmlFor={`option-${index}-label`}>Label
                  <textarea id={`option-${index}-label`} required maxLength={1000} value={option.label}
                    onChange={(event) => updateOption(index, { label: event.target.value })} />
                </label>
                <label htmlFor={`option-${index}-outcome`}>Outcome
                  <textarea id={`option-${index}-outcome`} required value={option.outcome_text}
                    onChange={(event) => updateOption(index, { outcome_text: event.target.value })} />
                </label>
                <label htmlFor={`option-${index}-principle`}>Principle tag
                  <input id={`option-${index}-principle`} maxLength={255} value={option.principle}
                    onChange={(event) => updateOption(index, { principle: event.target.value })} />
                </label>
                <label className="admin-correct-choice">
                  <input type="radio" name="correct-scenario-option" checked={option.is_best_practice}
                    onChange={() => setDraft((current) => ({
                      ...current,
                      options: current.options.map((item, optionIndex) => ({
                        ...item, is_best_practice: optionIndex === index,
                      })),
                    }))} />
                  Best-practice answer
                </label>
              </fieldset>
            ))}
          </div>
          {!labelsUnique && <p className="error" role="alert">Option labels must be unique and non-empty.</p>}
          {!requiredValid && <p className="error" role="status">Complete the module, scenario text, and every option label and outcome.</p>}
          {draft.options.filter((option) => option.is_best_practice).length !== 1
            && <p className="error" role="alert">Select exactly one best-practice answer.</p>}
          {warnings.map((warning) => <p className="admin-warning" role="status" key={warning}>{warning}</p>)}
          {crossScenarioDuplicates.length > 0 && (
            <div className="admin-warning" role="status">
              <strong>These labels also appear in other scenarios:</strong>
              <ul>{crossScenarioDuplicates.map((item, index) => (
                <li key={`${item.scenario_id}-${index}`}>{item.label} — {item.scenario_title}</li>
              ))}</ul>
            </div>
          )}
        </section>

        <section className="admin-panel">
          <div className="admin-actions">
            <button type="button" className="secondary-btn" onClick={preview}>Preview as trainee</button>
            <button type="button" className="secondary-btn" disabled={!canSave || saving}
              onClick={() => void save(false)}>Save as draft</button>
            <button type="button" disabled={!canSave || saving}
              onClick={() => void save(true)}>
              {saving ? 'Saving…' : 'Save and publish'}
            </button>
          </div>
        </section>
      </form>

      {previewOrder && (
        <section className="admin-panel admin-trainee-preview" aria-label="Trainee preview">
          <span className="admin-eyebrow">Trainee preview</span>
          <h2>{draft.title || 'Scenario title'}</h2>
          <p>{draft.situation || 'Situation text'}</p>
          <ol>{previewOrder.map((index) => <li key={index}>{draft.options[index].label || `Option ${index + 1}`}</li>)}</ol>
          <p className="muted">Correct answers are hidden until the trainee responds.</p>
        </section>
      )}
    </div>
  )
}
