import { useEffect, useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { api } from '../lib/api'
import Icon from './Icon'

type Hit = { slug: string; title: string; module: string }

export default function SearchBox() {
  const [open, setOpen] = useState(false)
  const [q, setQ] = useState('')
  const [term, setTerm] = useState('')
  const input = useRef<HTMLInputElement>(null)

  useEffect(() => {
    const t = setTimeout(() => setTerm(q.trim()), 250)
    return () => clearTimeout(t)
  }, [q])

  useEffect(() => { if (open) input.current?.focus() }, [open])

  useEffect(() => {
    const onKey = (e: KeyboardEvent) => { if (e.key === 'Escape') setOpen(false) }
    document.addEventListener('keydown', onKey)
    return () => document.removeEventListener('keydown', onKey)
  }, [])

  const { data = [], isFetching } = useQuery({
    queryKey: ['search', term],
    enabled: open && term.length >= 2,
    queryFn: async () => (await api.get<Hit[]>('/search', { params: { q: term } })).data,
  })

  const close = () => { setOpen(false); setQ(''); setTerm('') }

  return (
    <>
      <button className="search-btn" onClick={() => setOpen(true)}>
        <Icon name="search" size={18} />
        <span className="search-label">Search</span>
        <span className="search-scenarios"> scenarios</span>
      </button>
      {open && (
        <div className="overlay" onMouseDown={close}>
          <div className="search-panel" onMouseDown={(e) => e.stopPropagation()} role="dialog" aria-label="Search scenarios">
            <input ref={input} value={q} onChange={(e) => setQ(e.target.value)} placeholder="Search by title or situation" maxLength={60} />
            <div className="hits">
              {term.length < 2 && <p className="muted">Type at least 2 characters.</p>}
              {term.length >= 2 && !isFetching && data.length === 0 && <p className="muted">No scenarios found.</p>}
              {data.map((h) => (
                <Link key={h.slug} to={`/training/${h.slug}`} onClick={close} className="hit">
                  <strong>{h.title}</strong><span className="muted">{h.module}</span>
                </Link>
              ))}
            </div>
          </div>
        </div>
      )}
    </>
  )
}
