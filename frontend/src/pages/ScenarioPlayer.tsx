import { useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { api, errorMessage } from '../lib/api'
import type { AnswerResult, ScenarioDetail } from '../lib/types'

export default function ScenarioPlayer() {
  const { slug = '' } = useParams()
  // key={slug} resets all local state when the Next button changes the scenario
  return <Player key={slug} slug={slug} />
}

function Player({ slug }: { slug: string }) {
  const qc = useQueryClient()
  const { data, isLoading, isError } = useQuery({
    queryKey: ['scenario', slug],
    queryFn: async () => (await api.get<ScenarioDetail>(`/scenarios/${slug}`)).data,
  })

  const [picked, setPicked] = useState<number | null>(null)
  const [result, setResult] = useState<AnswerResult | null>(null)
  const [submitting, setSubmitting] = useState(false)
  const [error, setError] = useState('')
  const [note, setNote] = useState('')
  const [noteState, setNoteState] = useState<'idle' | 'saving' | 'saved'>('idle')
  const [noteError, setNoteError] = useState('')

  if (isLoading) return <p className="muted">Loading...</p>
  if (isError || !data) return (
    <>
      <p className="error">This scenario could not be loaded.</p>
      <Link className="btn secondary" to="/">Back to dashboard</Link>
    </>
  )

  const submit = async () => {
    if (picked === null) return
    setSubmitting(true)
    setError('')
    try {
      const r = await api.post<AnswerResult>(`/scenarios/${slug}/answer`, { option_id: picked })
      setResult(r.data)
      qc.invalidateQueries({ queryKey: ['dashboard'] })
      qc.invalidateQueries({ queryKey: ['scenario', slug] })
    } catch (e) {
      setError(errorMessage(e))
    } finally {
      setSubmitting(false)
    }
  }

  const saveNote = async () => {
    if (!result || !note.trim()) return
    setNoteState('saving')
    setNoteError('')
    try {
      await api.post(`/attempts/${result.attempt_id}/reflection`, { body: note })
      setNoteState('saved')
      qc.invalidateQueries({ queryKey: ['dashboard'] })
    } catch (e) {
      setNoteState('idle')
      setNoteError(errorMessage(e))
    }
  }

  return (
    <>
      <p className="muted">{data.module.title} &middot; Scenario {data.number} &middot; <span className="badge">{data.level}</span></p>
      <h1>{data.title}</h1>

      <section className="panel">
        <p className="situation">{data.situation}</p>
      </section>

      <section className="panel">
        <h2>{result ? 'Your choice' : 'What would you do?'}</h2>
        <div className="options">
          {data.options.map((o, i) => {
            const classes = ['opt']
            if (picked === o.id) classes.push('picked')
            if (result && result.recommended.id === o.id) classes.push('best')
            return (
              <button
                key={o.id}
                type="button"
                className={classes.join(' ')}
                disabled={!!result || submitting}
                onClick={() => setPicked(o.id)}
                aria-pressed={picked === o.id}
              >
                <span className="letter">{String.fromCharCode(65 + i)}</span>
                <span>{o.label}</span>
              </button>
            )
          })}
        </div>
        {error && <p className="error" role="alert">{error}</p>}
        {!result && (
          <button onClick={submit} disabled={picked === null || submitting}>
            {submitting ? 'Submitting...' : 'Submit answer'}
          </button>
        )}
      </section>

      {result && (
        <>
          <section className={`panel result ${result.is_best_practice ? 'good' : 'bad'}`}>
            <h2>{result.is_best_practice ? 'Best-practice choice' : 'Not the recommended choice'}</h2>
            {result.outcome && <p>{result.outcome}</p>}
            {result.principle && <p className="muted"><strong>Principle:</strong> {result.principle}</p>}
            {!result.is_best_practice && result.recommended.label && (
              <p><strong>Recommended:</strong> {result.recommended.label}</p>
            )}
            {result.recommended.summary && <p className="muted">{result.recommended.summary}</p>}
          </section>

          <section className="panel">
            <h2>Your reflection <span className="muted">(optional)</span></h2>
            <textarea
              rows={4}
              maxLength={500}
              value={note}
              onChange={(e) => { setNote(e.target.value); setNoteState('idle') }}
              placeholder="What would you do differently, or what stood out?"
            />
            <div className="row">
              <small className="muted">{note.length} / 500</small>
              <button className="secondary-btn" onClick={saveNote} disabled={!note.trim() || noteState === 'saving'}>
                {noteState === 'saving' ? 'Saving...' : noteState === 'saved' ? 'Saved' : 'Save reflection'}
              </button>
            </div>
            {noteError && <p className="error" role="alert">{noteError}</p>}
          </section>

          <div className="next-row">
            {result.next ? (
              <Link className="btn" to={`/training/${result.next.slug}`}>Next: {result.next.title} &rarr;</Link>
            ) : (
              <p className="muted">You have completed every available scenario.</p>
            )}
            <Link className="btn secondary" to="/">Back to dashboard</Link>
          </div>
        </>
      )}
    </>
  )
}
