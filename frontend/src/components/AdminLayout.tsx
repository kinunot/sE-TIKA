import { useState } from 'react'
import { NavLink, Outlet, useNavigate, useLocation } from 'react-router-dom'
import { useAuth } from '../auth/AuthContext'
import Icon, { type IconName } from './Icon'

const items: { to: string; label: string; icon: IconName }[] = [
  { to: '/admin/dashboard', label: 'Dashboard', icon: 'dashboard' },
  { to: '/admin/users', label: 'User Management', icon: 'users' },
  { to: '/admin/modules', label: 'Module Management', icon: 'doc' },
  { to: '/admin/scenarios', label: 'Scenario Management', icon: 'doc' },
  { to: '/admin/knowledge', label: 'Knowledge Checks', icon: 'help' },
  { to: '/admin/records', label: 'Training Records', icon: 'records' },
  { to: '/admin/reflections', label: 'Reflections', icon: 'message' },
  { to: '/admin/achievements', label: 'Achievements', icon: 'star' },
  { to: '/admin/reports', label: 'Reports & Analytics', icon: 'chart' },
  { to: '/admin/audit-logs', label: 'Audit Log', icon: 'records' },
  { to: '/admin/settings', label: 'System Settings', icon: 'settings' },
]

export default function AdminLayout() {
  const { user, logout } = useAuth()
  const nav = useNavigate()
  const { pathname } = useLocation()
  const [open, setOpen] = useState(false)
  const current = items.find((item) => pathname.startsWith(item.to))?.label ?? 'Dashboard'

  const signOut = async () => {
    await logout()
    nav('/login')
  }

  return (
    <div className="admin-app">
      <header className="admin-header">
        <button className="admin-burger" type="button" aria-label="Toggle menu" onClick={() => setOpen((value) => !value)}>
          <Icon name="menu" size={22} />
        </button>
        <div className="admin-brand"><Icon name="shield" size={22} /><strong>E-TIKA POLICE</strong></div>
        <div className="admin-crumb"><span>Administration</span><b>/</b><strong>{current}</strong></div>
        <div className="admin-header-spacer" />
        <div className="admin-profile"><span className="avatar">{user?.initials}</span><span>{user?.name}</span></div>
        <button className="admin-icon-button" type="button" onClick={signOut} title="Sign out"><Icon name="x" size={20} /></button>
      </header>
      <div className="admin-shell">
        {open && <button className="admin-overlay" type="button" aria-label="Close menu" onClick={() => setOpen(false)} />}
        <aside className={`admin-sidebar ${open ? 'open' : ''}`}>
          <nav aria-label="Administrator navigation">
            {items.map((item) => (
              <NavLink key={item.to} to={item.to} onClick={() => setOpen(false)}>
                <Icon name={item.icon} size={20} /><span>{item.label}</span>
              </NavLink>
            ))}
          </nav>
          <button className="admin-sidebar-logout" type="button" onClick={signOut}>
            <Icon name="x" size={20} /><span>Logout</span>
          </button>
        </aside>
        <main className="admin-main"><Outlet /></main>
      </div>
    </div>
  )
}
