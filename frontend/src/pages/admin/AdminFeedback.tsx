import { useEffect, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { api, errorMessage } from '../../lib/api'

type FeedbackItem = {
  id: number
  category: string
  message: string
  status: 'new' | 'reviewed' | 'resolved'
  admin_note: string | null
  created_at: string
  is_anonymous?: boolean
  user?: { id: number; name: string; email: string } | null
}

type Page<T> = { data: T[]; current_page: number; last_page: number }

const categories = ['bug', 'content', 'idea', 'other']
const statuses = ['new', 'reviewed', 'resolved'] as const

export default function AdminFeedback() {
  const { id } = useParams()
  const [rows, setRows] = useState<FeedbackItem[]>([])
  const [page, setPage] = useState(1)
  const [lastPage, setLastPage] = useState(1)
  const [search, setSearch] = useState('')
  const [statusFilter, setStatusFilter] = useState('')
  const [categoryFilter, setCategoryFilter] = useState('')
  const [item, setItem] = useState<FeedbackItem | null>(null)
  const [status, setStatus] = useState<FeedbackItem['status']>('new')
  const [note, setNote] = useState('')
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const [saving, setSaving] = useState(false)

  useEffect(() => {
    if (id) {
      api.get<FeedbackItem>(`/admin/feedback/${id}`)
        .then((response) => {
          setItem(response.data)
          setStatus(response.data.status)
          setNote(response.data.admin_note ?? '')
        })
        .catch((cause) => setError(errorMessage(cause)))
      return
    }

    api.get<Page<FeedbackItem>>('/admin/feedback', {
      params: { page, search, status: statusFilter || undefined, category: categoryFilter || undefined },
    }).then((response) => {
      setRows(response.data.data)
      setLastPage(response.data.last_page)
    }).catch((cause) => setError(errorMessage(cause)))
  }, [id, page, search, statusFilter, categoryFilter])

  const saveStatus = async () => {
    if (!id || !item) return
    setError('')
    setNotice('')
    setSaving(true)
    try {
      const response = await api.patch<FeedbackItem>(`/admin/feedback/${id}`, { status })
      setItem(response.data)
      setNotice('Feedback status updated.')
    } catch (cause) {
      setError(errorMessage(cause))
    } finally {
      setSaving(false)
    }
  }

  const saveNote = async (event: React.FormEvent) => {
    event.preventDefault()
    if (!id || !item) return
    setError('')
    setNotice('')
    setSaving(true)
    try {
      const response = await api.patch<FeedbackItem>(`/admin/feedback/${id}`, { admin_note: note })
      setItem(response.data)
      setNote(response.data.admin_note ?? '')
      setNotice('Internal note saved.')
    } catch (cause) {
      setError(errorMessage(cause))
    } finally {
      setSaving(false)
    }
  }

  if (id) {
    return (
      <div className="admin-page">
        <div className="admin-page-heading">
          <div><span className="admin-eyebrow">Administration</span><h1>Feedback detail</h1></div>
          <Link className="secondary-btn" to="/admin/feedback">Back to feedback</Link>
        </div>
        {error && <p className="error" role="alert">{error}</p>}
        {!item ? <p className="muted">Loading feedback…</p> : (
          <div className="admin-panel">
            <dl className="admin-detail-grid">
              <div><dt>Category</dt><dd>{item.category}</dd></div>
              <div><dt>Submitted</dt><dd>{new Date(item.created_at).toLocaleString()}</dd></div>
              <div><dt>Submitted by</dt><dd>{item.is_anonymous ? 'Anonymous trainee' : item.user
                ? <>{item.user.name} · {item.user.email}</>
                : 'No linked account'}</dd></div>
            </dl>
            <h2>Original feedback</h2>
            <p className="feedback-original" aria-label="Original feedback message">{item.message}</p>
            <div className="admin-toolbar">
              <label htmlFor="feedback-status">Status</label>
              <select className="admin-select" id="feedback-status" value={status} onChange={(event) => setStatus(event.target.value as FeedbackItem['status'])}>
                {statuses.map((value) => <option key={value} value={value}>{value}</option>)}
              </select>
              <button type="button" disabled={saving || status === item.status} onClick={saveStatus}>Save status</button>
            </div>
            <form className="admin-form" onSubmit={saveNote}>
              <label htmlFor="feedback-note">Internal admin note</label>
              <textarea id="feedback-note" rows={6} maxLength={5000} value={note} onChange={(event) => setNote(event.target.value)} />
              <button type="submit" disabled={saving || !note.trim()}>Save internal note</button>
            </form>
            {notice && <p className="success-message" role="status">{notice}</p>}
          </div>
        )}
      </div>
    )
  }

  return (
    <div className="admin-page">
      <div className="admin-page-heading">
        <div><span className="admin-eyebrow">Administration</span><h1>Feedback inbox</h1></div>
      </div>
      {error && <p className="error" role="alert">{error}</p>}
      <section className="admin-panel">
        <div className="admin-toolbar">
          <label className="sr-only" htmlFor="feedback-search">Search feedback</label>
          <input id="feedback-search" placeholder="Search feedback..." value={search} onChange={(event) => { setPage(1); setSearch(event.target.value) }} />
          <label className="sr-only" htmlFor="feedback-filter-status">Filter by status</label>
          <select className="admin-select" id="feedback-filter-status" value={statusFilter} onChange={(event) => { setPage(1); setStatusFilter(event.target.value) }}>
            <option value="">All statuses</option>
            {statuses.map((value) => <option key={value} value={value}>{value}</option>)}
          </select>
          <label className="sr-only" htmlFor="feedback-filter-category">Filter by category</label>
          <select className="admin-select" id="feedback-filter-category" value={categoryFilter} onChange={(event) => { setPage(1); setCategoryFilter(event.target.value) }}>
            <option value="">All categories</option>
            {categories.map((value) => <option key={value} value={value}>{value}</option>)}
          </select>
        </div>
        <div className="admin-table-wrap">
          <table>
            <thead><tr><th>Submitted</th><th>Category</th><th>Feedback</th><th>From</th><th>Status</th></tr></thead>
            <tbody>{rows.map((feedback) => (
              <tr key={feedback.id}>
                <td>{new Date(feedback.created_at).toLocaleDateString()}</td>
                <td>{feedback.category}</td>
                <td><Link to={`/admin/feedback/${feedback.id}`}>{feedback.message}</Link></td>
                <td>{feedback.is_anonymous ? 'Anonymous' : feedback.user?.name ?? 'Unlinked'}</td>
                <td><span className="admin-chip">{feedback.status}</span></td>
              </tr>
            ))}</tbody>
          </table>
        </div>
        {!rows.length && <p className="muted admin-empty">No feedback found.</p>}
        <div className="admin-actions" aria-label="Feedback pagination">
          <button type="button" className="secondary-btn" disabled={page <= 1} onClick={() => setPage((value) => value - 1)}>Previous</button>
          <span aria-live="polite">Page {page} of {lastPage}</span>
          <button type="button" className="secondary-btn" disabled={page >= lastPage} onClick={() => setPage((value) => value + 1)}>Next</button>
        </div>
      </section>
    </div>
  )
}
