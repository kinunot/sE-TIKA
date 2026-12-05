import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { api, errorMessage } from '../../lib/api'
import Modal from '../../components/Modal'

type User = { id:number; name:string; email:string; username?:string; is_active:boolean; last_login_at?:string; created_at:string; attempts_count?:number }

export default function AdminUsers() {
  const [users, setUsers] = useState<User[]>([])
  const [search, setSearch] = useState('')
  const [status, setStatus] = useState('')
  const [showForm, setShowForm] = useState(false)
  const [error, setError] = useState('')
  const [saving, setSaving] = useState(false)
  const [dirty, setDirty] = useState(false)
  const [form, setForm] = useState({
    name:'', email:'', username:'', password_mode:'custom', password:'', password_confirmation:'',
  })
  const [temporaryPassword, setTemporaryPassword] = useState('')

  const resetForm = () => {
    setForm({ name:'', email:'', username:'', password_mode:'custom', password:'', password_confirmation:'' })
    setDirty(false)
    setError('')
  }

  const openForm = () => {
    resetForm()
    setShowForm(true)
  }

  const closeForm = () => {
    resetForm()
    setShowForm(false)
  }

  const load = () => api.get('/admin/users', { params: { search, status } })
    .then((r) => setUsers(r.data.data ?? r.data))
    .catch((e) => setError(errorMessage(e)))
  useEffect(() => { load() }, [search, status])

  const createUser = async (event: React.FormEvent) => {
    event.preventDefault()
    if (saving) return
    setError('')
    setSaving(true)
    try {
      const payload = form.password_mode === 'temporary'
        ? { name:form.name, email:form.email, username:form.username, password_mode:form.password_mode }
        : form
      const response = await api.post('/admin/users', payload)
      setTemporaryPassword(response.data.temporary_password ?? '')
      setShowForm(false)
      resetForm()
      await load()
    } catch (e) { setError(errorMessage(e)) }
    finally { setSaving(false) }
  }
  const toggle = async (user: User) => {
    setError('')
    try {
      await api.patch(`/admin/users/${user.id}`, { is_active: !user.is_active })
      load()
    } catch (e) {
      setError(errorMessage(e))
    }
  }

  return (
    <div className="admin-page">
      <div className="admin-page-heading"><div><span className="admin-eyebrow">Administration</span><h1>User Management</h1></div><button type="button" onClick={openForm}>Add Trainee</button></div>
      {temporaryPassword && <p className="success-message" role="status">
        Temporary password (shown once): <code>{temporaryPassword}</code>
        <button type="button" className="secondary-btn small-btn" onClick={() => setTemporaryPassword('')}>Dismiss</button>
      </p>}
      {showForm && <Modal
        title="New trainee account"
        onClose={closeForm}
        dirty={dirty}
        footer={<>
          <button type="button" className="secondary-btn" onClick={closeForm}>Cancel</button>
          <button type="submit" form="new-trainee-form" disabled={saving}>{saving ? 'Creating...' : 'Create trainee'}</button>
        </>}
      >
        <form id="new-trainee-form" className="admin-form admin-modal-form" onSubmit={createUser}>
          {error && <p className="error" role="alert">{error}</p>}
          <div className="admin-form-grid">
            <label>Full name<input value={form.name} onChange={(e) => { setForm({...form, name:e.target.value}); setDirty(true) }} required /></label>
            <label>Email<input type="email" value={form.email} onChange={(e) => { setForm({...form, email:e.target.value}); setDirty(true) }} required /></label>
            <label>Username (optional)<input value={form.username} onChange={(e) => { setForm({...form, username:e.target.value}); setDirty(true) }} /></label>
            <label>Password setup
              <select className="admin-select" value={form.password_mode} onChange={(e) => { setForm({...form, password_mode:e.target.value}); setDirty(true) }}>
                <option value="custom">Set an initial password</option>
                <option value="temporary">Generate a temporary password</option>
              </select>
            </label>
            {form.password_mode === 'custom' && <>
              <label>Password<input type="password" autoComplete="new-password" value={form.password} onChange={(e) => { setForm({...form, password:e.target.value}); setDirty(true) }} minLength={12} pattern="(?=.*[A-Za-z])(?=.*[0-9]).{12,}" required /></label>
              <label>Confirm password<input type="password" autoComplete="new-password" value={form.password_confirmation} onChange={(e) => { setForm({...form, password_confirmation:e.target.value}); setDirty(true) }} minLength={12} required /></label>
            </>}
            {form.password_mode === 'temporary' && <p className="muted">The trainee must change this generated password at first sign-in.</p>}
          </div>
        </form>
      </Modal>}
      <section className="admin-panel">
        <div className="admin-toolbar"><input aria-label="Search trainees" placeholder="Search trainees..." value={search} onChange={(e) => setSearch(e.target.value)} /><select className="admin-select" aria-label="Account status" value={status} onChange={(e) => setStatus(e.target.value)}><option value="">All statuses</option><option value="active">Active</option><option value="inactive">Inactive</option></select></div>
        <div className="admin-table-wrap"><table><thead><tr><th>Name</th><th>Email</th><th>Registered</th><th>Attempts</th><th>Status</th><th>Action</th></tr></thead><tbody>
          {users.map((user) => <tr key={user.id}><td><Link to={`/admin/users/${user.id}`}>{user.name}</Link></td><td>{user.email}</td><td>{new Date(user.created_at).toLocaleDateString()}</td><td>{user.attempts_count ?? 0}</td><td><span className={`admin-chip ${user.is_active ? 'green' : 'orange'}`}>{user.is_active ? 'Active' : 'Inactive'}</span></td><td><button className="secondary-btn small-btn" type="button" onClick={() => toggle(user)}>{user.is_active ? 'Deactivate' : 'Activate'}</button></td></tr>)}
        </tbody></table></div>
        {!users.length && <p className="muted admin-empty">No trainee accounts found.</p>}
      </section>
    </div>
  )
}
