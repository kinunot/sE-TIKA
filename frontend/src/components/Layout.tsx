import { useEffect, useRef, useState } from 'react'
import { NavLink, Outlet, useLocation, useNavigate } from 'react-router-dom'
import { useAuth } from '../auth/AuthContext'
import Icon, { type IconName } from './Icon'
import SearchBox from './SearchBox'

type SidebarState = 'expanded' | 'collapsed' | 'hidden'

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
  ['/feedback', 'Feedback', 'Send feedback'],
]

function savedSidebarState(): SidebarState {
  try {
    const value = window.localStorage.getItem('etika.sidebar')
    if (value === 'expanded' || value === 'collapsed' || value === 'hidden') return value
  } catch {
    // Storage can be unavailable; use the default state.
  }
  return 'expanded'
}

export default function Layout() {
  const { user, logout } = useAuth()
  const nav = useNavigate()
  const { pathname } = useLocation()
  const [sidebarState, setSidebarState] = useState<SidebarState>(savedSidebarState)
  const restoreSidebarState = useRef<Exclude<SidebarState, 'hidden'>>(
    sidebarState === 'hidden' ? 'expanded' : sidebarState,
  )
  const [drawerOpen, setDrawerOpen] = useState(false)
  const [menu, setMenu] = useState(false)
  const menuRef = useRef<HTMLDivElement>(null)

  useEffect(() => {
    try {
      window.localStorage.setItem('etika.sidebar', sidebarState)
    } catch {
      // Keep the in-memory state if storage is unavailable.
    }
  }, [sidebarState])

  useEffect(() => {
    const close = (event: MouseEvent) => {
      if (menuRef.current && !menuRef.current.contains(event.target as Node)) setMenu(false)
    }
    document.addEventListener('mousedown', close)
    return () => document.removeEventListener('mousedown', close)
  }, [])

  useEffect(() => {
    const closeWithEscape = (event: KeyboardEvent) => {
      if (event.key === 'Escape') {
        setMenu(false)
        setDrawerOpen(false)
      }
    }
    document.addEventListener('keydown', closeWithEscape)
    return () => document.removeEventListener('keydown', closeWithEscape)
  }, [])

  const crumb = CRUMBS.find(([path]) => pathname.startsWith(path))
  const [parent, current] = crumb ? [crumb[1], crumb[2]] : ['Training', 'Dashboard']

  const go = (to: string) => { setMenu(false); setDrawerOpen(false); nav(to) }
  const signOut = async () => { await logout(); nav('/login') }
  const setState = (state: SidebarState) => {
    if (state === 'hidden' && sidebarState !== 'hidden') {
      restoreSidebarState.current = sidebarState
    }
    setSidebarState(state)
    setDrawerOpen(false)
  }
  const restoreSidebar = () => setState(restoreSidebarState.current)

  return (
    <div className={`app sidebar-${sidebarState}`}>
      <header className="header">
        <button className="burger" aria-label="Open menu" title="Open menu" onClick={() => setDrawerOpen((open) => !open)}>
          <Icon name="menu" size={24} />
        </button>
        <div className="logo-cell">
          <span className="logo-mark"><Icon name="shield" size={22} /></span>
          <span className="logo-text">E-TIKA POLICE</span>
          <div className="header-sidebar-controls">
            <button
              type="button"
              className="header-sidebar-control collapse-control"
              aria-label={sidebarState === 'collapsed' ? 'Expand sidebar' : 'Collapse sidebar'}
              title={sidebarState === 'collapsed' ? 'Expand sidebar' : 'Collapse sidebar'}
              disabled={sidebarState === 'hidden'}
              onClick={() => setState(sidebarState === 'collapsed' ? 'expanded' : 'collapsed')}
            >
              <Icon name={sidebarState === 'collapsed' ? 'doubleRight' : 'doubleLeft'} size={18} />
            </button>
            <button
              type="button"
              className="header-sidebar-control"
              aria-label={sidebarState === 'hidden' ? 'Show sidebar' : 'Hide sidebar'}
              title={sidebarState === 'hidden' ? 'Show sidebar' : 'Hide sidebar'}
              onClick={sidebarState === 'hidden' ? restoreSidebar : () => setState('hidden')}
            >
              <Icon name="panel" size={18} />
            </button>
          </div>
        </div>
        <div className="crumbs"><span>{parent}</span><span>/</span><strong>{current}</strong></div>
        <div className="spacer" />
        <SearchBox />
        <button className="icon-btn" aria-label="Notifications" title="Notifications"><Icon name="bell" size={22} /></button>
        <div className="usermenu" ref={menuRef}>
          <button className="avatar-btn" onClick={() => setMenu((open) => !open)} aria-haspopup="menu" aria-expanded={menu}>
            <span className="uname">{user?.name}</span>
            <span className="avatar">{user?.initials}</span>
          </button>
          {menu && (
            <div className="dropdown" role="menu">
              <div className="dd-head">
                <span className="avatar big">{user?.initials}</span>
                <div><strong>{user?.name}</strong><span>{user?.email}</span></div>
              </div>
              <button role="menuitem" onClick={() => go('/achievements')}><Icon name="star" size={18} /> My Achievements</button>
              <button role="menuitem" onClick={() => go('/records')}><Icon name="doc" size={18} /> My Training Records</button>
              <hr />
              <button role="menuitem" onClick={signOut}><Icon name="x" size={18} /> Sign out</button>
            </div>
          )}
        </div>
      </header>

      <div className="body">
        {drawerOpen && <button className="sidebar-overlay" type="button" aria-label="Close menu" onClick={() => setDrawerOpen(false)} />}
        {(sidebarState !== 'hidden' || drawerOpen) && (
          <aside className={`sidebar ${sidebarState === 'collapsed' ? 'collapsed' : ''} ${drawerOpen ? 'open' : ''}`}>
            {GROUPS.map((group, index) => (
              <div className="side-group" key={index}>
                {group.label && <div className="side-label">{group.label}</div>}
                {group.items.map((item) => (
                  <NavLink
                    key={item.to}
                    to={item.to}
                    end={item.end}
                    title={sidebarState === 'collapsed' ? item.label : undefined}
                    onClick={() => setDrawerOpen(false)}
                    className={({ isActive }) => (isActive ? 'active' : '')}
                  >
                    <Icon name={item.icon} size={20} />
                    <span>{item.label}</span>
                  </NavLink>
                ))}
              </div>
            ))}
            <NavLink
              to="/feedback"
              title={sidebarState === 'collapsed' ? 'Send Feedback' : undefined}
              onClick={() => setDrawerOpen(false)}
              className={({ isActive }) => `feedback-link ${isActive ? 'active' : ''}`}
            >
              <Icon name="message" size={20} />
              <span>Send Feedback</span>
            </NavLink>
            <p className="side-note">Research prototype &middot; Not an official PNP system</p>
          </aside>
        )}

        <div className="main">
          <main className="content"><Outlet /></main>
          <footer className="foot">Research prototype &middot; Not an official PNP system</footer>
        </div>
      </div>
    </div>
  )
}
