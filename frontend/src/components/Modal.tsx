import { useEffect, useId, useRef } from 'react'
import { createPortal } from 'react-dom'
import Icon from './Icon'

type ModalProps = {
  title: string
  children: React.ReactNode
  footer: React.ReactNode
  onClose: () => void
  dirty?: boolean
  maxWidth?: number
}

export default function Modal({
  title,
  children,
  footer,
  onClose,
  dirty = false,
  maxWidth = 560,
}: ModalProps) {
  const titleId = useId()
  const dialogRef = useRef<HTMLElement>(null)
  const onCloseRef = useRef(onClose)
  const dirtyRef = useRef(dirty)

  useEffect(() => {
    onCloseRef.current = onClose
    dirtyRef.current = dirty
  }, [onClose, dirty])

  useEffect(() => {
    const previouslyFocused = document.activeElement instanceof HTMLElement
      ? document.activeElement
      : null
    const previousBodyOverflow = document.body.style.overflow
    document.body.style.overflow = 'hidden'

    const focusableElements = () => Array.from(
      dialogRef.current?.querySelectorAll<HTMLElement>(
        'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])',
      ) ?? [],
    ).filter((element) => element.getClientRects().length > 0)

    const firstFocusable = focusableElements()[0]
    if (firstFocusable) firstFocusable.focus()
    else dialogRef.current?.focus()

    const requestClose = () => {
      if (dirtyRef.current && !window.confirm('Discard your unsaved changes?')) return
      onCloseRef.current()
    }

    const handleKeyDown = (event: KeyboardEvent) => {
      if (event.key === 'Escape') {
        event.preventDefault()
        requestClose()
        return
      }

      if (event.key !== 'Tab') return
      const focusable = focusableElements()
      if (focusable.length === 0) {
        event.preventDefault()
        dialogRef.current?.focus()
        return
      }

      const first = focusable[0]
      const last = focusable[focusable.length - 1]
      if (!dialogRef.current?.contains(document.activeElement)) {
        event.preventDefault()
        ;(event.shiftKey ? last : first).focus()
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
      document.body.style.overflow = previousBodyOverflow
      document.removeEventListener('keydown', handleKeyDown)
      if (previouslyFocused?.isConnected) previouslyFocused.focus()
    }
  }, [])

  const requestClose = () => {
    if (dirty && !window.confirm('Discard your unsaved changes?')) return
    onClose()
  }

  return createPortal(
    <div
      className="shared-modal-backdrop"
      onClick={(event) => {
        if (event.target === event.currentTarget) requestClose()
      }}
    >
      <section
        ref={dialogRef}
        className="shared-modal-dialog"
        role="dialog"
        aria-modal="true"
        aria-labelledby={titleId}
        tabIndex={-1}
        style={{ '--modal-max-width': `${maxWidth}px` } as React.CSSProperties}
      >
        <header className="shared-modal-header">
          <h2 id={titleId}>{title}</h2>
          <button
            type="button"
            className="shared-modal-close"
            aria-label="Close dialog"
            onClick={requestClose}
          >
            <Icon name="x" size={20} />
          </button>
        </header>
        <div className="shared-modal-body">{children}</div>
        <footer className="shared-modal-footer">{footer}</footer>
      </section>
    </div>,
    document.body,
  )
}
