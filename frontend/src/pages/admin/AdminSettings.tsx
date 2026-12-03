import { useEffect, useState } from 'react'
import { api, errorMessage } from '../../lib/api'
import { useAuth } from '../../auth/AuthContext'

export default function AdminSettings() {
  const { updateProfile } = useAuth()
  const [data,setData] = useState<any>(null)
  const [name,setName]=useState('')
  const [email,setEmail]=useState('')
  const [password,setPassword]=useState('')
  const [passwordConfirmation,setPasswordConfirmation]=useState('')
  const [currentPassword,setCurrentPassword]=useState('')
  const [message,setMessage]=useState('')
  const [error,setError]=useState('')
  useEffect(()=>{api.get('/admin/settings').then((r)=>{setData(r.data);setName(r.data.profile.name);setEmail(r.data.profile.email)})},[])
  const saveProfile=async(e:React.FormEvent)=>{e.preventDefault();setError('');try{await api.patch('/admin/settings/profile',{name,email});await updateProfile(name);setMessage('Profile updated successfully.')}catch(e){setError(errorMessage(e))}}
  const savePassword=async(e:React.FormEvent)=>{e.preventDefault();setError('');try{await api.post('/admin/settings/password',{current_password:currentPassword,password,password_confirmation:passwordConfirmation});setPassword('');setPasswordConfirmation('');setCurrentPassword('');setMessage('Password changed successfully.')}catch(e){setError(errorMessage(e))}}
  return <div className="admin-page">
    <div className="admin-page-heading"><div><span className="admin-eyebrow">Administration</span><h1>System Settings</h1></div></div>
    {message&&<p className="success-message">{message}</p>}{error&&<p className="error">{error}</p>}
    <form className="admin-panel admin-form" onSubmit={saveProfile}><h2>Administrator Profile</h2><div className="admin-form-grid"><label>Name<input value={name} onChange={(e)=>setName(e.target.value)} /></label><label>Email<input type="email" value={email} onChange={(e)=>setEmail(e.target.value)} /></label></div><div className="admin-actions"><button type="submit">Save profile</button></div></form>
    <form id="change-password" className="admin-panel admin-form" onSubmit={savePassword}><h2>Change Password</h2><div className="admin-form-grid"><label>Current password<input type="password" value={currentPassword} onChange={(e)=>setCurrentPassword(e.target.value)} /></label><label>New password<input type="password" value={password} onChange={(e)=>setPassword(e.target.value)} /></label><label>Confirm new password<input type="password" value={passwordConfirmation} onChange={(e)=>setPasswordConfirmation(e.target.value)} /></label></div><div className="admin-actions"><button type="submit">Change password</button></div></form>
    {data&&<section className="admin-panel"><h2>System Information</h2><p><strong>Application:</strong> {data.system.application}</p><p><strong>Environment:</strong> {data.system.environment}</p><p><strong>PHP:</strong> {data.system.php}</p><p><strong>Laravel:</strong> {data.system.laravel}</p><p><strong>Administrator accounts:</strong> Exactly one configured administrator</p></section>}
  </div>
}
