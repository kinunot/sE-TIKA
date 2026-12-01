import { Link } from 'react-router-dom'
import PrivacyNoticeLink from '../components/PrivacyNoticeLink'
import { useT } from '../i18n/LanguageContext'

export default function About() {
  const { t } = useT()
  return (
    <div className="about-page">
      <span className="eyebrow">{t('about_title')}</span>
      <h1>{t('about_heading')}</h1>

      <section className="card about-card">
        <h2>{t('about_purpose')}</h2>
        <p>{t('about_purpose_text')}</p>
        <span className="about-muted">Research prototype · Not an official PNP system.</span>
      </section>

      <section className="card about-card">
        <h2>{t('about_safeguards')}</h2>
        <ul>
          <li>{t('about_safeguard_1')}</li>
          <li>{t('about_safeguard_2')}</li>
          <li>{t('about_safeguard_3')}</li>
          <li>{t('about_safeguard_4')}</li>
          <li>{t('about_safeguard_5')}</li>
        </ul>
      </section>

      <section className="card about-card">
        <h2>{t('about_evaluation')}</h2>
        <p>{t('about_evaluation_text')}</p>
      </section>

      <section className="about-grid">
        <article className="card about-card">
          <h2>{t('about_access')}</h2>
          <p>{t('about_access_text')}</p>
        </article>
        <article className="card about-card">
          <h2>{t('about_minimisation')}</h2>
          <p>{t('about_minimisation_text')}</p>
        </article>
      </section>

      <Link className="about-try btn" to="/training">{t('about_try')} <span aria-hidden="true"> →</span></Link>
      <p className="about-privacy-link"><PrivacyNoticeLink>{t('about_read_privacy')}</PrivacyNoticeLink></p>
    </div>
  )
}
