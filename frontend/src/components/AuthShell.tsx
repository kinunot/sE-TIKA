import type { ReactNode } from 'react'
import { Link } from 'react-router-dom'
import Icon from './Icon'

export default function AuthShell({ children }: { children: ReactNode }) {
  return (
    <div className="auth-page">
      <header className="auth-top">
        <span className="logo-mark"><Icon name="shield" size={22} /></span>
        <div>
          <div className="logo-text">E-TIKA POLICE</div>
          <div className="tagline">ETHICS &middot; INTEGRITY &middot; KNOWLEDGE &middot; ACCOUNTABILITY</div>
        </div>
      </header>
      <main className="auth-main">{children}</main>
      <p className="auth-foot">
        Research prototype &middot; Not an official PNP system. Do not enter names, real incident details,
        confidential records, or personal data. <Link to="/privacy">Privacy notice</Link>
      </p>
    </div>
  )
}
