import { useEffect, useState, type FormEvent } from 'react'
import { Link, useParams } from 'react-router-dom'
import { api, errorMessage } from '../../lib/api'

type TraineeDetail = {
  profile: {
    id: number
    name: string
    email: string
    is_active: boolean
    locale: string | null
    created_at: string
    must_change_password: boolean
  }
  attempts_count: number
  knowledge_checks_count: number
  achievements_earned_count: number
}

export default function AdminUserDetail() {
  const { id } = useParams()
  const [detail, setDetail] = useState<TraineeDetail | null>(null)
  const [name, setName] = useState('')
  const [email, setEmail] = useState('')
  const [temporaryPassword, setTemporaryPassword] = useState('')
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const [saving, setSaving] = useState(false)

  const load = () => {
    if (!id) return
    api.get<TraineeDetail>(`/admin/users/${id}`).then((response) => {
      setDetail(response.data)
      setName(response.data.profile.name)
      setEmail(response.data.profile.email)
    }).catch((cause) => setError(errorMessage(cause)))
  }

  useEffect(load, [id])

  const saveProfile = async (event: FormEvent) => {
    event.preventDefault()
    if (!id) return
    setError('')
    setNotice('')
    setSaving(true)
    try {
      await api.patch(`/admin/users/${id}`, { name, email })
      setNotice('Trainee details updated.')
      load()
    } catch (cause) {
      setError(errorMessage(cause))
    } finally {
      setSaving(false)
    }
  }

  const toggleStatus = async () => {
    if (!id || !detail) return
    setError('')
    setNotice('')
    setSaving(true)
    try {
      await api.patch(`/admin/users/${id}`, { is_active: !detail.profile.is_active })
      setNotice('Account status updated.')
      load()
    } catch (cause) {
      setError(errorMessage(cause))
    } finally {
      setSaving(false)
    }
  }

  const resetPassword = async () => {
    if (!id) return
    setError('')
    setNotice('')
    setSaving(true)
    try {
      const response = await api.post(`/admin/users/${id}/reset-password`)
      setTemporaryPassword(response.data.temporary_password)
      setNotice('Temporary password generated. Copy it now; it will not be shown again.')
    } catch (cause) {
      setError(errorMessage(cause))
    } finally {
      setSaving(false)
    }
  }

  return (
    <div className="admin-page">
      <div className="admin-page-heading">
        <div><span className="admin-eyebrow">Administration</span><h1>Trainee detail</h1></div>
        <div className="admin-performance-actions">
          {id && <Link className="secondary-btn" to={`/admin/users/${id}/performance`}>View performance</Link>}
          <Link className="secondary-btn" to="/admin/users">Back to users</Link>
        </div>
      </div>
      {error && <p className="error" role="alert">{error}</p>}
      {!detail ? <p className="muted">Loading trainee…</p> : <>
        <section className="admin-panel">
          <h2>Training summary</h2>
          <dl className="admin-detail-grid">
            <div><dt>Name</dt><dd>{detail.profile.name}</dd></div>
            <div><dt>Email</dt><dd>{detail.profile.email}</dd></div>
            <div><dt>Registered</dt><dd>{new Date(detail.profile.created_at).toLocaleDateString()}</dd></div>
            <div><dt>Status</dt><dd>{detail.profile.is_active ? 'Active' : 'Inactive'}</dd></div>
            <div><dt>Locale</dt><dd>{detail.profile.locale ?? 'Not set'}</dd></div>
            <div><dt>Attempts</dt><dd>{detail.attempts_count}</dd></div>
            <div><dt>Knowledge checks taken</dt><dd>{detail.knowledge_checks_count}</dd></div>
            <div><dt>Achievements earned</dt><dd>{detail.achievements_earned_count}</dd></div>
          </dl>
          <p className="muted">Only aggregate counts are shown. Attempt answers, scores, and achievement details are not available in user management.</p>
          <button type="button" className="secondary-btn" disabled={saving} onClick={toggleStatus}>
            {detail.profile.is_active ? 'Deactivate trainee' : 'Activate trainee'}
          </button>
        </section>

        <form className="admin-panel admin-form" onSubmit={saveProfile}>
          <h2>Edit profile</h2>
          <label htmlFor="trainee-name">Name</label>
          <input id="trainee-name" value={name} onChange={(event) => setName(event.target.value)} required maxLength={255} />
          <label htmlFor="trainee-email">Email</label>
          <input id="trainee-email" type="email" autoComplete="email" value={email} onChange={(event) => setEmail(event.target.value)} required maxLength={255} />
          <button type="submit" disabled={saving}>Save profile</button>
        </form>

        <section className="admin-panel">
          <h2>Admin-initiated password reset</h2>
          <p className="muted">Generate a one-time temporary password. The trainee must change it at the next sign-in.</p>
          <button type="button" disabled={saving} onClick={resetPassword}>Generate temporary password</button>
          {temporaryPassword && <p className="success-message" role="status">
            Temporary password (shown once): <code>{temporaryPassword}</code>
            <button type="button" className="secondary-btn small-btn" onClick={() => setTemporaryPassword('')}>Dismiss</button>
          </p>}
        </section>
      </>}
      {notice && <p className="success-message" role="status">{notice}</p>}
    </div>
  )
}
