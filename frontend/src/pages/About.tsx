import { Link } from 'react-router-dom'
import PrivacyNoticeLink from '../components/PrivacyNoticeLink'

export default function About() {
  return (
    <div className="about-page">
      <span className="eyebrow">About &amp; safeguards</span>
      <h1>About E-TIKA Police</h1>

      <section className="card about-card">
        <h2>Purpose</h2>
        <p>
          A proposed ethical decision-making and professional development tool for research and pilot testing.
          It offers structured scenarios, immediate debriefs, and a private record of your own reflections.
        </p>
        <span className="about-muted">Research prototype · Not an official PNP system.</span>
      </section>

      <section className="card about-card">
        <h2>Safeguards</h2>
        <ul>
          <li>Not an official PNP application.</li>
          <li>Participation is for learning and reflection, not personnel evaluation.</li>
          <li>Do not enter names, real incident details, confidential records, or personal data.</li>
          <li>Training scenarios and feedback require expert validation and alignment with current policies and law.</li>
          <li>Records are tied to your account and visible only to you.</li>
        </ul>
      </section>

      <section className="card about-card">
        <h2>Proposed research evaluation</h2>
        <p>
          Expert validation, usability testing, pre/post knowledge checks, scenario performance, and participant feedback.
          Field effectiveness should not be claimed without appropriate study evidence.
        </p>
      </section>

      <section className="about-grid">
        <article className="card about-card">
          <h2>Access</h2>
          <p>
            The workspace requires an account. Each person sees only their own training records;
            administrators manage scenarios and aggregate counts, not reflections.
          </p>
        </article>
        <article className="card about-card">
          <h2>Data minimisation</h2>
          <p>
            Keep reflections about your own reasoning. Do not record case files, identities,
            or anything you would not put in an internal training note.
          </p>
        </article>
      </section>

      <Link className="about-try btn" to="/training">Try training <span aria-hidden="true"> →</span></Link>
      <p className="about-privacy-link"><PrivacyNoticeLink>Read the privacy notice</PrivacyNoticeLink></p>
    </div>
  )
}
