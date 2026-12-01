export default function AdminPlaceholder({ title }: { title: string }) {
  return (
    <div className="admin-page">
      <div className="admin-page-heading"><div><span className="admin-eyebrow">Administration</span><h1>{title}</h1></div></div>
      <section className="admin-panel">
        <h2>{title}</h2>
        <p className="muted">This module is available through the protected administrator API. Management endpoints are integrated and can be expanded in this workspace.</p>
      </section>
    </div>
  )
}
