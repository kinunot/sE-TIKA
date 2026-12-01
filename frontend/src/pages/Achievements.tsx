import { Link } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { api } from '../lib/api'
import type { AchievementData, ScenarioListItem } from '../lib/types'
import Icon from '../components/Icon'
import { useT } from '../i18n/LanguageContext'

const certificateOrder = ['integrity', 'accountability', 'service', 'professionalism', 'courage']

function formatDate(value: string | null, locale: string) {
  if (!value) return ''
  return new Intl.DateTimeFormat(locale, { year: 'numeric', month: 'short', day: 'numeric' })
    .format(new Date(value))
}

export default function Achievements() {
  const { t, locale } = useT()
  const achievements = useQuery({
    queryKey: ['achievements'],
    queryFn: async () => (await api.get<AchievementData>('/achievements')).data,
  })

  if (achievements.isLoading) return <p className="muted">{t('achievements_loading')}</p>
  if (achievements.isError || !achievements.data) return <p className="error">{t('achievements_load_error')}</p>

  const data = achievements.data
  const ordered = certificateOrder
    .map((slug) => data.certificates.find((certificate) => certificate.slug === slug))
    .filter((certificate) => certificate !== undefined)

  return (
    <div className="achievements-page">
      <span className="eyebrow">{t('achievements_title')}</span>
      <h1>{t('achievements_heading')}</h1>
      <p className="lede">{t('achievements_lede')}</p>

      <section className="achievement-stats">
        <article className="card stat-card"><strong>{data.stats.certificates_earned} of {data.stats.certificates_total}</strong><span>{t('achievements_certificates')}</span></article>
        <article className="card stat-card"><strong>{data.stats.scenarios_completed} of {data.stats.scenarios_total}</strong><span>{t('achievements_scenarios')}</span></article>
        <article className="card stat-card"><strong>{data.stats.best_knowledge_percent === null ? '—' : `${data.stats.best_knowledge_percent}%`}</strong><span>{t('achievements_knowledge')}</span></article>
      </section>

      <h2 className="section-title">{t('achievements_certificates_title')}</h2>
      <section className="certificate-grid">
        {ordered.map((certificate) => {
          const progress = certificate.total ? Math.round((certificate.completed / certificate.total) * 100) : 0
          const title = certificate.title.endsWith(' Certificate')
            ? certificate.title
            : `${certificate.title} Certificate`
          return (
            <article className={`certificate-card card ${certificate.earned ? 'earned' : 'locked'}`} key={certificate.slug}>
              {certificate.earned ? (
                <>
                  <Icon name="medal" size={34} />
                  <span className="certificate-check" aria-label="Earned"><Icon name="check" size={17} /></span>
                  <span className="eyebrow">{t('achievements_certificate')}</span>
                  <h3>{title}</h3>
                  <p className="muted">{t('achievements_completed', { date: formatDate(certificate.earned_at, locale) })}</p>
                  <div className="certificate-actions">
                    <Link className="btn" to={`/certificates/${certificate.slug}`}>{t('achievements_view')}</Link>
                    <Link className="btn secondary" to={`/certificates/${certificate.slug}`}>{t('achievements_print')}</Link>
                  </div>
                </>
              ) : (
                <>
                  <span className="eyebrow">{t('achievements_certificate_locked')}</span>
                  <h3>{title}</h3>
                  <p className="muted">{t('achievements_locked_lede')}</p>
                  <div className="meter" role="progressbar" aria-valuemin={0} aria-valuemax={certificate.total} aria-valuenow={certificate.completed}>
                    <div style={{ width: `${progress}%` }} />
                  </div>
                  <span className="certificate-progress">{certificate.completed} of {certificate.total} completed</span>
                  <LockedContinue slug={certificate.slug} />
                </>
              )}
            </article>
          )
        })}
      </section>

      <h2 className="section-title">{t('achievements_milestones')}</h2>
      <section className="milestone-grid">
        {data.milestones.map((milestone) => (
          <article className={`milestone-card card ${milestone.earned ? 'earned' : ''}`} key={milestone.key}>
            <span className="milestone-icon" aria-hidden="true">
              {milestone.earned ? <Icon name="check" size={15} /> : <Icon name="diamond" size={16} />}
            </span>
            <h3>{milestone.title}</h3>
            <p>{milestone.description}</p>
          </article>
        ))}
      </section>
    </div>
  )
}

function LockedContinue({ slug }: { slug: string }) {
  const { t } = useT()
  const scenarios = useQuery({
    queryKey: ['module-scenarios', slug],
    queryFn: async () => (await api.get<ScenarioListItem[]>(`/modules/${slug}/scenarios`)).data,
  })
  const next = scenarios.data?.find((scenario) => !scenario.attempted)
  return (
    <Link className="btn secondary certificate-continue" to={next ? `/training/${next.slug}` : `/training?module=${slug}`}>
      {t('achievements_continue')}
    </Link>
  )
}
