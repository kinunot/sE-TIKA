import { useState } from 'react'
import { Link } from 'react-router-dom'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { api, errorMessage } from '../lib/api'
import type {
  KnowledgeAnswer,
  KnowledgeData,
  KnowledgeFinish,
  KnowledgeStart,
} from '../lib/types'

function formatDate(iso: string) {
  return new Intl.DateTimeFormat('en-US', {
    year: 'numeric',
    month: 'short',
    day: 'numeric',
  }).format(new Date(iso))
}

export default function Knowledge() {
  const queryClient = useQueryClient()
  const [resultId, setResultId] = useState<number | null>(null)
  const [questions, setQuestions] = useState<KnowledgeStart['questions']>([])
  const [questionIndex, setQuestionIndex] = useState(0)
  const [answer, setAnswer] = useState<(KnowledgeAnswer & { selectedOptionId: number }) | null>(null)
  const [answerError, setAnswerError] = useState('')
  const [result, setResult] = useState<KnowledgeFinish | null>(null)

  const knowledge = useQuery({
    queryKey: ['knowledge'],
    queryFn: async () => (await api.get<KnowledgeData>('/knowledge')).data,
  })

  const start = useMutation({
    mutationFn: async () => (await api.post<KnowledgeStart>('/knowledge/start')).data,
    onSuccess: (data) => {
      setResultId(data.result_id)
      setQuestions(data.questions)
      setQuestionIndex(0)
      setAnswer(null)
      setResult(null)
      setAnswerError('')
    },
  })

  const submitAnswer = useMutation({
    mutationFn: async (optionId: number) => {
      if (!resultId || !questions[questionIndex]) throw new Error('No active question.')
      const response = await api.post<KnowledgeAnswer>(`/knowledge/${resultId}/answer`, {
        question_id: questions[questionIndex].id,
        option_id: optionId,
      })
      return { ...response.data, selectedOptionId: optionId }
    },
    onSuccess: (data) => {
      setAnswer(data)
      setAnswerError('')
    },
    onError: (error) => setAnswerError(errorMessage(error)),
  })

  const finish = useMutation({
    mutationFn: async () => {
      if (!resultId) throw new Error('No active knowledge check.')
      return (await api.post<KnowledgeFinish>(`/knowledge/${resultId}/finish`)).data
    },
    onSuccess: (data) => {
      setResult(data)
      void queryClient.invalidateQueries({ queryKey: ['dashboard'] })
      void queryClient.invalidateQueries({ queryKey: ['records'] })
      void queryClient.invalidateQueries({ queryKey: ['achievements'] })
      void knowledge.refetch()
    },
  })

  if (knowledge.isLoading) return <p className="muted">Loading knowledge check...</p>
  if (knowledge.isError || !knowledge.data) {
    return <p className="error">Could not load the knowledge check.</p>
  }

  if (result) {
    return (
      <div className="knowledge-page">
        <span className="eyebrow">Result</span>
        <section className="knowledge-result card">
          <h1>{result.score} of {result.total} correct ({result.percent}%)</h1>
          <p className="muted">Your result is saved to your training records.</p>
          <div className="btn-row">
            <Link className="btn secondary" to="/records">My records</Link>
            <Link className="btn" to="/training">Scenario training</Link>
          </div>
        </section>
      </div>
    )
  }

  if (questions.length > 0) {
    const question = questions[questionIndex]
    const isLast = questionIndex === questions.length - 1

    const nextQuestion = () => {
      setAnswer(null)
      setAnswerError('')
      if (isLast) finish.mutate()
      else setQuestionIndex((index) => index + 1)
    }

    return (
      <div className="knowledge-page">
        <span className="eyebrow">Knowledge check</span>
        <section className="knowledge-question card">
          <div className="question-heading">
            <span>Question {questionIndex + 1} of {questions.length}</span>
            <span>{questionIndex + 1}/{questions.length}</span>
          </div>
          <div
            className="meter knowledge-progress"
            role="progressbar"
            aria-label="Knowledge check progress"
            aria-valuemin={0}
            aria-valuemax={questions.length}
            aria-valuenow={questionIndex + 1}
          >
            <div style={{ width: `${((questionIndex + 1) / questions.length) * 100}%` }} />
          </div>
          <h1>{question.question}</h1>
          <div className="knowledge-options">
            {question.options.map((option, index) => {
              const selected = answer?.selectedOptionId === option.id
              const correct = answer?.correct_option_id === option.id
              const className = [
                'knowledge-option',
                answer && correct ? 'correct' : '',
                answer && selected && !correct ? 'wrong' : '',
              ].filter(Boolean).join(' ')
              return (
                <button
                  key={option.id}
                  type="button"
                  className={className}
                  aria-pressed={selected}
                  disabled={!!answer || submitAnswer.isPending}
                  onClick={() => submitAnswer.mutate(option.id)}
                >
                  <span className="knowledge-letter">{String.fromCharCode(65 + index)}</span>
                  <span>{option.label}</span>
                </button>
              )
            })}
          </div>

          {answerError && <p className="error" role="alert">{answerError}</p>}

          {answer && (
            <div className={`answer-explanation ${answer.correct ? 'correct' : 'wrong'}`} role="status">
              <strong>{answer.correct ? 'Correct' : 'Not quite'}</strong>
              <p>{answer.explanation}</p>
            </div>
          )}

          <div className="question-next">
            <button
              type="button"
              className="btn"
              disabled={!answer || finish.isPending}
              onClick={nextQuestion}
            >
              {isLast ? 'See result' : 'Next'} <span aria-hidden="true">→</span>
            </button>
          </div>
        </section>
      </div>
    )
  }

  return (
    <div className="knowledge-page">
      <span className="eyebrow">Knowledge check</span>
      <h1>Check your understanding</h1>
      <p className="lede">
        A short set of questions on integrity, accountability and professional conduct.
        You will see an explanation after each result.
      </p>

      <section className="knowledge-intro card">
        <h2>{knowledge.data.questions} questions</h2>
        <p className="muted">Roughly 5 minutes · no ranking</p>
        {start.isError && <p className="error" role="alert">{errorMessage(start.error)}</p>}
        <button type="button" className="btn" disabled={start.isPending} onClick={() => start.mutate()}>
          {start.isPending ? 'Starting...' : 'Begin knowledge check'} <span aria-hidden="true">→</span>
        </button>
      </section>

      <section className="previous-results card">
        <h2>Previous results</h2>
        {knowledge.data.results.length === 0 ? (
          <p className="muted">No knowledge checks completed yet.</p>
        ) : (
          <div className="result-history">
            {knowledge.data.results.map((item) => {
              const percent = item.total ? Math.round((item.score / item.total) * 100) : 0
              return (
                <div className="result-row" key={item.id}>
                  <span>{formatDate(item.completed_at)}</span>
                  <strong>{item.score} of {item.total} ({percent}%)</strong>
                </div>
              )
            })}
          </div>
        )}
      </section>
    </div>
  )
}
