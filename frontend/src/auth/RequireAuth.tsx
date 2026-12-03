import { Navigate, Outlet, useLocation } from 'react-router-dom'
import { useAuth } from './AuthContext'

export default function RequireAuth() {
  const { user, loading } = useAuth()
  const loc = useLocation()
  if (loading) return <p className="center">Loading…</p>
  if (!user) return <Navigate to="/login" state={{ from: loc }} replace />
  if (user.must_change_password && loc.pathname !== '/change-password') {
    return <Navigate to="/change-password" replace />
  }
  if (loc.pathname.startsWith('/admin') && user.role !== 'admin') {
    return <Navigate to="/" replace />
  }
  if (!loc.pathname.startsWith('/admin') && user.role === 'admin') {
    return <Navigate to="/admin/dashboard" replace />
  }
  return <Outlet />
}