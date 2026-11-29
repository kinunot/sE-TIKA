import type { MouseEvent, ReactNode } from 'react'
import { usePrivacyModal } from '../context/PrivacyModalContext'

export default function PrivacyNoticeLink({
  children,
  className,
}: {
  children: ReactNode
  className?: string
}) {
  const { open } = usePrivacyModal()

  const handleClick = (event: MouseEvent<HTMLAnchorElement>) => {
    if (
      event.button !== 0 ||
      event.metaKey ||
      event.ctrlKey ||
      event.shiftKey ||
      event.altKey
    ) return

    event.preventDefault()
    open(event.currentTarget)
  }

  return <a href="/privacy" className={className} onClick={handleClick}>{children}</a>
}
