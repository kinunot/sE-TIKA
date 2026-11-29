import { PRIVACY_NOTICE } from '../content/privacyNotice'

export default function PrivacyNoticeContent() {
  return (
    <>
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
    </>
  )
}
