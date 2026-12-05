import { useEffect, useState } from 'react'
import { api, errorMessage } from '../../lib/api'
import Modal from '../../components/Modal'

type Module = { id:number; title:string; slug:string; is_active:boolean; scenarios_count:number; knowledge_questions_count:number }
type Option = { id?:number; label:string; is_correct:boolean }
type Question = {
  id:number
  question:string
  explanation:string
  module_id:number|null
  sort:number
  is_active:boolean
  module?:{title:string}
  options:Option[]
}

const emptyOptions = () => ['', '', '', ''].map((label) => ({ label, is_correct: false }))

export default function AdminKnowledge() {
  const [rows, setRows] = useState<Question[]>([])
  const [modules, setModules] = useState<Module[]>([])
  const [search, setSearch] = useState('')
  const [message, setMessage] = useState('')
  const [error, setError] = useState('')
  const [showQuestionForm, setShowQuestionForm] = useState(false)
  const [saving, setSaving] = useState(false)
  const [dirty, setDirty] = useState(false)
  const [editingId, setEditingId] = useState<number|null>(null)
  const [questionText, setQuestionText] = useState('')
  const [explanation, setExplanation] = useState('')
  const [moduleId, setModuleId] = useState<string>('')
  const [options, setOptions] = useState<Option[]>(emptyOptions())

  const loadModules = () => api.get<Module[]>('/admin/modules').then((r) => setModules(r.data))
  const loadQuestions = () => api.get<{data?:Question[]}|Question[]>('/admin/knowledge', { params:{ search } })
    .then((r) => setRows(Array.isArray(r.data) ? r.data : (r.data.data ?? [])))

  useEffect(() => { void loadModules() }, [])
  useEffect(() => { void loadQuestions() }, [search])

  const resetQuestionForm = () => {
    setEditingId(null)
    setQuestionText('')
    setExplanation('')
    setModuleId('')
    setOptions(emptyOptions())
    setDirty(false)
    setError('')
  }

  const openQuestionForm = () => {
    resetQuestionForm()
    setMessage('')
    setShowQuestionForm(true)
  }

  const closeQuestionForm = () => {
    resetQuestionForm()
    setShowQuestionForm(false)
  }

  const saveQuestion = async (event: React.FormEvent<HTMLFormElement>) => {
    event.preventDefault()
    if (saving) return
    setMessage('')
    setError('')
    setSaving(true)
    try {
      const payload = {
        question: questionText,
        explanation,
        module_id: moduleId ? Number(moduleId) : null,
        is_active: true,
        options,
      }
      if (editingId) await api.patch(`/admin/knowledge/${editingId}`, payload)
      else await api.post('/admin/knowledge', payload)
      setShowQuestionForm(false)
      resetQuestionForm()
      await loadQuestions()
      await loadModules()
      setMessage('Question saved.')
    } catch (saveError) { setError(errorMessage(saveError)) }
    finally { setSaving(false) }
  }

  const editQuestion = (row: Question) => {
    setMessage('')
    setError('')
    setEditingId(row.id)
    setQuestionText(row.question)
    setExplanation(row.explanation)
    setModuleId(row.module_id ? String(row.module_id) : '')
    setOptions(row.options?.map((option) => ({ id: option.id, label: option.label, is_correct: option.is_correct })) ?? emptyOptions())
    setDirty(false)
    setShowQuestionForm(true)
  }

  const toggle = async (row: Question) => {
    await api.patch(`/admin/knowledge/${row.id}`, { is_active: !row.is_active })
    await loadQuestions()
  }

  const remove = async (row: Question) => {
    if (!confirm('Archive or delete this knowledge question?')) return
    const response = await api.delete(`/admin/knowledge/${row.id}`)
    setMessage(response.data?.message ?? 'Question deleted.')
    await loadQuestions()
  }

  return <div className="admin-page">
    <div className="admin-page-heading"><div><span className="admin-eyebrow">Administration</span><h1>Knowledge Check Management</h1></div></div>
    {message && <p className="muted" role="status">{message}</p>}
    {error && !showQuestionForm && <p className="error" role="alert">{error}</p>}
    <section className="admin-panel">
      <div className="admin-toolbar">
        <input placeholder="Search questions..." value={search} onChange={(e) => setSearch(e.target.value)} />
        <button className="primary-btn small-btn" type="button" onClick={openQuestionForm}>Add Question</button>
      </div>
      {showQuestionForm && <Modal
        title={editingId ? 'Edit Question' : 'New Question'}
        onClose={closeQuestionForm}
        dirty={dirty}
        maxWidth={680}
        footer={<>
          <button type="button" className="secondary-btn small-btn" onClick={closeQuestionForm}>Cancel</button>
          <button className="primary-btn small-btn" type="submit" form="knowledge-question-form"
            disabled={saving || !questionText || !explanation || options.some((option) => !option.label) || options.filter((option) => option.is_correct).length !== 1}>
            {saving ? 'Saving...' : editingId ? 'Save Changes' : 'Create Question'}
          </button>
        </>}
      >
        <form id="knowledge-question-form" className="admin-modal-form" onSubmit={(event) => void saveQuestion(event)}>
          {error && <p className="error" role="alert">{error}</p>}
          <label>Module<select className="admin-select" value={moduleId} onChange={(e) => { setModuleId(e.target.value); setDirty(true) }}><option value="">General / no module</option>{modules.map((module) => <option key={module.id} value={module.id}>{module.title}</option>)}</select></label>
          <label>Question<textarea value={questionText} onChange={(e) => { setQuestionText(e.target.value); setDirty(true) }} /></label>
          <label>Explanation<textarea value={explanation} onChange={(e) => { setExplanation(e.target.value); setDirty(true) }} /></label>
          {options.map((option, index) => <div className="admin-toolbar admin-question-option" key={index}>
            <label>Option {index + 1}<input value={option.label} onChange={(e) => { setOptions((current) => current.map((item, i) => i === index ? {...item, label:e.target.value} : item)); setDirty(true) }} /></label>
            <label><input type="radio" name="correct-option" checked={option.is_correct} onChange={() => { setOptions((current) => current.map((item, i) => ({...item, is_correct:i === index}))); setDirty(true) }} /> Correct answer</label>
          </div>)}
        </form>
      </Modal>}
      <div className="admin-table-wrap"><table><thead><tr><th>Question</th><th>Domain</th><th>Status</th><th>Actions</th></tr></thead><tbody>
        {rows.map((row) => <tr key={row.id}><td>{row.question}</td><td>{row.module?.title ?? 'General'}</td><td><span className={`admin-chip ${row.is_active?'green':'orange'}`}>{row.is_active?'Active':'Inactive'}</span></td><td><div className="admin-actions"><button className="secondary-btn small-btn" type="button" onClick={() => editQuestion(row)}>Edit</button><button className="secondary-btn small-btn" type="button" onClick={() => toggle(row)}>{row.is_active?'Deactivate':'Activate'}</button><button className="danger-btn small-btn" type="button" onClick={() => remove(row)}>Delete</button></div></td></tr>)}
      </tbody></table></div>
      {!rows.length && <p className="muted admin-empty">No knowledge questions found.</p>}
    </section>
  </div>
}
