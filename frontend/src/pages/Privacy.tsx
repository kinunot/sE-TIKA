import { Link } from 'react-router-dom'
import AuthShell from '../components/AuthShell'
import {
  PRIVACY_LAST_UPDATED,
  PRIVACY_NOTICE,
  PRIVACY_NOTICE_VERSION,
} from '../content/privacyNotice'

// Verify these NPC contact details before launch, since they can change.
export default function Privacy() {
  return (
    <AuthShell>
      <article className="privacy-page">
        <Link className="privacy-back-link" to="/login">← Back to sign in</Link>
        <span className="eyebrow">Privacy</span>
        <h1>Privacy notice</h1>
        <p className="lede small">
          Version {PRIVACY_NOTICE_VERSION} · Last updated {PRIVACY_LAST_UPDATED}
        </p>
        {PRIVACY_NOTICE.map((section) => (
          <section className="privacy-section" key={section.heading}>
            <h2>{section.heading}</h2>
            {'paragraphs' in section && section.paragraphs?.map((paragraph) => (
              <p key={paragraph}>{paragraph}</p>
            ))}
            {'bullets' in section && section.bullets && (
              <ul>
                {section.bullets.map((item) => <li key={item}>{item}</li>)}
              </ul>
            )}
          </section>
        ))}
        <p className="privacy-disclaimer">Research prototype · Not an official PNP system.</p>
      </article>
    </AuthShell>
  )
}
