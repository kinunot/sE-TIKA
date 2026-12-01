import { Link } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { api } from '../lib/api'
import type { Dashboard } from '../lib/types'
import Icon from '../components/Icon'
import { useT } from '../i18n/LanguageContext'

function ago(iso: string | null, locale: string) {
  if (!iso) return ''
  const d = Math.floor((Date.now() - new Date(iso).getTime()) / 86400000)
  if (d < 0) return new Intl.RelativeTimeFormat(locale, { numeric: 'auto' }).format(0, 'day')
  if (d <= 0) return new Intl.RelativeTimeFormat(locale, { numeric: 'auto' }).format(0, 'day')
  return new Intl.RelativeTimeFormat(locale, { numeric: 'auto' }).format(-d, 'day')
}

function Ring({ pct, done, total }: { pct: number; done: number; total: number }) {
  const r = 52, c = 2 * Math.PI * r
  return (
    <div className="ring" aria-label={`${pct}% complete`}>
      <svg width="132" height="132" viewBox="0 0 132 132">
        <circle cx="66" cy="66" r={r} fill="none" stroke="rgba(255,255,255,.2)" strokeWidth="5" />
        <circle cx="66" cy="66" r={r} fill="none" stroke="#b7d1cb" strokeWidth="5" strokeLinecap="round"
          strokeDasharray={c} strokeDashoffset={c * (1 - pct / 100)} transform="rotate(-90 66 66)" />
      </svg>
      <div className="ring-text"><strong>{pct}%</strong><span>{done} of {total}</span></div>
    </div>
  )
}

export default function Home() {
  const { t, locale } = useT()
  const { data, isLoading, isError } = useQuery({
    queryKey: ['dashboard'],
    queryFn: async () => (await api.get<Dashboard>('/dashboard')).data,
  })

  if (isLoading) return <p className="muted">{t('common_loading')}</p>
  if (isError || !data) return <p className="error">{t('dashboard_load_error')}</p>

  const total = data.scenario_total
  const done = data.attempts_total
  const pct = total ? Math.round((done / total) * 100) : 0
  const firstTryPct = done ? Math.round((data.first_try_best / done) * 100) : 0
  const msPct = data.milestone
    ? Math.min(100, Math.round((done / data.milestone.target) * 100))
    : 100

  return (
    <div className="dashboard-page">
      <h1>{t('dashboard_welcome')}</h1>
      <p className="lede">{t('dashboard_lede')}</p>

      <section className="stats">
        <div className="card">
          <h3 className="stat-title">{t('dashboard_training_attempts')}</h3>
          <div className="big">{done}</div>
          <div className="meter"><div style={{ width: `${pct}%` }} /></div>
          <p className="muted small">
            {done} of {total}{data.last_attempt_at ? ` · ${t('dashboard_last_attempt', { time: ago(data.last_attempt_at, locale) })}` : ` · ${t('dashboard_no_attempts')}`}
          </p>
        </div>
        <div className="card">
          <h3 className="stat-title">{t('dashboard_first_try')}</h3>
          <div className="big">{firstTryPct}%</div>
          <p className="muted small">{data.first_try_best} of {done} scenarios</p>
        </div>
        <div className="card">
          <h3 className="stat-title">{t('dashboard_reflections')}</h3>
          <div className="big">{data.reflections_saved}</div>
          {data.waiting_for_reflection > 0 && <span className="chip orange">{t('dashboard_waiting_reflection', { count: data.waiting_for_reflection })}</span>}
        </div>
      </section>

      <section className="upnext">
        <div className="upnext-copy">
          <span className="small-label">{data.next ? t('dashboard_up_next') : t('dashboard_all_done')}</span>
          {data.next ? (
            <>
              <h2>{t('dashboard_scenario', { position: data.next.position, title: data.next.title })}</h2>
              <p className="tagline-row"><Icon name="tag" size={16} /> {data.next.module}</p>
              <div className="btn-row">
                <Link className="btn light" to={`/training/${data.next.slug}`}>{t('dashboard_start_scenario')}</Link>
                <Link className="btn ghost" to="/knowledge">{t('dashboard_knowledge_check')}</Link>
              </div>
            </>
          ) : (
            <>
              <h2>{t('dashboard_completed_every')}</h2>
              <div className="btn-row"><Link className="btn ghost" to="/knowledge">{t('dashboard_knowledge_check')}</Link></div>
            </>
          )}
        </div>
        <Ring pct={pct} done={done} total={total} />
      </section>

      {data.milestone ? (
        <section className="card milestone">
          <span className="m-icon"><Icon name="trophy" size={24} /></span>
          <strong className="m-title">{t('dashboard_next_milestone', { target: data.milestone.target })}</strong>
          <div className="m-bar"><div style={{ width: `${msPct}%` }} /></div>
          <span className="m-togo">{data.milestone.to_go} to go</span>
          <Link to="/achievements" className="m-link">{t('dashboard_view_achievements')}</Link>
        </section>
      ) : (
        <section className="card milestone">
          <span className="m-icon"><Icon name="trophy" size={24} /></span>
          <strong className="m-title">{t('dashboard_all_milestones')}</strong>
          <Link to="/achievements" className="m-link">{t('dashboard_view_achievements')}</Link>
        </section>
      )}

      <h2 className="section">{t('dashboard_progress')}</h2>
      <p className="muted">{t('dashboard_progress_lede')}</p>

      <section className="modgrid">
        {data.modules.map((m) => {
          const p = m.total ? Math.round((m.completed / m.total) * 100) : 0
          const label = m.total === 0 ? t('dashboard_coming_soon') : m.completed >= m.total ? t('dashboard_review') : m.completed === 0 ? t('dashboard_start') : t('dashboard_continue')
          return (
            <div className="card modcard" key={m.slug}>
              <h3>{m.title}</h3>
              <p className="muted">{m.description}</p>
              <div className="modcard-bottom">
                <div className="meter"><div style={{ width: `${p}%` }} /></div>
                <p className="small">{m.completed} of {m.total}</p>
                {m.total > 0
                  ? <Link className="pill" to={`/training?module=${m.slug}`}>{label}</Link>
                  : <span className="muted small">{label}</span>}
              </div>
            </div>
          )
        })}
      </section>

      <section className="linkgrid">
        <Link to="/training" className="card linkcard">
          <h3>{t('dashboard_scenario_training')}</h3>
          <p className="muted">{t('dashboard_scenario_training_lede')}</p>
        </Link>
        <Link to="/records" className="card linkcard">
          <h3>{t('dashboard_records')}</h3>
          <p className="muted">{t('dashboard_records_lede')}</p>
        </Link>
      </section>

      <p className="notice-box">{t('dashboard_notice')}</p>
    </div>
  )
}
