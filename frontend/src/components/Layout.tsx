import { useEffect, useRef, useState } from 'react'
import { NavLink, Outlet, useLocation, useNavigate } from 'react-router-dom'
import { useAuth } from '../auth/AuthContext'
import Icon, { type IconName } from './Icon'
import SearchBox from './SearchBox'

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
  ['/feedback', 'About', 'Send feedback'],
]

export default function Layout() {
  const { user, logout } = useAuth()
  const nav = useNavigate()
  const { pathname } = useLocation()
  const [open, setOpen] = useState(false)
  const [menu, setMenu] = useState(false)
  const menuRef = useRef<HTMLDivElement>(null)

  useEffect(() => {
    const close = (e: MouseEvent) => {
      if (menuRef.current && !menuRef.current.contains(e.target as Node)) setMenu(false)
    }
    document.addEventListener('mousedown', close)
    return () => document.removeEventListener('mousedown', close)
  }, [])

  useEffect(() => {
    if (!menu) return
    const closeWithEscape = (event: KeyboardEvent) => {
      if (event.key === 'Escape') setMenu(false)
    }
    document.addEventListener('keydown', closeWithEscape)
    return () => document.removeEventListener('keydown', closeWithEscape)
  }, [menu])

  const crumb = CRUMBS.find(([p]) => pathname.startsWith(p))
  const [parent, current] = crumb ? [crumb[1], crumb[2]] : ['Training', 'Dashboard']

  const go = (to: string) => { setMenu(false); nav(to) }
  const signOut = async () => { await logout(); nav('/login') }

  return (
    <div className="app">
      <header className="header">
        <button className="burger" aria-label="Menu" onClick={() => setOpen((o) => !o)}><Icon name="menu" size={24} /></button>
        <div className="logo-cell">
          <span className="logo-mark"><Icon name="shield" size={22} /></span>
          <span className="logo-text">E-TIKA POLICE</span>
        </div>
        <div className="crumbs"><span>{parent}</span><span>/</span><strong>{current}</strong></div>
        <div className="spacer" />
        <SearchBox />
        <button className="icon-btn" aria-label="Notifications"><Icon name="bell" size={22} /></button>
        <div className="usermenu" ref={menuRef}>
          <button className="avatar-btn" onClick={() => setMenu((m) => !m)} aria-haspopup="menu" aria-expanded={menu}>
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
        <aside className={`sidebar ${open ? 'open' : ''}`} onClick={() => setOpen(false)}>
          {GROUPS.map((g, i) => (
            <div key={i}>
              {g.label && <div className="side-label">{g.label}</div>}
              {g.items.map((n) => (
                <NavLink key={n.to} to={n.to} end={n.end} className={({ isActive }) => (isActive ? 'active' : '')}>
                  <Icon name={n.icon} size={20} /> {n.label}
                </NavLink>
              ))}
            </div>
          ))}
          <NavLink to="/feedback" className={({ isActive }) => `feedback-link ${isActive ? 'active' : ''}`}>
            <Icon name="message" size={20} /> Send Feedback
          </NavLink>
          <p className="side-note">Research prototype &middot; Not an official PNP system</p>
        </aside>

        <div className="main">
          <main className="content"><Outlet /></main>
          <footer className="foot">Research prototype &middot; Not an official PNP system</footer>
        </div>
      </div>
    </div>
  )
}
