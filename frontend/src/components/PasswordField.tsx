import { forwardRef, useEffect, useId, useState, type InputHTMLAttributes } from 'react'
import Icon from './Icon'

type PasswordFieldProps = Omit<InputHTMLAttributes<HTMLInputElement>, 'type'> & {
  label: string
  error?: string
  resetKey?: number
}

const PasswordField = forwardRef<HTMLInputElement, PasswordFieldProps>(function PasswordField(
  { label, error, resetKey = 0, id, ...inputProps },
  ref,
) {
  const generatedId = useId()
  const inputId = id ?? generatedId
  const errorId = `${inputId}-error`
  const [visible, setVisible] = useState(false)

  useEffect(() => {
    setVisible(false)
  }, [resetKey])

  const describedBy = [inputProps['aria-describedby'], error ? errorId : undefined]
    .filter(Boolean)
    .join(' ') || undefined

  return (
    <div className="password-field">
      <label htmlFor={inputId}>{label}</label>
      <span className="password-input-wrap">
        <input
          {...inputProps}
          id={inputId}
          ref={ref}
          type={visible ? 'text' : 'password'}
          aria-invalid={error ? true : inputProps['aria-invalid']}
          aria-describedby={describedBy}
        />
        <button
          className="password-toggle"
          type="button"
          aria-label={visible ? 'Hide password' : 'Show password'}
          aria-pressed={visible}
          title={visible ? 'Hide password' : 'Show password'}
          onClick={() => setVisible((shown) => !shown)}
        >
          <Icon name={visible ? 'eyeOff' : 'eye'} size={18} />
        </button>
      </span>
      {error && <span className="error" id={errorId}>{error}</span>}
    </div>
  )
})

export default PasswordField
