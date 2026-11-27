import { useEffect, useRef, useState } from 'react'
import { NavLink, Outlet, useNavigate } from 'react-router-dom'
import { useAuth } from '../auth/AuthContext'

const NAV = [
  { to: '/', label: 'Dashboard', end: true },
  { to: '/training', label: 'Scenario Training' },
  { to: '/knowledge', label: 'Knowledge Check' },
  { to: '/records', label: 'My Training Records' },
  { to: '/achievements', label: 'Achievements' },
  { to: '/about', label: 'About & Safeguards' },
  { to: '/feedback', label: 'Send Feedback' },
]

export default function Layout() {
  const { user, logout } = useAuth()
  const nav = useNavigate()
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

  const signOut = async () => { await logout(); nav('/login') }

  return (
    <div className="shell">
      <aside className={`sidebar ${open ? 'open' : ''}`}>
        <div className="brand">E-TIKA <span>Police</span></div>
        <nav onClick={() => setOpen(false)}>
          {NAV.map((n) => (
            <NavLink key={n.to} to={n.to} end={n.end} className={({ isActive }) => (isActive ? 'active' : '')}>
              {n.label}
            </NavLink>
          ))}
        </nav>
        <p className="side-note">Research prototype. Not an official PNP system.</p>
      </aside>

      <div className="main">
        <header className="topbar">
          <button className="burger" aria-label="Menu" onClick={() => setOpen((o) => !o)}>&#9776;</button>
          <div className="spacer" />
          <div className="usermenu" ref={menuRef}>
            <button className="avatar-btn" onClick={() => setMenu((m) => !m)} aria-haspopup="menu" aria-expanded={menu}>
              <span className="avatar">{user?.initials}</span>
              <span className="uname">{user?.name}</span>
            </button>
            {menu && (
              <div className="dropdown" role="menu">
                <div className="dd-head">
                  <strong>{user?.name}</strong>
                  <span>{user?.email}</span>
                </div>
                <button role="menuitem" onClick={() => { setMenu(false); nav('/records') }}>My Training Records</button>
                <button role="menuitem" onClick={() => { setMenu(false); nav('/achievements') }}>Achievements</button>
                <button role="menuitem" onClick={signOut}>Sign out</button>
              </div>
            )}
          </div>
        </header>
        <main className="content"><Outlet /></main>
      </div>
    </div>
  )
}
