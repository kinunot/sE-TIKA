import { useEffect, useRef } from 'react'
import { useNavigate } from 'react-router-dom'
import useNotifications from '../hooks/useNotifications'
import type { NotificationType } from '../lib/types'
import Icon, { type IconName } from './Icon'

const TYPE_ICONS: Record<NotificationType, IconName> = {
  milestone_reached: 'trophy',
  certificate_earned: 'medal',
  knowledge_high_score: 'help',
  privacy_notice_updated: 'shield',
}

function relativeTime(value: string): string {
  const elapsedSeconds = Math.max(0, Math.floor((Date.now() - new Date(value).getTime()) / 1000))
  if (!Number.isFinite(elapsedSeconds) || elapsedSeconds < 60) return 'just now'

  const units: [number, Intl.RelativeTimeFormatUnit][] = [
    [60 * 60 * 24 * 365, 'year'],
    [60 * 60 * 24 * 30, 'month'],
    [60 * 60 * 24 * 7, 'week'],
    [60 * 60 * 24, 'day'],
    [60 * 60, 'hour'],
    [60, 'minute'],
  ]
  const formatter = new Intl.RelativeTimeFormat('en', { numeric: 'auto' })
  const [seconds, unit] = units.find(([duration]) => elapsedSeconds >= duration) ?? units[units.length - 1]
  return formatter.format(-Math.floor(elapsedSeconds / seconds), unit)
}

type Props = {
  open: boolean
  onOpenChange: (open: boolean) => void
}

export default function NotificationBell({ open, onOpenChange }: Props) {
  const navigate = useNavigate()
  const { data, isLoading, isError, refetch, markRead, dismiss, actionError } = useNotifications()
  const unreadCount = data?.unread_count ?? 0
  const rootRef = useRef<HTMLDivElement>(null)
  const buttonRef = useRef<HTMLButtonElement>(null)

  useEffect(() => {
    if (!open) return

    const closeOutside = (event: PointerEvent) => {
      if (rootRef.current && !rootRef.current.contains(event.target as Node)) onOpenChange(false)
    }
    const closeOnEscape = (event: KeyboardEvent) => {
      if (event.key !== 'Escape') return
      onOpenChange(false)
      buttonRef.current?.focus()
    }

    document.addEventListener('pointerdown', closeOutside)
    document.addEventListener('keydown', closeOnEscape)
    return () => {
      document.removeEventListener('pointerdown', closeOutside)
      document.removeEventListener('keydown', closeOnEscape)
    }
  }, [open, onOpenChange])

  const visitNotification = (id: number, link: string, isUnread: boolean) => {
    if (isUnread) markRead([id])
    onOpenChange(false)
    navigate(link)
  }

  return (
    <div className="notification-control" ref={rootRef}>
      <button
        ref={buttonRef}
        className="icon-btn header-icon-btn notification-bell-button"
        type="button"
        aria-label={`Notifications, ${unreadCount} unread`}
        aria-haspopup="dialog"
        aria-expanded={open}
        onClick={() => onOpenChange(!open)}
      >
        <Icon name="bell" size={22} />
        {unreadCount > 0 && (
          <span className="notification-count" aria-hidden="true">{unreadCount > 9 ? '9+' : unreadCount}</span>
        )}
      </button>
      {open && (
        <section className="notification-panel" role="dialog" aria-label="Notifications">
          <div className="notification-panel-header">
            <h2>Notifications</h2>
            <button
              type="button"
              className="notification-mark-all"
              disabled={unreadCount === 0}
              onClick={() => markRead()}
            >
              Mark all as read
            </button>
          </div>
          {actionError && <p className="notification-error" role="alert">{actionError}</p>}
          {isLoading ? (
            <div className="notification-skeleton" aria-label="Loading notifications" aria-busy="true">
              {[0, 1, 2].map((item) => <span key={item} />)}
            </div>
          ) : isError ? (
            <div className="notification-empty notification-load-error" role="alert">
              <p>Notifications could not be loaded.</p>
              <button type="button" className="notification-retry" onClick={() => void refetch()}>Retry</button>
            </div>
          ) : data?.data.length ? (
            <ul className="notification-list">
              {data.data.map((notification) => (
                <li
                  className={`notification-item ${notification.read_at === null ? 'unread' : ''}`}
                  key={notification.id}
                >
                  <span className="notification-item-icon">
                    <Icon name={TYPE_ICONS[notification.type]} size={20} />
                  </span>
                  <button
                    type="button"
                    className="notification-item-content"
                    onClick={() => visitNotification(
                      notification.id,
                      notification.link,
                      notification.read_at === null,
                    )}
                  >
                    <strong>{notification.title}</strong>
                    <span className="notification-body">{notification.body}</span>
                    <time dateTime={notification.created_at}>{relativeTime(notification.created_at)}</time>
                  </button>
                  {notification.read_at === null && <span className="notification-unread-dot" aria-label="Unread" />}
                  <button
                    type="button"
                    className="notification-dismiss"
                    aria-label={`Dismiss ${notification.title}`}
                    title="Dismiss notification"
                    onClick={() => dismiss(notification.id)}
                  >
                    <Icon name="x" size={16} />
                  </button>
                </li>
              ))}
            </ul>
          ) : (
            <div className="notification-empty">
              <p>You're all caught up.</p>
              <span>New milestones and certificates will show up here.</span>
            </div>
          )}
        </section>
      )}
    </div>
  )
}
