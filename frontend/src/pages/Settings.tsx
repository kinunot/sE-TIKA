import { useEffect, useRef, useState, type FormEvent, type MouseEvent } from 'react'
import { useNavigate } from 'react-router-dom'
import { useAuth } from '../auth/AuthContext'
import PasswordField from '../components/PasswordField'
import PrivacyNoticeLink from '../components/PrivacyNoticeLink'
import { usePrivacyModal } from '../context/PrivacyModalContext'
import { downloadMyData, errorMessage } from '../lib/api'
import { PRIVACY_CONTACT_EMAIL } from '../content/privacyNotice'
import { useT } from '../i18n/LanguageContext'

function formatDate(value: string | null, locale: string) {
  if (!value) return null
  return new Intl.DateTimeFormat(locale, { dateStyle: 'long' }).format(new Date(value))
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
  const { language, setLanguage, t, locale } = useT()
  const { isOpen: privacyNoticeIsOpen } = usePrivacyModal()
  const navigate = useNavigate()
  const [name, setName] = useState(user?.name ?? '')
  const [nameError, setNameError] = useState('')
  const [profileError, setProfileError] = useState('')
  const [saved, setSaved] = useState(false)
  const [languageSaved, setLanguageSaved] = useState(false)
  const [savingLanguage, setSavingLanguage] = useState(false)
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

  const saveLanguage = async (next: 'en' | 'tl') => {
    setSavingLanguage(true)
    setLanguageSaved(false)
    setLanguage(next)
    try {
      await updateProfile(name, next)
      setLanguageSaved(true)
    } catch (error) {
      setProfileError(errorMessage(error))
    } finally {
      setSavingLanguage(false)
    }
  }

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
        state: { message: t('settings_deleted_message') },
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

  const consentDate = formatDate(user?.privacy_consented_at ?? null, locale)
  const consentSummary = consentDate
    ? t('settings_consent_agreed', { date: consentDate, version: user?.privacy_notice_version ?? 'not recorded' })
    : t('settings_consent_not_recorded', { version: user?.privacy_notice_version ?? 'not recorded' })

  return (
    <div className="settings-page">
      <span className="eyebrow">{t('settings_title')}</span>
      <h1>{t('settings_title')}</h1>
      <p className="lede settings-lede">{t('settings_lede')}</p>

      <div className="settings-cards">
        <section className="card settings-card">
          <div className="settings-card-heading">
            <h2>{t('settings_language_title')}</h2>
            <p>{t('settings_language_lede')}</p>
          </div>
          <fieldset className="settings-language-control" disabled={savingLanguage}>
            <legend className="settings-field">{t('settings_language_title')}</legend>
            <label>
              <input
                type="radio"
                name="language"
                value="en"
                checked={language === 'en'}
                onChange={() => void saveLanguage('en')}
              />
              <span>{t('language_english')}</span>
            </label>
            <label>
              <input
                type="radio"
                name="language"
                value="tl"
                checked={language === 'tl'}
                onChange={() => void saveLanguage('tl')}
              />
              <span>{t('language_tagalog')}</span>
            </label>
          </fieldset>
          <p className="settings-saved" role="status" aria-live="polite">
            {savingLanguage ? t('settings_language_saving') : languageSaved ? t('settings_language_success') : ''}
          </p>
        </section>

        <section className="card settings-card">
          <div className="settings-card-heading">
            <h2>{t('settings_profile_title')}</h2>
            <p>{t('settings_profile_lede')}</p>
          </div>
          <form className="settings-form" onSubmit={(event) => void saveProfile(event)}>
            <div className="settings-field">
              <label htmlFor="settings-display-name">{t('settings_display_name')}</label>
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
                  {t('settings_email')}
                  <svg viewBox="0 0 16 16" aria-hidden="true">
                    <rect x="3" y="7" width="10" height="7" rx="1.5" />
                    <path d="M5 7V5a3 3 0 0 1 6 0v2" />
                  </svg>
                </span>
              </label>
              <input id="settings-email" type="email" value={user?.email ?? ''} readOnly aria-readonly="true" />
              <p className="settings-helper">{t('settings_email_help')}</p>
            </div>
            {profileError && <p className="error" role="alert">{profileError}</p>}
            <div className="settings-form-actions">
              <span className="settings-saved" role="status" aria-live="polite">
                {saved ? t('common_saved') : ''}
              </span>
              <button type="submit" disabled={savingProfile || !nameChanged}>
                {savingProfile ? t('common_saving') : t('settings_save_name')}
              </button>
            </div>
          </form>
        </section>

        <section className="card settings-card">
          <div className="settings-card-heading">
            <h2>{t('settings_privacy_title')}</h2>
            <p>{t('settings_privacy_lede')}</p>
          </div>
          <div className="settings-data-rows">
            <div className="settings-data-row">
              <span className="settings-row-label">{t('settings_privacy_notice')}</span>
              <PrivacyNoticeLink className="settings-notice-link">{t('settings_read_privacy')}</PrivacyNoticeLink>
            </div>
            <div className="settings-data-row">
              <span className="settings-row-label">{t('settings_consent')}</span>
              <p className="settings-row-value">{consentSummary}</p>
            </div>
            <div className="settings-data-row settings-data-row-your-data">
              <div className="settings-row-copy">
                <span className="settings-row-label">{t('settings_your_data')}</span>
                <p className="settings-helper">{t('settings_export_help')}</p>
              </div>
              <div className="settings-row-action">
                <button
                  type="button"
                  className="secondary-btn settings-action-button"
                  onClick={() => void downloadData()}
                  disabled={exporting}
                >
                  {exporting ? t('settings_prepare_download') : t('settings_download')}
                </button>
                {exportError && <p className="error" role="alert">{exportError}</p>}
              </div>
            </div>
          </div>
          <p className="muted settings-note">
            {t('settings_withdraw_note', { email: PRIVACY_CONTACT_EMAIL })}
          </p>
        </section>

        <section className="card settings-card danger-zone">
          <div className="settings-card-heading">
            <h2>{t('settings_delete_title')}</h2>
            <p>{t('settings_delete_lede')}</p>
          </div>
          <div className="settings-danger-actions">
            <button type="button" className="danger-button" onClick={openDeleteDialog}>
              {t('settings_delete_action')}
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
            <h2 id="delete-account-title">{t('settings_delete_confirm_title')}</h2>
            <p id="delete-account-description">{t('settings_delete_confirm_text')}</p>
            <form onSubmit={(event) => void deletePermanently(event)}>
              <div className="settings-delete-password">
                <PasswordField
                  label={t('settings_current_password')}
                  autoComplete="current-password"
                  value={password}
                  onChange={(event) => setPassword(event.target.value)}
                  resetKey={passwordResetKey}
                />
              </div>
              <label className="settings-field">
                {t('settings_type_delete')}
                <input
                  autoComplete="off"
                  value={typedConfirmation}
                  onChange={(event) => setTypedConfirmation(event.target.value)}
                />
              </label>
              {deleteError && <p className="error" role="alert">{deleteError}</p>}
              <div className="delete-dialog-actions">
                <button type="button" className="secondary-btn" onClick={closeDeleteDialog} disabled={deleting}>
                  {t('common_cancel')}
                </button>
                <button
                  type="submit"
                  className="danger-button"
                  disabled={deleting || password.length === 0 || typedConfirmation !== 'DELETE'}
                >
                  {deleting ? t('settings_deleting') : t('settings_delete_permanently')}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  )
}
