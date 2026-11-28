import { Link } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { api } from '../lib/api'
import type { AchievementData, ScenarioListItem } from '../lib/types'
import Icon from '../components/Icon'

const certificateOrder = ['integrity', 'accountability', 'service', 'professionalism', 'courage']

function formatDate(value: string | null) {
  if (!value) return ''
  return new Intl.DateTimeFormat('en-US', { year: 'numeric', month: 'short', day: 'numeric' })
    .format(new Date(value))
}

export default function Achievements() {
  const achievements = useQuery({
    queryKey: ['achievements'],
    queryFn: async () => (await api.get<AchievementData>('/achievements')).data,
  })

  if (achievements.isLoading) return <p className="muted">Loading achievements...</p>
  if (achievements.isError || !achievements.data) return <p className="error">Could not load achievements.</p>

  const data = achievements.data
  const ordered = certificateOrder
    .map((slug) => data.certificates.find((certificate) => certificate.slug === slug))
    .filter((certificate) => certificate !== undefined)

  return (
    <div className="achievements-page">
      <span className="eyebrow">Achievements</span>
      <h1>Your achievements</h1>
      <p className="lede">Certificates and milestones you have earned through scenario training.</p>

      <section className="achievement-stats">
        <article className="card stat-card"><strong>{data.stats.certificates_earned} of {data.stats.certificates_total}</strong><span>Certificates earned</span></article>
        <article className="card stat-card"><strong>{data.stats.scenarios_completed} of {data.stats.scenarios_total}</strong><span>Scenarios completed</span></article>
        <article className="card stat-card"><strong>{data.stats.best_knowledge_percent === null ? '—' : `${data.stats.best_knowledge_percent}%`}</strong><span>Best knowledge score</span></article>
      </section>

      <h2 className="section-title">Certificates</h2>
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
                  <span className="eyebrow">Certificate earned</span>
                  <h3>{title}</h3>
                  <p className="muted">Completed {formatDate(certificate.earned_at)}</p>
                  <div className="certificate-actions">
                    <Link className="btn" to={`/certificates/${certificate.slug}`}>View certificate</Link>
                    <Link className="btn secondary" to={`/certificates/${certificate.slug}`}>Print</Link>
                  </div>
                </>
              ) : (
                <>
                  <span className="eyebrow">Certificate locked</span>
                  <h3>{title}</h3>
                  <p className="muted">Complete every scenario in this module to earn your certificate.</p>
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

      <h2 className="section-title">Milestones</h2>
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
  const scenarios = useQuery({
    queryKey: ['module-scenarios', slug],
    queryFn: async () => (await api.get<ScenarioListItem[]>(`/modules/${slug}/scenarios`)).data,
  })
  const next = scenarios.data?.find((scenario) => !scenario.attempted)
  return (
    <Link className="btn secondary certificate-continue" to={next ? `/training/${next.slug}` : `/training?module=${slug}`}>
      Continue
    </Link>
  )
}
