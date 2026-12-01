import { useEffect, useState } from 'react'
import { api, errorMessage } from '../../lib/api'

type User = { id:number; name:string; email:string; username?:string; is_active:boolean; last_login_at?:string; created_at:string; attempts_count?:number }

export default function AdminUsers() {
  const [users, setUsers] = useState<User[]>([])
  const [search, setSearch] = useState('')
  const [status, setStatus] = useState('')
  const [showForm, setShowForm] = useState(false)
  const [error, setError] = useState('')
  const [form, setForm] = useState({ name:'', email:'', username:'', password:'', password_confirmation:'' })

  const load = () => api.get('/admin/users', { params: { search, status } }).then((r) => setUsers(r.data.data ?? r.data))
  useEffect(() => { load() }, [search, status])

  const createUser = async (event: React.FormEvent) => {
    event.preventDefault(); setError('')
    try {
      await api.post('/admin/users', form)
      setShowForm(false)
      setForm({ name:'', email:'', username:'', password:'', password_confirmation:'' })
      load()
    } catch (e) { setError(errorMessage(e)) }
  }
  const toggle = async (user: User) => {
    await api.patch(`/admin/users/${user.id}`, { is_active: !user.is_active })
    load()
  }

  return (
    <div className="admin-page">
      <div className="admin-page-heading"><div><span className="admin-eyebrow">Administration</span><h1>User Management</h1></div><button onClick={() => setShowForm(true)}>Add Trainee</button></div>
      {showForm && <form className="admin-panel admin-form" onSubmit={createUser}>
        <h2>New trainee account</h2>{error && <p className="error">{error}</p>}
        <div className="admin-form-grid">
          <label>Full name<input value={form.name} onChange={(e) => setForm({...form, name:e.target.value})} required /></label>
          <label>Email<input type="email" value={form.email} onChange={(e) => setForm({...form, email:e.target.value})} required /></label>
          <label>Username (optional)<input value={form.username} onChange={(e) => setForm({...form, username:e.target.value})} /></label>
          <label>Password<input type="password" value={form.password} onChange={(e) => setForm({...form, password:e.target.value})} minLength={12} required /></label>
          <label>Confirm password<input type="password" value={form.password_confirmation} onChange={(e) => setForm({...form, password_confirmation:e.target.value})} minLength={12} required /></label>
        </div>
        <div className="admin-actions"><button type="button" className="secondary-btn" onClick={() => setShowForm(false)}>Cancel</button><button type="submit">Create trainee</button></div>
      </form>}
      <section className="admin-panel">
        <div className="admin-toolbar"><input aria-label="Search trainees" placeholder="Search trainees..." value={search} onChange={(e) => setSearch(e.target.value)} /><select aria-label="Account status" value={status} onChange={(e) => setStatus(e.target.value)}><option value="">All statuses</option><option value="active">Active</option><option value="inactive">Inactive</option></select></div>
        <div className="admin-table-wrap"><table><thead><tr><th>Name</th><th>Email</th><th>Registered</th><th>Attempts</th><th>Status</th><th>Action</th></tr></thead><tbody>
          {users.map((user) => <tr key={user.id}><td>{user.name}</td><td>{user.email}</td><td>{new Date(user.created_at).toLocaleDateString()}</td><td>{user.attempts_count ?? 0}</td><td><span className={`admin-chip ${user.is_active ? 'green' : 'orange'}`}>{user.is_active ? 'Active' : 'Inactive'}</span></td><td><button className="secondary-btn small-btn" type="button" onClick={() => toggle(user)}>{user.is_active ? 'Deactivate' : 'Activate'}</button></td></tr>)}
        </tbody></table></div>
        {!users.length && <p className="muted admin-empty">No trainee accounts found.</p>}
      </section>
    </div>
  )
}
