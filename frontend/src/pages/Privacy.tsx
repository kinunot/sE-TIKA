import { Link } from 'react-router-dom'
import AuthShell from '../components/AuthShell'
import PrivacyNoticeContent from '../components/PrivacyNoticeContent'
import { PRIVACY_LAST_UPDATED, PRIVACY_NOTICE_VERSION } from '../content/privacyNotice'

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
        <PrivacyNoticeContent />
        <p className="privacy-disclaimer">Research prototype · Not an official PNP system.</p>
      </article>
    </AuthShell>
  )
}
