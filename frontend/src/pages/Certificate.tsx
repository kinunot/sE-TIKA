import { Link, useParams } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { api } from '../lib/api'
import type { CertificateData } from '../lib/types'
import Icon from '../components/Icon'

function formatDate(value: string) {
  return new Intl.DateTimeFormat('en-US', { year: 'numeric', month: 'long', day: 'numeric' })
    .format(new Date(`${value}T00:00:00`))
}

export default function Certificate() {
  const { module } = useParams()
  const certificate = useQuery({
    queryKey: ['certificate', module],
    enabled: !!module,
    queryFn: async () => (await api.get<CertificateData>(`/certificates/${module}`)).data,
  })

  if (certificate.isLoading) return <p className="muted">Loading certificate...</p>
  if (certificate.isError) {
    return (
      <div className="certificate-unearned card">
        <h1>This certificate has not been earned yet</h1>
        <p className="muted">Complete every scenario in this module to unlock it.</p>
        <Link className="btn" to="/achievements">Back to achievements</Link>
      </div>
    )
  }
  if (!certificate.data) return null

  return (
    <div className="certificate-page">
      <div className="certificate-toolbar">
        <Link className="btn secondary" to="/achievements">Back</Link>
        <button type="button" className="btn" onClick={() => window.print()}>
          <Icon name="download" size={18} /> Print
        </button>
      </div>
      <article className="printed-certificate">
        <span className="certificate-seal"><Icon name="medal" size={46} /></span>
        <span className="eyebrow">Certificate of completion</span>
        <h1>{certificate.data.name}</h1>
        <p>has completed the</p>
        <h2>{certificate.data.module} Certificate</h2>
        <p className="certificate-date">Completed {formatDate(certificate.data.date)}</p>
        <div className="certificate-footer">Research prototype · Not an official PNP system.</div>
      </article>
    </div>
  )
}
