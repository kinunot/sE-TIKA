import { useState } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { api } from '../lib/api'
import type { AchievementData, Dashboard, ModuleInfo, ScenarioListItem } from '../lib/types'
import Icon from '../components/Icon'
import { useT } from '../i18n/LanguageContext'

export default function Training() {
  const { t } = useT()
  const [params, setParams] = useSearchParams()
  const [filter, setFilter] = useState('')

  const modules = useQuery({
    queryKey: ['modules'],
    queryFn: async () => (await api.get<ModuleInfo[]>('/modules')).data,
  })

  const dashboard = useQuery({
    queryKey: ['dashboard'],
    queryFn: async () => (await api.get<Dashboard>('/dashboard')).data,
  })

  const achievements = useQuery({
    queryKey: ['achievements'],
    queryFn: async () => (await api.get<AchievementData>('/achievements')).data,
  })

  const orderedModules = modules.data
    ? [...modules.data].sort((left, right) =>
      left.title.localeCompare(right.title, undefined, { sensitivity: 'base' }) ||
      left.slug.localeCompare(right.slug),
    )
    : []
  const current = params.get('module') ?? orderedModules[0]?.slug

  const scenarios = useQuery({
    queryKey: ['module-scenarios', current],
    enabled: !!current,
    queryFn: async () => (await api.get<ScenarioListItem[]>(`/modules/${current}/scenarios`)).data,
  })

  if (modules.isLoading || dashboard.isLoading || achievements.isLoading) {
    return <p className="muted">{t('training_loading')}</p>
  }
  if (modules.isError || !modules.data || dashboard.isError || !dashboard.data || achievements.isError) {
    return <p className="error">{t('training_load_error')}</p>
  }

  const active = modules.data.find((module) => module.slug === current)
  if (!active) return <p className="error">{t('training_module_error')}</p>

  const query = filter.trim().toLowerCase()
  const list = (scenarios.data ?? []).filter((scenario) =>
    !query ||
    scenario.title.toLowerCase().includes(query) ||
    scenario.summary.toLowerCase().includes(query),
  )
  const certificate = achievements.data?.certificates.find((item) => item.slug === active.slug)
  const progress = active.total ? Math.round((active.completed / active.total) * 100) : 0
  const moduleName = active.title.replace(/ module$/i, '')

  return (
    <div className="training-page">
      <span className="eyebrow">{t('training_title')}</span>
      <h1>{t('training_heading')}</h1>
      <p className="lede">Explore the active modules in alphabetical order. Completing every scenario in a module earns its certificate.</p>

      <section className="training-strip card" aria-label={t('training_overall')}>
        <strong>{dashboard.data.attempts_total}</strong>
        <span>{t('training_completed_all', { total: dashboard.data.scenario_total })}</span>
      </section>

      <div className="module-tabs" role="tablist" aria-label={t('training_modules')}>
        {orderedModules.map((module) => (
          <button
            key={module.slug}
            type="button"
            role="tab"
            aria-selected={module.slug === active.slug}
            className={`module-tab ${module.slug === active.slug ? 'on' : ''}`}
            onClick={() => {
              setParams({ module: module.slug })
              setFilter('')
            }}
          >
            {module.title} <span>{module.completed}/{module.total}</span>
          </button>
        ))}
      </div>

      <section className="module-header card">
        <div>
          <span className="eyebrow">{moduleName} module</span>
          <h2>{moduleName} scenarios</h2>
          <p className="muted">{active.description}</p>
        </div>
        {certificate?.earned && (
          <Link className="btn" to={`/certificates/${active.slug}`}>
            View certificate
          </Link>
        )}
        <div className="module-progress">
          <div className="meter" role="progressbar" aria-valuemin={0} aria-valuemax={active.total} aria-valuenow={active.completed}>
            <div style={{ width: `${progress}%` }} />
          </div>
          <span>{active.completed} of {active.total} completed</span>
        </div>
      </section>

      <div className="scenario-filter">
        <label htmlFor="scenario-filter">{t('training_filter')}</label>
        <div className="filter-input">
          <Icon name="search" size={18} />
          <input
            id="scenario-filter"
            type="search"
            placeholder={t('training_search')}
            value={filter}
            onChange={(event) => setFilter(event.target.value)}
          />
        </div>
      </div>

      {scenarios.isLoading && <p className="muted">{t('training_loading_scenarios')}</p>}
      {scenarios.isError && <p className="error">{t('training_scenarios_error')}</p>}
      {scenarios.data && scenarios.data.length === 0 && (
        <p className="empty-module card">{t('training_empty_module')}</p>
      )}
      {scenarios.data && scenarios.data.length > 0 && list.length === 0 && (
        <p className="muted">{t('training_no_filter')}</p>
      )}

      {list.length > 0 && (
        <div className="training-grid">
          {list.map((scenario) => (
            <article className="scenario-card card" key={scenario.slug}>
              <div className="scenario-card-meta">
                <span className="module-chip">{moduleName}</span>
                <span className="level-label">{scenario.level}</span>
                {scenario.attempted && <span className="attempted"><span aria-hidden="true">✓</span> {t('training_attempted')}</span>}
              </div>
              <h2>{scenario.title}</h2>
              <p className="muted">{scenario.summary}</p>
              <Link className="btn" to={`/training/${scenario.slug}`}>
                {scenario.attempted ? t('training_review_again') : t('dashboard_start')} <span aria-hidden="true">→</span>
              </Link>
            </article>
          ))}
        </div>
      )}
    </div>
  )
}
