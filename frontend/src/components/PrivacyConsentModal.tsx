import { useEffect, useRef, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { useAuth } from '../auth/AuthContext'
import { errorMessage } from '../lib/api'
import { PRIVACY_NOTICE_VERSION } from '../content/privacyNotice'
import PrivacyNoticeLink from './PrivacyNoticeLink'
import { usePrivacyModal } from '../context/PrivacyModalContext'

export default function PrivacyConsentModal() {
  const { user, consentToPrivacy, logout } = useAuth()
  const { isOpen: privacyNoticeIsOpen } = usePrivacyModal()
  const navigate = useNavigate()
  const dialogRef = useRef<HTMLDivElement>(null)
  const checkboxRef = useRef<HTMLInputElement>(null)
  const [accepted, setAccepted] = useState(false)
  const [saving, setSaving] = useState(false)
  const [error, setError] = useState('')
  const isOpen = Boolean(user && (
    !user.privacy_consented_at || user.privacy_notice_version !== PRIVACY_NOTICE_VERSION
  ))

  useEffect(() => {
    if (isOpen) checkboxRef.current?.focus()
  }, [isOpen])

  useEffect(() => {
    if (!isOpen || privacyNoticeIsOpen) return

    const trapFocus = (event: KeyboardEvent) => {
      if (event.key !== 'Tab' || !dialogRef.current) return
      const focusable = Array.from(dialogRef.current.querySelectorAll<HTMLElement>(
        'a[href], input:not([disabled]), button:not([disabled])',
      ))
      if (focusable.length === 0) return
      const first = focusable[0]
      const last = focusable[focusable.length - 1]

      if (!dialogRef.current.contains(document.activeElement)) {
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

    document.addEventListener('keydown', trapFocus)
    return () => document.removeEventListener('keydown', trapFocus)
  }, [isOpen, privacyNoticeIsOpen])

  if (!isOpen) return null

  const agree = async () => {
    setSaving(true)
    setError('')
    try {
      await consentToPrivacy()
    } catch (reason) {
      setError(errorMessage(reason))
    } finally {
      setSaving(false)
    }
  }

  const signOut = async () => {
    setError('')
    try {
      await logout()
      navigate('/login', { replace: true })
    } catch (reason) {
      setError(errorMessage(reason))
    }
  }

  return (
    <div className="privacy-modal-backdrop">
      <div
        className="privacy-modal card"
        role="dialog"
        aria-modal="true"
        aria-labelledby="privacy-consent-title"
        aria-describedby="privacy-consent-description"
        ref={dialogRef}
      >
        <span className="eyebrow">Privacy update</span>
        <h2 id="privacy-consent-title">Please review the privacy notice</h2>
        <p id="privacy-consent-description">
          Review the notice before continuing to use your account.
        </p>
        <PrivacyNoticeLink>Read the privacy notice</PrivacyNoticeLink>
        <label className="privacy-consent-check">
          <input
            ref={checkboxRef}
            type="checkbox"
            checked={accepted}
            onChange={(event) => setAccepted(event.target.checked)}
          />
          <span>I have read the privacy notice and I freely and knowingly agree to the processing of my personal data as described.</span>
        </label>
        {error && <p className="error" role="alert">{error}</p>}
        <div className="privacy-modal-actions">
          <button type="button" onClick={agree} disabled={!accepted || saving}>
            {saving ? 'Saving...' : 'I agree and continue'}
          </button>
          <button type="button" className="secondary-btn" onClick={() => void signOut()} disabled={saving}>
            Sign out
          </button>
        </div>
      </div>
    </div>
  )
}
