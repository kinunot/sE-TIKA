import { useEffect, useState } from 'react'
import { api } from '../../lib/api'

export default function AdminAchievements() {
  const [data, setData] = useState<any>({ achievements:[], certificates:[] })
  useEffect(() => { api.get('/admin/achievements').then((r) => setData(r.data)) }, [])
  return <div className="admin-page">
    <div className="admin-page-heading"><div><span className="admin-eyebrow">Administration</span><h1>Achievements & Certificates</h1></div></div>
    <section className="admin-panel"><h2>Earned Achievements</h2>
      {data.achievements.length ? <div className="admin-table-wrap"><table><thead><tr><th>Trainee</th><th>Achievement</th><th>Earned</th></tr></thead><tbody>{data.achievements.map((row:any)=><tr key={row.id}><td>{row.user?.name}</td><td>{row.key}</td><td>{new Date(row.earned_at).toLocaleString()}</td></tr>)}</tbody></table></div> : <p className="muted">No achievements earned yet.</p>}
    </section>
    <section className="admin-panel"><h2>Certificates Earned</h2>
      {data.certificates.length ? <div className="admin-table-wrap"><table><thead><tr><th>Trainee</th><th>Domain</th><th>Certificate Number</th><th>Earned</th></tr></thead><tbody>{data.certificates.map((row:any)=><tr key={row.id}><td>{row.user?.name}</td><td>{row.module?.title}</td><td>{row.certificate_number}</td><td>{new Date(row.earned_at).toLocaleString()}</td></tr>)}</tbody></table></div> : <p className="muted">No certificates earned yet.</p>}
    </section>
  </div>
}
