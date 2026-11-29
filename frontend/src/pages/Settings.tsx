import { useState, type FormEvent } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { useAuth } from '../auth/AuthContext'
import PasswordField from '../components/PasswordField'
import { downloadMyData, errorMessage } from '../lib/api'
import { PRIVACY_CONTACT_EMAIL } from '../content/privacyNotice'

function formatDate(value: string | null) {
  if (!value) return 'Not recorded'
  return new Intl.DateTimeFormat('en', { dateStyle: 'long' }).format(new Date(value))
}

export default function Settings() {
  const { user, updateProfile, deleteAccount } = useAuth()
  const navigate = useNavigate()
  const [name, setName] = useState(user?.name ?? '')
  const [profileError, setProfileError] = useState('')
  const [profileMessage, setProfileMessage] = useState('')
  const [savingProfile, setSavingProfile] = useState(false)
  const [exporting, setExporting] = useState(false)
  const [exportError, setExportError] = useState('')
  const [dialogOpen, setDialogOpen] = useState(false)
  const [password, setPassword] = useState('')
  const [typedConfirmation, setTypedConfirmation] = useState('')
  const [deleteError, setDeleteError] = useState('')
  const [deleting, setDeleting] = useState(false)
  const [passwordResetKey, setPasswordResetKey] = useState(0)

  const saveProfile = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault()
    setProfileError('')
    setProfileMessage('')
    setSavingProfile(true)
    try {
      const updatedUser = await updateProfile(name)
      setName(updatedUser.name)
      setProfileMessage('Your display name has been updated.')
    } catch (error) {
      setProfileError(errorMessage(error))
    } finally {
      setSavingProfile(false)
    }
  }

  const downloadData = async () => {
    setExportError('')
    setExporting(true)
    try {
      await downloadMyData()
    } catch (error) {
      setExportError(errorMessage(error))
    } finally {
      setExporting(false)
    }
  }

  const deletePermanently = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault()
    if (typedConfirmation !== 'DELETE' || password.length === 0) return
    setDeleteError('')
    setDeleting(true)
    try {
      await deleteAccount(password)
      navigate('/login', {
        replace: true,
        state: { message: 'Your account and data were deleted.' },
      })
    } catch (error) {
      setDeleteError(errorMessage(error))
    } finally {
      setDeleting(false)
    }
  }

  const closeDeleteDialog = () => {
    if (deleting) return
    setDialogOpen(false)
    setPassword('')
    setTypedConfirmation('')
    setDeleteError('')
    setPasswordResetKey((key) => key + 1)
  }

  return (
    <div className="settings-page">
      <span className="eyebrow">Settings</span>
      <h1>Settings</h1>

      <section className="card settings-card">
        <h2>Profile</h2>
        <p className="muted">Your email address is read-only.</p>
        <form className="settings-form" onSubmit={(event) => void saveProfile(event)}>
          <label>
            Display name
            <input
              autoComplete="name"
              maxLength={255}
              value={name}
              onChange={(event) => setName(event.target.value)}
              required
            />
          </label>
          <label>
            Email
            <input type="email" value={user?.email ?? ''} readOnly aria-readonly="true" />
          </label>
          {profileError && <p className="error" role="alert">{profileError}</p>}
          {profileMessage && <p className="success-message" role="status">{profileMessage}</p>}
          <button type="submit" disabled={savingProfile || name.trim().length === 0}>
            {savingProfile ? 'Saving...' : 'Save name'}
          </button>
        </form>
      </section>

      <section className="card settings-card">
        <h2>Privacy and data</h2>
        <p><Link to="/privacy">Read the privacy notice</Link></p>
        <p>
          Consent recorded {formatDate(user?.privacy_consented_at ?? null)}
          {' '}(notice version {user?.privacy_notice_version ?? 'not recorded'})
        </p>
        <button type="button" className="btn secondary" onClick={() => void downloadData()} disabled={exporting}>
          {exporting ? 'Preparing download...' : 'Download my data'}
        </button>
        {exportError && <p className="error" role="alert">{exportError}</p>}
        <p className="muted settings-note">
          You can withdraw consent by deleting your account below, or contact {PRIVACY_CONTACT_EMAIL}.
        </p>
      </section>

      <section className="settings-card danger-zone">
        <h2>Danger zone</h2>
        <p>
          Deleting your account permanently removes your profile and account-linked training records, feedback and notifications.
          A minimal deletion audit record containing the account ID and time may be retained. This cannot be undone.
        </p>
        <button type="button" className="danger-button" onClick={() => setDialogOpen(true)}>
          Delete my account
        </button>
      </section>

      {dialogOpen && (
        <div className="privacy-modal-backdrop">
          <div
            className="delete-account-dialog card"
            role="dialog"
            aria-modal="true"
            aria-labelledby="delete-account-title"
            aria-describedby="delete-account-description"
          >
            <h2 id="delete-account-title">Delete your account?</h2>
            <p id="delete-account-description">
              This permanently removes your account and personal training data. This action cannot be undone.
            </p>
            <form onSubmit={(event) => void deletePermanently(event)}>
              <PasswordField
                label="Current password"
                autoComplete="current-password"
                value={password}
                onChange={(event) => setPassword(event.target.value)}
                resetKey={passwordResetKey}
              />
              <label>
                Type DELETE to confirm
                <input
                  autoComplete="off"
                  value={typedConfirmation}
                  onChange={(event) => setTypedConfirmation(event.target.value)}
                />
              </label>
              {deleteError && <p className="error" role="alert">{deleteError}</p>}
              <div className="delete-dialog-actions">
                <button type="button" className="secondary-btn" onClick={closeDeleteDialog} disabled={deleting}>
                  Cancel
                </button>
                <button
                  type="submit"
                  className="danger-button"
                  disabled={deleting || password.length === 0 || typedConfirmation !== 'DELETE'}
                >
                  {deleting ? 'Deleting...' : 'Delete permanently'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  )
}
