import { useEffect, useRef, useState, type FormEvent, type MouseEvent } from 'react'
import { useNavigate } from 'react-router-dom'
import { useAuth } from '../auth/AuthContext'
import PasswordField from '../components/PasswordField'
import PrivacyNoticeLink from '../components/PrivacyNoticeLink'
import { usePrivacyModal } from '../context/PrivacyModalContext'
import { downloadMyData, errorMessage } from '../lib/api'
import { PRIVACY_CONTACT_EMAIL } from '../content/privacyNotice'

function formatDate(value: string | null) {
  if (!value) return null
  return new Intl.DateTimeFormat('en', { dateStyle: 'long' }).format(new Date(value))
}

function fieldError(error: unknown, field: string) {
  if (typeof error !== 'object' || error === null || !('response' in error)) return ''
  const response = (error as {
    response?: { data?: { errors?: Record<string, string[]> } }
  }).response
  return response?.data?.errors?.[field]?.[0] ?? ''
}

export default function Settings() {
  const { user, updateProfile, deleteAccount } = useAuth()
  const { isOpen: privacyNoticeIsOpen } = usePrivacyModal()
  const navigate = useNavigate()
  const [name, setName] = useState(user?.name ?? '')
  const [nameError, setNameError] = useState('')
  const [profileError, setProfileError] = useState('')
  const [saved, setSaved] = useState(false)
  const [savingProfile, setSavingProfile] = useState(false)
  const [exporting, setExporting] = useState(false)
  const [exportError, setExportError] = useState('')
  const [dialogOpen, setDialogOpen] = useState(false)
  const [password, setPassword] = useState('')
  const [typedConfirmation, setTypedConfirmation] = useState('')
  const [deleteError, setDeleteError] = useState('')
  const [deleting, setDeleting] = useState(false)
  const [passwordResetKey, setPasswordResetKey] = useState(0)
  const deleteTriggerRef = useRef<HTMLButtonElement>(null)
  const deleteDialogRef = useRef<HTMLDivElement>(null)
  const dialogInitialFocusSet = useRef(false)
  const deletingRef = useRef(false)

  const nameChanged = name.trim() !== (user?.name.trim() ?? '')

  const saveProfile = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault()
    setNameError('')
    setProfileError('')
    setSaved(false)
    setSavingProfile(true)
    try {
      const updatedUser = await updateProfile(name)
      setName(updatedUser.name)
      setSaved(true)
    } catch (error) {
      const apiNameError = fieldError(error, 'name')
      if (apiNameError) setNameError(apiNameError)
      else setProfileError(errorMessage(error))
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
    deletingRef.current = true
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
      deletingRef.current = false
      setDeleting(false)
    }
  }

  const openDeleteDialog = (event: MouseEvent<HTMLButtonElement>) => {
    deleteTriggerRef.current = event.currentTarget
    dialogInitialFocusSet.current = false
    setDialogOpen(true)
  }

  const closeDeleteDialog = () => {
    if (deletingRef.current) return
    setDialogOpen(false)
    setPassword('')
    setTypedConfirmation('')
    setDeleteError('')
    setPasswordResetKey((key) => key + 1)
    dialogInitialFocusSet.current = false
    const trigger = deleteTriggerRef.current
    if (trigger?.isConnected) window.requestAnimationFrame(() => trigger.focus())
  }

  useEffect(() => {
    if (!dialogOpen || privacyNoticeIsOpen) return
    const dialog = deleteDialogRef.current
    if (!dialog) return

    if (!dialogInitialFocusSet.current) {
      dialog.querySelector<HTMLInputElement>('.settings-delete-password input')?.focus()
      dialogInitialFocusSet.current = true
    }

    const handleKeyDown = (event: KeyboardEvent) => {
      if (event.key === 'Escape') {
        event.preventDefault()
        closeDeleteDialog()
        return
      }

      if (event.key !== 'Tab') return
      const focusable = Array.from(dialog.querySelectorAll<HTMLElement>(
        'a[href], input:not([disabled]), button:not([disabled])',
      ))
      if (focusable.length === 0) return
      const first = focusable[0]
      const last = focusable[focusable.length - 1]

      if (!dialog.contains(document.activeElement)) {
        event.preventDefault()
        const target = event.shiftKey ? last : first
        target.focus()
      } else if (event.shiftKey && document.activeElement === first) {
        event.preventDefault()
        last.focus()
      } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault()
        first.focus()
      }
    }

    document.addEventListener('keydown', handleKeyDown)
    return () => document.removeEventListener('keydown', handleKeyDown)
  }, [dialogOpen, privacyNoticeIsOpen])

  const consentDate = formatDate(user?.privacy_consented_at ?? null)
  const consentSummary = consentDate
    ? `Agreed on ${consentDate} · notice version ${user?.privacy_notice_version ?? 'not recorded'}`
    : `Not recorded · notice version ${user?.privacy_notice_version ?? 'not recorded'}`

  return (
    <div className="settings-page">
      <span className="eyebrow">Settings</span>
      <h1>Settings</h1>
      <p className="lede settings-lede">Manage your profile, privacy and account.</p>

      <div className="settings-cards">
        <section className="card settings-card">
          <div className="settings-card-heading">
            <h2>Profile</h2>
            <p>Update how your name appears in E-TIKA. Your email address can't be changed here.</p>
          </div>
          <form className="settings-form" onSubmit={(event) => void saveProfile(event)}>
            <div className="settings-field">
              <label htmlFor="settings-display-name">Display name</label>
              <input
                id="settings-display-name"
                autoComplete="name"
                maxLength={255}
                value={name}
                aria-invalid={Boolean(nameError)}
                aria-describedby={nameError ? 'settings-name-error' : undefined}
                onChange={(event) => {
                  setName(event.target.value)
                  setNameError('')
                  setProfileError('')
                  setSaved(false)
                }}
                required
              />
              {nameError && <p className="error" id="settings-name-error" role="alert">{nameError}</p>}
            </div>
            <div className="settings-field settings-email-field">
              <label htmlFor="settings-email">
                <span className="settings-email-label">
                  Email address
                  <svg viewBox="0 0 16 16" aria-hidden="true">
                    <rect x="3" y="7" width="10" height="7" rx="1.5" />
                    <path d="M5 7V5a3 3 0 0 1 6 0v2" />
                  </svg>
                </span>
              </label>
              <input id="settings-email" type="email" value={user?.email ?? ''} readOnly aria-readonly="true" />
              <p className="settings-helper">Used to sign in. Contact us if it needs to change.</p>
            </div>
            {profileError && <p className="error" role="alert">{profileError}</p>}
            <div className="settings-form-actions">
              <span className="settings-saved" role="status" aria-live="polite">
                {saved ? 'Saved' : ''}
              </span>
              <button type="submit" disabled={savingProfile || !nameChanged}>
                {savingProfile ? 'Saving…' : 'Save name'}
              </button>
            </div>
          </form>
        </section>

        <section className="card settings-card">
          <div className="settings-card-heading">
            <h2>Privacy and data</h2>
            <p>You control your personal data. Here is what we hold and how to use your rights.</p>
          </div>
          <div className="settings-data-rows">
            <div className="settings-data-row">
              <span className="settings-row-label">Privacy notice</span>
              <PrivacyNoticeLink className="settings-notice-link">Read the privacy notice</PrivacyNoticeLink>
            </div>
            <div className="settings-data-row">
              <span className="settings-row-label">Consent</span>
              <p className="settings-row-value">{consentSummary}</p>
            </div>
            <div className="settings-data-row settings-data-row-your-data">
              <div className="settings-row-copy">
                <span className="settings-row-label">Your data</span>
                <p className="settings-helper">
                  Get a copy of your profile, attempts, reflections, knowledge results and certificates as a file.
                </p>
              </div>
              <div className="settings-row-action">
                <button
                  type="button"
                  className="secondary-btn settings-action-button"
                  onClick={() => void downloadData()}
                  disabled={exporting}
                >
                  {exporting ? 'Preparing download…' : 'Download my data'}
                </button>
                {exportError && <p className="error" role="alert">{exportError}</p>}
              </div>
            </div>
          </div>
          <p className="muted settings-note">
            You can withdraw consent by deleting your account below, or contact {PRIVACY_CONTACT_EMAIL}.
          </p>
        </section>

        <section className="card settings-card danger-zone">
          <div className="settings-card-heading">
            <h2>Delete account</h2>
            <p>
              Deleting your account permanently removes your profile and account-linked training records, feedback and notifications.
              A minimal deletion audit record containing only the account ID and time may be kept. This cannot be undone.
            </p>
          </div>
          <div className="settings-danger-actions">
            <button type="button" className="danger-button" onClick={openDeleteDialog}>
              Delete my account
            </button>
          </div>
        </section>
      </div>

      {dialogOpen && (
        <div className="privacy-modal-backdrop">
          <div
            className="delete-account-dialog card"
            role="dialog"
            aria-modal="true"
            aria-labelledby="delete-account-title"
            aria-describedby="delete-account-description"
            ref={deleteDialogRef}
            tabIndex={-1}
          >
            <h2 id="delete-account-title">Delete your account?</h2>
            <p id="delete-account-description">
              This permanently removes your account and personal training data. This action cannot be undone.
            </p>
            <form onSubmit={(event) => void deletePermanently(event)}>
              <div className="settings-delete-password">
                <PasswordField
                  label="Current password"
                  autoComplete="current-password"
                  value={password}
                  onChange={(event) => setPassword(event.target.value)}
                  resetKey={passwordResetKey}
                />
              </div>
              <label className="settings-field">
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
                  {deleting ? 'Deleting…' : 'Delete permanently'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  )
}
