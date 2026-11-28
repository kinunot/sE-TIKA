import { useCallback, useEffect, useState } from 'react'

const SIDEBAR_HIDDEN_KEY = 'etika.sidebar.hidden'
const SIDEBAR_COMPACT_KEY = 'etika.sidebar.compact'
const SIDEBAR_WIDTH = 300
const SIDEBAR_COMPACT_WIDTH = 80

function readPreference(key: string) {
  try {
    return window.localStorage.getItem(key) === 'true'
  } catch {
    return false
  }
}

export type SidebarState = {
  hidden: boolean
  compact: boolean
  isMobile: boolean
  mobileOpen: boolean
  widthPx: number
  toggle: () => void
  show: () => void
  hide: () => void
  toggleCompact: () => void
  openMobile: () => void
  closeMobile: () => void
}

export function useSidebar(): SidebarState {
  const [hidden, setHidden] = useState(() => readPreference(SIDEBAR_HIDDEN_KEY))
  const [compact, setCompact] = useState(() => readPreference(SIDEBAR_COMPACT_KEY))
  const [isMobile, setIsMobile] = useState(
    () => typeof window !== 'undefined' && window.matchMedia('(max-width: 767px)').matches,
  )
  const [mobileOpen, setMobileOpen] = useState(false)

  useEffect(() => {
    const media = window.matchMedia('(max-width: 767px)')
    const update = () => {
      setIsMobile(media.matches)
      if (!media.matches) setMobileOpen(false)
    }
    media.addEventListener('change', update)
    return () => media.removeEventListener('change', update)
  }, [])

  useEffect(() => {
    if (isMobile) return
    try {
      window.localStorage.setItem(SIDEBAR_HIDDEN_KEY, String(hidden))
    } catch {
      // The preference remains in memory when storage is unavailable.
    }
  }, [hidden, isMobile])

  useEffect(() => {
    if (isMobile) return
    try {
      window.localStorage.setItem(SIDEBAR_COMPACT_KEY, String(compact))
    } catch {
      // The preference remains in memory when storage is unavailable.
    }
  }, [compact, isMobile])

  const toggle = useCallback(() => {
    if (!isMobile) setHidden((value) => !value)
  }, [isMobile])

  const show = useCallback(() => {
    if (!isMobile) setHidden(false)
  }, [isMobile])

  const hide = useCallback(() => {
    if (!isMobile) setHidden(true)
  }, [isMobile])

  const toggleCompact = useCallback(() => {
    if (!isMobile && !hidden) setCompact((value) => !value)
  }, [hidden, isMobile])

  const openMobile = useCallback(() => {
    if (isMobile) setMobileOpen(true)
  }, [isMobile])

  const closeMobile = useCallback(() => setMobileOpen(false), [])

  return {
    hidden,
    compact,
    toggle,
    show,
    hide,
    toggleCompact,
    isMobile,
    mobileOpen,
    openMobile,
    closeMobile,
    widthPx: isMobile ? 0 : hidden ? 0 : compact ? SIDEBAR_COMPACT_WIDTH : SIDEBAR_WIDTH,
  }
}
