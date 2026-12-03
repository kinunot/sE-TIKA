import { useCallback, useEffect, useMemo, useRef, useState, type KeyboardEvent } from 'react'
import { Link, NavLink, Outlet, useLocation, useNavigate } from 'react-router-dom'
import { useAuth } from '../auth/AuthContext'
import Icon, { type IconName } from './Icon'
import { api, errorMessage } from '../lib/api'

const items: { to: string; label: string; icon: IconName }[] = [
  { to: '/admin/dashboard', label: 'Dashboard', icon: 'dashboard' },
  { to: '/admin/users', label: 'User Management', icon: 'users' },
  { to: '/admin/scenarios', label: 'Scenario Management', icon: 'layers' },
  { to: '/admin/knowledge', label: 'Knowledge Checks', icon: 'help' },
  { to: '/admin/records', label: 'Training Records', icon: 'clipboardList' },
  { to: '/admin/reflections', label: 'Reflections', icon: 'notebookPen' },
  { to: '/admin/achievements', label: 'Achievements', icon: 'trophy' },
  { to: '/admin/reports', label: 'Reports & Analytics', icon: 'barChart' },
  { to: '/admin/feedback', label: 'Feedback', icon: 'inbox' },
  { to: '/admin/audit-logs', label: 'Audit Log', icon: 'history' },
]

type SearchItem = { id: number; title: string; description: string; url: string }
type SearchGroup = { key: string; label: string; items: SearchItem[] }
type SearchResponse = Record<'trainees' | 'scenarios' | 'modules' | 'knowledge_questions' | 'feedback', SearchItem[]>
type AdminNotification = {
  id: string
  title: string
  description: string
  created_at: string | null
  url: string
  unread: boolean
}
type NotificationResponse = { unread_count: number; items: AdminNotification[] }

const searchGroups: { key: keyof SearchResponse; label: string }[] = [
  { key: 'trainees', label: 'Trainees' },
  { key: 'scenarios', label: 'Scenarios' },
  { key: 'modules', label: 'Modules' },
  { key: 'knowledge_questions', label: 'Knowledge questions' },
  { key: 'feedback', label: 'Feedback' },
]

function relativeTime(value: string | null): string {
  if (!value) return ''
  const timestamp = new Date(value).getTime()
  if (!Number.isFinite(timestamp)) return ''
  const elapsedSeconds = Math.min(0, Math.round((timestamp - Date.now()) / 1000))
  const formatter = new Intl.RelativeTimeFormat(undefined, { numeric: 'auto' })
  if (Math.abs(elapsedSeconds) < 60) return formatter.format(Math.round(elapsedSeconds), 'second')
  if (Math.abs(elapsedSeconds) < 3600) return formatter.format(Math.round(elapsedSeconds / 60), 'minute')
  if (Math.abs(elapsedSeconds) < 86400) return formatter.format(Math.round(elapsedSeconds / 3600), 'hour')
  return formatter.format(Math.round(elapsedSeconds / 86400), 'day')
}

export default function AdminLayout() {
  const { user, logout } = useAuth()
  const navigate = useNavigate()
  const { pathname } = useLocation()
  const [collapsed, setCollapsed] = useState(() => localStorage.getItem('etika-admin-sidebar-collapsed') === 'true')
  const [mobileOpen, setMobileOpen] = useState(false)
  const [query, setQuery] = useState('')
  const [debouncedQuery, setDebouncedQuery] = useState('')
  const [searchOpen, setSearchOpen] = useState(false)
  const [searchResults, setSearchResults] = useState<SearchResponse | null>(null)
  const [resultsForQuery, setResultsForQuery] = useState('')
  const [searchError, setSearchError] = useState('')
  const [activeSearchIndex, setActiveSearchIndex] = useState(-1)
  const [notifications, setNotifications] = useState<AdminNotification[]>([])
  const [unreadCount, setUnreadCount] = useState(0)
  const [notificationsOpen, setNotificationsOpen] = useState(false)
  const [notificationsError, setNotificationsError] = useState('')
  const [profileOpen, setProfileOpen] = useState(false)
  const [shellError, setShellError] = useState('')

  const searchRef = useRef<HTMLDivElement>(null)
  const searchInputRef = useRef<HTMLInputElement>(null)
  const sidebarRef = useRef<HTMLElement>(null)
  const burgerRef = useRef<HTMLButtonElement>(null)
  const notificationRef = useRef<HTMLDivElement>(null)
  const notificationButtonRef = useRef<HTMLButtonElement>(null)
  const profileRef = useRef<HTMLDivElement>(null)
  const profileButtonRef = useRef<HTMLButtonElement>(null)

  const current = items.find((item) => pathname.startsWith(item.to))?.label
    ?? (pathname.startsWith('/admin/settings') ? 'System Settings' : 'Dashboard')

  const groups = useMemo<SearchGroup[]>(() => searchGroups.map(({ key, label }) => ({
    key,
    label,
    items: searchResults?.[key] ?? [],
  })), [searchResults])
  const flatResults = useMemo(() => groups.flatMap((group) => group.items), [groups])
  const searching = query.trim().length >= 2
    && (query.trim() !== debouncedQuery || resultsForQuery !== debouncedQuery)

  useEffect(() => {
    localStorage.setItem('etika-admin-sidebar-collapsed', String(collapsed))
  }, [collapsed])

  useEffect(() => {
    if (mobileOpen) sidebarRef.current?.querySelector('a')?.focus()
  }, [mobileOpen])

  useEffect(() => {
    const timer = window.setTimeout(() => setDebouncedQuery(query.trim()), 250)
    return () => window.clearTimeout(timer)
  }, [query])

  useEffect(() => {
    if (debouncedQuery.length < 2) return
    let active = true
    api.get<SearchResponse>('/admin/search', { params: { q: debouncedQuery } })
      .then((response) => {
        if (!active) return
        setSearchResults(response.data)
        setResultsForQuery(debouncedQuery)
        setSearchError('')
        setActiveSearchIndex(-1)
      })
      .catch((cause: unknown) => {
        if (!active) return
        setSearchResults(null)
        setResultsForQuery(debouncedQuery)
        setSearchError(errorMessage(cause))
      })
    return () => { active = false }
  }, [debouncedQuery])

  const loadNotifications = useCallback(async () => {
    setNotificationsError('')
    try {
      const response = await api.get<NotificationResponse>('/admin/notifications')
      setNotifications(response.data.items)
      setUnreadCount(response.data.unread_count)
    } catch (cause) {
      setNotificationsError(errorMessage(cause))
    }
  }, [])

  useEffect(() => {
    const initialLoad = window.setTimeout(() => { void loadNotifications() }, 0)
    const interval = window.setInterval(() => { void loadNotifications() }, 60_000)
    return () => {
      window.clearTimeout(initialLoad)
      window.clearInterval(interval)
    }
  }, [loadNotifications])

  useEffect(() => {
    const onPointerDown = (event: PointerEvent) => {
      const target = event.target as Node
      if (!searchRef.current?.contains(target)) setSearchOpen(false)
      if (!notificationRef.current?.contains(target)) setNotificationsOpen(false)
      if (!profileRef.current?.contains(target)) setProfileOpen(false)
    }
    document.addEventListener('pointerdown', onPointerDown)
    return () => document.removeEventListener('pointerdown', onPointerDown)
  }, [])

  const signOut = async () => {
    setShellError('')
    try {
      await logout()
      navigate('/login')
    } catch (cause) {
      setShellError(errorMessage(cause))
    }
  }

  const handleSearchKeyDown = (event: KeyboardEvent<HTMLInputElement>) => {
    if (event.key === 'ArrowDown' && flatResults.length > 0) {
      event.preventDefault()
      setActiveSearchIndex((index) => (index + 1) % flatResults.length)
    } else if (event.key === 'ArrowUp' && flatResults.length > 0) {
      event.preventDefault()
      setActiveSearchIndex((index) => (index <= 0 ? flatResults.length - 1 : index - 1))
    } else if (event.key === 'Enter' && activeSearchIndex >= 0) {
      event.preventDefault()
      const result = flatResults[activeSearchIndex]
      if (result) {
        setSearchOpen(false)
        setQuery('')
        navigate(result.url)
      }
    } else if (event.key === 'Escape') {
      setSearchOpen(false)
      setActiveSearchIndex(-1)
      searchInputRef.current?.focus()
    }
  }

  const markAllRead = async () => {
    setNotificationsError('')
    try {
      await api.post('/admin/notifications/read')
      await loadNotifications()
    } catch (cause) {
      setNotificationsError(errorMessage(cause))
    }
  }

  const toggleSidebar = () => {
    if (window.matchMedia('(max-width: 700px)').matches) {
      setMobileOpen((value) => !value)
    } else {
      setCollapsed((value) => !value)
    }
  }

  const closeMobileMenu = () => {
    setMobileOpen(false)
    window.setTimeout(() => burgerRef.current?.focus(), 0)
  }

  const closeMobileMenuOnEscape = (event: KeyboardEvent<HTMLElement>) => {
    if (event.key === 'Escape' && mobileOpen) closeMobileMenu()
  }

  const closeProfileOnEscape = (event: KeyboardEvent<HTMLDivElement>) => {
    if (event.key === 'Escape') {
      setProfileOpen(false)
      profileButtonRef.current?.focus()
    }
  }

  const closeNotificationsOnEscape = (event: KeyboardEvent<HTMLDivElement>) => {
    if (event.key === 'Escape') {
      setNotificationsOpen(false)
      notificationButtonRef.current?.focus()
    }
  }

  const openNotifications = () => {
    setNotificationsOpen((value) => !value)
    if (!notificationsOpen) void loadNotifications()
  }

  return (
    <div className={`admin-app${collapsed ? ' admin-app-collapsed' : ''}`}>
      <header className="admin-header">
        <button ref={burgerRef} className="admin-burger" type="button" aria-label="Toggle sidebar"
          aria-expanded={mobileOpen || !collapsed} onClick={toggleSidebar}>
          <Icon name="menu" size={22} />
        </button>
        <Link className="admin-brand" to="/admin/dashboard" aria-label="E-TIKA Police dashboard">
          <Icon name="shield" size={23} /><strong>E-TIKA POLICE</strong>
        </Link>
        <div className="admin-crumb" aria-label="Breadcrumb">
          <span>Administration</span><b aria-hidden="true">/</b><strong>{current}</strong>
        </div>

        <div className="admin-header-search" ref={searchRef}>
          <Icon name="search" size={19} />
          <input
            ref={searchInputRef}
            type="search"
            role="combobox"
            aria-label="Search admin records"
            aria-autocomplete="list"
            aria-expanded={searchOpen}
            aria-controls="admin-search-results"
            aria-activedescendant={activeSearchIndex >= 0 ? `admin-search-result-${activeSearchIndex}` : undefined}
            placeholder="Search trainees, scenarios..."
            value={query}
            onFocus={() => setSearchOpen(true)}
            onChange={(event) => {
              setQuery(event.target.value)
              setSearchOpen(true)
              setActiveSearchIndex(-1)
            }}
            onKeyDown={handleSearchKeyDown}
          />
          {searchOpen && query.trim().length > 0 && (
            <div className="admin-search-dropdown" id="admin-search-results" role="listbox" aria-label="Search results">
              {query.trim().length < 2 ? (
                <p className="admin-dropdown-hint">Enter at least 2 characters.</p>
              ) : searching ? (
                <p className="admin-dropdown-hint" role="status">Searching…</p>
              ) : searchError ? (
                <p className="admin-dropdown-error" role="alert">{searchError}</p>
              ) : flatResults.length === 0 ? (
                <p className="admin-dropdown-hint" role="status">No results</p>
              ) : (
                <div className="admin-search-groups">
                  {groups.filter((group) => group.items.length > 0).map((group) => (
                    <section key={group.key} role="group" aria-label={group.label}>
                      <h2>{group.label}</h2>
                      {group.items.map((result) => {
                        const index = flatResults.indexOf(result)
                        return (
                          <Link
                            key={`${group.key}-${result.id}`}
                            id={`admin-search-result-${index}`}
                            role="option"
                            aria-selected={index === activeSearchIndex}
                            className={index === activeSearchIndex ? 'active' : ''}
                            to={result.url}
                            onClick={() => { setSearchOpen(false); setQuery('') }}
                          >
                            <strong>{result.title}</strong>
                            <span>{result.description}</span>
                          </Link>
                        )
                      })}
                    </section>
                  ))}
                </div>
              )}
            </div>
          )}
        </div>

        <div className="admin-header-menu" ref={notificationRef} onKeyDown={closeNotificationsOnEscape}>
          <button ref={notificationButtonRef} className="admin-header-icon" type="button"
            aria-label={`Notifications, ${unreadCount} unread`}
            aria-expanded={notificationsOpen} aria-haspopup="true"
            onClick={openNotifications}>
            <Icon name="bell" size={21} />
            {unreadCount > 0 && <span className="admin-unread-badge" aria-hidden="true">{unreadCount > 9 ? '9+' : unreadCount}</span>}
          </button>
          {notificationsOpen && (
            <div className="admin-popover admin-notifications-popover" role="region" aria-label="Admin notifications">
              <div className="admin-popover-heading">
                <strong>Notifications</strong>
                <button type="button" className="admin-text-button" disabled={unreadCount === 0} onClick={() => void markAllRead()}>
                  Mark all as read
                </button>
              </div>
              {notificationsError && <p className="admin-dropdown-error" role="alert">{notificationsError}</p>}
              <div className="admin-notification-list">
                {notifications.length === 0 ? <p className="admin-dropdown-hint">No notifications</p> : notifications.map((item) => (
                  <Link key={item.id} className={`admin-notification-item${item.unread ? ' unread' : ''}`}
                    to={item.url} onClick={() => setNotificationsOpen(false)}>
                    <span className="admin-notification-dot" aria-hidden="true" />
                    <span className="admin-notification-copy">
                      <strong>{item.title}</strong><span>{item.description}</span>
                      <time dateTime={item.created_at ?? undefined}>{relativeTime(item.created_at)}</time>
                    </span>
                  </Link>
                ))}
              </div>
            </div>
          )}
        </div>

        <div className="admin-header-menu admin-profile-menu" ref={profileRef} onKeyDown={closeProfileOnEscape}>
          <button ref={profileButtonRef} className="admin-profile-button" type="button"
            aria-label={`Admin profile menu, ${user?.name ?? 'Administrator'}`}
            aria-haspopup="menu" aria-expanded={profileOpen}
            onClick={() => setProfileOpen((value) => !value)}>
            <span className="admin-profile-avatar">{user?.initials ?? user?.name?.slice(0, 1) ?? 'A'}</span>
            <span className="admin-profile-name">{user?.name}</span>
            <Icon name="chevronDown" size={16} />
          </button>
          {profileOpen && (
            <div className="admin-popover admin-profile-popover" role="menu" aria-label="Admin profile menu">
              <div className="admin-profile-summary">
                <span className="admin-profile-avatar">{user?.initials ?? user?.name?.slice(0, 1) ?? 'A'}</span>
                <span><strong>{user?.name}</strong><small>{user?.role ?? 'Administrator'}</small></span>
              </div>
              <Link role="menuitem" to="/admin/settings" onClick={() => setProfileOpen(false)}>
                <Icon name="sliders" size={18} />System Settings
              </Link>
              <Link role="menuitem" to="/admin/settings#change-password" onClick={() => setProfileOpen(false)}>
                <Icon name="keyRound" size={18} />Change password
              </Link>
              <button role="menuitem" type="button" onClick={() => { setProfileOpen(false); void signOut() }}>
                <Icon name="logOut" size={18} />Logout
              </button>
            </div>
          )}
        </div>
      </header>

      <div className="admin-shell">
        {mobileOpen && <button className="admin-overlay" type="button" aria-label="Close menu"
          onClick={closeMobileMenu} />}
        <aside ref={sidebarRef} onKeyDown={closeMobileMenuOnEscape}
          className={`admin-sidebar${collapsed ? ' collapsed' : ''}${mobileOpen ? ' open' : ''}`}>
          <nav aria-label="Administrator navigation">
            {items.map((item) => (
              <NavLink key={item.to} to={item.to} title={collapsed ? item.label : undefined}
                aria-label={item.label} onClick={() => { if (mobileOpen) closeMobileMenu() }}>
                <Icon name={item.icon} size={20} /><span>{item.label}</span>
              </NavLink>
            ))}
          </nav>
          <button className="admin-sidebar-logout" type="button" title={collapsed ? 'Logout' : undefined} onClick={() => void signOut()}>
            <Icon name="doorExit" size={20} /><span>Logout</span>
          </button>
        </aside>
        <main className="admin-main">
          {shellError && <p className="admin-shell-error" role="alert">{shellError}</p>}
          <Outlet />
        </main>
      </div>
    </div>
  )
}
