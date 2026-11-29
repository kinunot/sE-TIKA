import { useEffect, useRef, useState, type CSSProperties } from 'react'
import { Link, NavLink, Outlet, useLocation, useNavigate } from 'react-router-dom'
import { useAuth } from '../auth/AuthContext'
import { useSidebar } from '../hooks/useSidebar'
import Icon, { type IconName } from './Icon'
import SearchBox from './SearchBox'
import PrivacyConsentModal from './PrivacyConsentModal'
import PrivacyNoticeLink from './PrivacyNoticeLink'
import NotificationBell from './NotificationBell'

const GROUPS: { label?: string; items: { to: string; label: string; icon: IconName; end?: boolean }[] }[] = [
  { items: [{ to: '/', label: 'Dashboard', icon: 'dashboard', end: true }] },
  { label: 'TRAINING', items: [
    { to: '/training', label: 'Scenario Training', icon: 'doc' },
    { to: '/knowledge', label: 'Knowledge Check', icon: 'help' },
  ] },
  { label: 'PROGRESS', items: [
    { to: '/records', label: 'My Training Records', icon: 'doc' },
    { to: '/achievements', label: 'Achievements', icon: 'star' },
  ] },
  { label: 'ABOUT', items: [{ to: '/about', label: 'About & Safeguards', icon: 'info' }] },
]

const CRUMBS: [string, string, string][] = [
  ['/training', 'Training', 'Scenario training'],
  ['/knowledge', 'Training', 'Knowledge check'],
  ['/records', 'Progress', 'My training records'],
  ['/achievements', 'Progress', 'Achievements'],
  ['/certificates', 'Progress', 'Certificate'],
  ['/about', 'About', 'About and safeguards'],
  ['/settings', 'Account', 'Settings'],
  ['/feedback', 'Feedback', 'Send feedback'],
]

export default function Layout() {
  const { user, logout } = useAuth()
  const nav = useNavigate()
  const { pathname } = useLocation()
  const sidebar = useSidebar()
  const { closeMobile } = sidebar
  const [menu, setMenu] = useState(false)
  const [notificationsOpen, setNotificationsOpen] = useState(false)
  const menuRef = useRef<HTMLDivElement>(null)
  const burgerRef = useRef<HTMLButtonElement>(null)
  const mainRef = useRef<HTMLElement>(null)
  const wasMobileOpen = useRef(false)
  const [sidebarTooltip, setSidebarTooltip] = useState<{ label: string; top: number } | null>(null)
  const [parent, current] = CRUMBS.find(([path]) => pathname.startsWith(path))?.slice(1) ?? ['Training', 'Dashboard']
  const appClass = [
    'app',
    sidebar.hidden && !sidebar.isMobile ? 'sidebar-hidden' : '',
    sidebar.compact && !sidebar.hidden && !sidebar.isMobile ? 'sidebar-compact' : '',
    sidebar.isMobile ? 'is-mobile' : '',
  ]
    .filter(Boolean).join(' ')
  const appStyle = { '--sb-current': `${sidebar.widthPx}px` } as CSSProperties
  const visibleSidebarTooltip = sidebar.compact && !sidebar.isMobile ? sidebarTooltip : null

  useEffect(() => {
    const closeOutside = (event: MouseEvent) => {
      if (menuRef.current && !menuRef.current.contains(event.target as Node)) setMenu(false)
    }
    document.addEventListener('mousedown', closeOutside)
    return () => document.removeEventListener('mousedown', closeOutside)
  }, [])

  useEffect(() => {
    const onKeyDown = (event: KeyboardEvent) => {
      if (event.key === 'Escape') {
        setMenu(false)
        closeMobile()
      }
    }
    document.addEventListener('keydown', onKeyDown)
    return () => document.removeEventListener('keydown', onKeyDown)
  }, [closeMobile])

  useEffect(() => {
    if (!sidebar.mobileOpen && wasMobileOpen.current) burgerRef.current?.focus()
    wasMobileOpen.current = sidebar.mobileOpen
  }, [sidebar.mobileOpen])

  useEffect(() => {
    mainRef.current?.scrollTo({ top: 0 })
  }, [pathname])

  const showSidebarTooltip = (target: HTMLAnchorElement, label: string) => {
    if (!sidebar.compact || sidebar.isMobile) return
    const bounds = target.getBoundingClientRect()
    setSidebarTooltip({ label, top: bounds.top + bounds.height / 2 })
  }

  const go = (to: string) => {
    setMenu(false)
    closeMobile()
    nav(to)
  }
  const signOut = async () => { await logout(); nav('/login') }

  return (
    <div className={appClass} style={appStyle}>
      <header className="header">
        {sidebar.isMobile && (
          <button
            ref={burgerRef}
            className="burger"
            type="button"
            aria-label={sidebar.mobileOpen ? 'Close menu' : 'Open menu'}
            aria-expanded={sidebar.mobileOpen}
            title={sidebar.mobileOpen ? 'Close menu' : 'Open menu'}
            onClick={() => sidebar.mobileOpen ? closeMobile() : sidebar.openMobile()}
          >
            <Icon name="menu" size={24} />
          </button>
        )}
        <div className="logo-cell">
          {sidebar.hidden && !sidebar.isMobile ? (
            <button
              type="button"
              className="logo-mark logo-toggle"
              aria-label="Show menu"
              title="Show menu"
              onClick={sidebar.show}
            >
              <Icon name="shield" size={24} />
            </button>
          ) : (
            <Link to="/" className="logo-mark" aria-label="E-TIKA Police dashboard">
              <Icon name="shield" size={24} />
            </Link>
          )}
          {(!sidebar.hidden || sidebar.isMobile) && (
            <>
              {(!sidebar.compact || sidebar.isMobile) && <span className="logo-text">E-TIKA POLICE</span>}
              {!sidebar.isMobile && (
                <div className="header-sidebar-controls">
                  <button
                    type="button"
                    className="header-sidebar-control collapse-control"
                    aria-label="Hide menu"
                    aria-expanded="true"
                    title="Hide menu"
                    onClick={sidebar.toggle}
                  >
                    <span className="collapse-chevron" aria-hidden="true"><Icon name="doubleLeft" size={20} /></span>
                  </button>
                  <button
                    type="button"
                    className="header-sidebar-control compact-control"
                    aria-label={sidebar.compact ? 'Full Menu' : 'Compact Mode'}
                    aria-pressed={sidebar.compact}
                    title={sidebar.compact ? 'Full Menu' : 'Compact Mode'}
                    onClick={sidebar.toggleCompact}
                  >
                    <Icon name="panel" size={18} />
                  </button>
                </div>
              )}
            </>
          )}
        </div>
        <div className="crumbs" aria-label="Breadcrumb"><span>{parent}</span><span>/</span><strong>{current}</strong></div>
        <div className="spacer" />
        <SearchBox />
        <NotificationBell
          open={notificationsOpen}
          onOpenChange={(open) => {
            setNotificationsOpen(open)
            if (open) setMenu(false)
          }}
        />
        <div className="usermenu" ref={menuRef}>
          <button
            className="avatar-btn"
            onClick={() => {
              if (!menu) setNotificationsOpen(false)
              setMenu((open) => !open)
            }}
            aria-haspopup="menu"
            aria-expanded={menu}
          >
            <span className="uname">{user?.name}</span>
            <span className="avatar">{user?.initials}</span>
          </button>
          {menu && (
            <div className="dropdown" role="menu">
              <div className="dd-head">
                <span className="avatar big">{user?.initials}</span>
                <div><strong>{user?.name}</strong><span>{user?.email}</span></div>
              </div>
              <button role="menuitem" onClick={() => go('/achievements')}><Icon name="star" size={20} /> My Achievements</button>
              <button role="menuitem" onClick={() => go('/records')}><Icon name="doc" size={20} /> My Training Records</button>
              <button role="menuitem" onClick={() => go('/settings')}><Icon name="settings" size={20} /> Settings</button>
              <hr />
              <button role="menuitem" onClick={signOut}><Icon name="x" size={20} /> Sign out</button>
            </div>
          )}
        </div>
      </header>

      <div className="shell">
        {sidebar.isMobile && sidebar.mobileOpen && (
          <button className="sidebar-overlay" type="button" aria-label="Close menu" onClick={closeMobile} />
        )}
        <aside
          className={`sidebar ${sidebar.hidden && !sidebar.isMobile ? 'hidden' : ''} ${sidebar.mobileOpen ? 'open' : ''}`}
          aria-hidden={sidebar.isMobile ? !sidebar.mobileOpen : sidebar.hidden}
        >
          <nav className="sidebar-nav" aria-label="Main navigation">
            {GROUPS.map((group, index) => (
              <div className="side-group" key={index}>
                {group.label && <div className="side-label">{group.label}</div>}
                {group.items.map((item) => {
                  return (
                  <NavLink
                    key={item.to}
                    to={item.to}
                    end={item.end}
                    onClick={closeMobile}
                    aria-describedby="sidebar-tooltip"
                    className={({ isActive }) => (isActive ? 'active' : '')}
                    onMouseEnter={(event) => showSidebarTooltip(event.currentTarget, item.label)}
                    onMouseLeave={() => setSidebarTooltip(null)}
                    onFocus={(event) => showSidebarTooltip(event.currentTarget, item.label)}
                    onBlur={() => setSidebarTooltip(null)}
                  >
                    <span className="nav-icon"><Icon name={item.icon} size={24} /></span>
                    <span className="nav-label">{item.label}</span>
                  </NavLink>
                  )
                })}
              </div>
            ))}
            <NavLink
              to="/feedback"
              onClick={closeMobile}
              aria-describedby="sidebar-tooltip"
              className={({ isActive }) => `feedback-link ${isActive ? 'active' : ''}`}
              onMouseEnter={(event) => showSidebarTooltip(event.currentTarget, 'Send Feedback')}
              onMouseLeave={() => setSidebarTooltip(null)}
              onFocus={(event) => showSidebarTooltip(event.currentTarget, 'Send Feedback')}
              onBlur={() => setSidebarTooltip(null)}
            >
              <span className="nav-icon"><Icon name="message" size={24} /></span>
              <span className="nav-label">Send Feedback</span>
            </NavLink>
          </nav>
          <p className="side-note">Research prototype &middot; Not an official PNP system</p>
        </aside>
        <span
          className="sidebar-tooltip"
          id="sidebar-tooltip"
          role="tooltip"
          hidden={!visibleSidebarTooltip}
          style={{ top: visibleSidebarTooltip?.top }}
        >
          {visibleSidebarTooltip?.label}
        </span>

        <main className={`main ${sidebar.isMobile && sidebar.mobileOpen ? 'main-locked' : ''}`} ref={mainRef}>
          <div className="content"><Outlet /></div>
          <footer className="foot">
            <PrivacyNoticeLink>Privacy notice</PrivacyNoticeLink>
            <span aria-hidden="true"> · </span>
            Research prototype &middot; Not an official PNP system
          </footer>
        </main>
      </div>
      <PrivacyConsentModal />
    </div>
  )
}
