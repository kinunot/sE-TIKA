import { Route, Routes } from 'react-router-dom'
import RequireAuth from './auth/RequireAuth'
import Layout from './components/Layout'
import Login from './pages/Login'
import Register from './pages/Register'
import Home from './pages/Home'
import Placeholder from './pages/Placeholder'
import ScenarioPlayer from './pages/ScenarioPlayer'
import Training from './pages/Training'

export default function App() {
  return (
    <Routes>
      <Route path="/login" element={<Login />} />
      <Route path="/register" element={<Register />} />
      <Route element={<RequireAuth />}>
        <Route element={<Layout />}>
          <Route path="/" element={<Home />} />
          <Route path="/training" element={<Training />} />
          <Route path="/training/:slug" element={<ScenarioPlayer />} />
          <Route path="/knowledge" element={<Placeholder title="Knowledge Check" />} />
          <Route path="/records" element={<Placeholder title="My Training Records" />} />
          <Route path="/achievements" element={<Placeholder title="Achievements" />} />
          <Route path="/about" element={<Placeholder title="About & Safeguards" />} />
          <Route path="/feedback" element={<Placeholder title="Send Feedback" />} />
        </Route>
      </Route>
    </Routes>
  )
}


