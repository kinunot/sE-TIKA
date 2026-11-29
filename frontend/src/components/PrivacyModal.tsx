import { useEffect, useRef, useState } from 'react'
import { createPortal } from 'react-dom'
import Icon from './Icon'
import PrivacyNoticeContent from './PrivacyNoticeContent'
import { usePrivacyModal } from '../context/PrivacyModalContext'
import { PRIVACY_LAST_UPDATED, PRIVACY_NOTICE_VERSION } from '../content/privacyNotice'

export default function PrivacyModal() {
  const { isOpen } = usePrivacyModal()
  return isOpen ? <PrivacyNoticeDialog /> : null
}

function PrivacyNoticeDialog() {
  const { close } = usePrivacyModal()
  const closeButtonRef = useRef<HTMLButtonElement>(null)
  const bodyRef = useRef<HTMLDivElement>(null)
  const [hasScrolled, setHasScrolled] = useState(false)

  useEffect(() => {
    const bodyOverflow = document.body.style.overflow
    const scrollContainers = Array.from(
      document.querySelectorAll<HTMLElement>('.main, .auth-page'),
    ).map((element) => ({
      element,
      overflowY: element.style.overflowY,
      scrollTop: element.scrollTop,
    }))

    document.body.style.overflow = 'hidden'
    scrollContainers.forEach(({ element }) => {
      element.style.overflowY = 'hidden'
    })
    bodyRef.current?.scrollTo({ top: 0 })
    closeButtonRef.current?.focus()

    const handleKeyDown = (event: KeyboardEvent) => {
      if (event.key === 'Escape') {
        event.preventDefault()
        close()
        return
      }

      if (event.key !== 'Tab') return
      const dialog = document.getElementById('privacy-notice-dialog')
      if (!dialog) return

      const focusable = Array.from(dialog.querySelectorAll<HTMLElement>(
        'a[href], button:not([disabled]), input:not([disabled]), [tabindex]:not([tabindex="-1"])',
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
    return () => {
      document.body.style.overflow = bodyOverflow
      scrollContainers.forEach(({ element, overflowY, scrollTop }) => {
        element.style.overflowY = overflowY
        element.scrollTop = scrollTop
      })
      document.removeEventListener('keydown', handleKeyDown)
    }
  }, [close])

  return createPortal(
    <div
      className="privacy-notice-backdrop"
      onMouseDown={(event) => {
        if (event.target === event.currentTarget) close()
      }}
    >
      <section
        className="privacy-notice-dialog"
        id="privacy-notice-dialog"
        role="dialog"
        aria-modal="true"
        aria-labelledby="privacy-notice-title"
      >
        <header className="privacy-notice-header">
          <div>
            <h2 id="privacy-notice-title">Privacy notice</h2>
            <p>Version {PRIVACY_NOTICE_VERSION} · Last updated {PRIVACY_LAST_UPDATED}</p>
          </div>
          <button
            ref={closeButtonRef}
            type="button"
            className="privacy-notice-x"
            aria-label="Close privacy notice"
            onClick={close}
          >
            <Icon name="x" size={20} />
          </button>
        </header>
        <div
          className={`privacy-notice-body${hasScrolled ? ' has-scroll' : ''}`}
          ref={bodyRef}
          onScroll={(event) => setHasScrolled(event.currentTarget.scrollTop > 0)}
        >
          <PrivacyNoticeContent />
        </div>
        <footer className="privacy-notice-footer">
          <p>Research prototype · Not an official PNP system.</p>
          <button type="button" onClick={close}>Close</button>
        </footer>
      </section>
    </div>,
    document.body,
  )
}
