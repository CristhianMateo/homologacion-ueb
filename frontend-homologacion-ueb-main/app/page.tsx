'use client'

import dynamic from 'next/dynamic'
import { FormEvent, useEffect, useState } from 'react'
import { ArrowRight, Eye, EyeOff, GraduationCap, ShieldCheck } from 'lucide-react'
import { ApiUser, getCurrentUser, getToken, loginRequest, logoutRequest, onUnauthorized, primaryRole, UserRole } from '@/lib/api'
import { useHashRoute } from '@/lib/router'
import { BrandMark } from '@/components/app/brand'
import { AppShell } from '@/components/app/shell'
import { Loading, PageHeader } from '@/components/app/ui'

// Descargar cada secci?n cuando se abre, evitando cargar todos los paneles al iniciar.
const InstitutionalTemplates = dynamic(() => import('@/views/admin/institutional-templates').then(module => module.InstitutionalTemplates), { loading: () => <Loading /> })
const SignatureConfiguration = dynamic(() => import('@/views/admin/signature-configuration').then(module => module.SignatureConfiguration), { loading: () => <Loading /> })
const DecanatoInbox = dynamic(() => import('@/views/decanato').then(module => module.DecanatoInbox), { loading: () => <Loading /> })
const DecanatoDetail = dynamic(() => import('@/views/decanato').then(module => module.DecanatoDetail), { loading: () => <Loading /> })
const AdminStudentImport = dynamic(() => import('@/views/admin/importar-estudiantes').then(module => module.AdminStudentImport), { loading: () => <Loading /> })
const AdminDashboardView = dynamic(() => import('@/views/admin/dashboard').then(module => module.AdminDashboardView), { loading: () => <Loading /> })
const AdminImportHistory = dynamic(() => import('@/views/admin/dashboard').then(module => module.AdminImportHistory), { loading: () => <Loading /> })
const AdminStudentsView = dynamic(() => import('@/views/admin/dashboard').then(module => module.AdminStudentsView), { loading: () => <Loading /> })
const SecretaryModule = dynamic(() => import('@/views/secretary/module').then(module => module.SecretaryModule), { loading: () => <Loading /> })
const SecretaryStudents = dynamic(() => import('@/views/secretary/workflow').then(module => module.SecretaryStudents), { loading: () => <Loading /> })
const SecretaryRequests = dynamic(() => import('@/views/secretary/workflow').then(module => module.SecretaryRequests), { loading: () => <Loading /> })
const SecretaryDetail = dynamic(() => import('@/views/secretary/workflow').then(module => module.SecretaryDetail), { loading: () => <Loading /> })
const AdminCatalogos = dynamic(() => import('@/views/admin/catalogos').then((module) => module.AdminCatalogos), { loading: () => <Loading text="Cargando secci?n?" /> })
const AdminCurricula = dynamic(() => import('@/views/admin/mallas').then(module => module.AdminCurricula), { loading: () => <Loading /> })
const CoordinatorStudents = dynamic(() => import('@/views/coordinator/estudiantes').then((module) => module.CoordinatorStudents), { loading: () => <Loading text="Cargando secci?n?" /> })
const AdminRequirements = dynamic(() => import('@/views/coordinator/requisitos').then(module => module.AdminRequirements))
const CoordinatorRequirements = dynamic(() => import('@/views/coordinator/requisitos').then((module) => module.CoordinatorRequirements), { loading: () => <Loading text="Cargando secci?n?" /> })
const PasswordView = dynamic(() => import('@/views/password').then((module) => module.PasswordView), { loading: () => <Loading text="Cargando secci?n?" /> })
const DashboardView = dynamic(() => import('@/views/dashboard').then((module) => module.DashboardView), { loading: () => <Loading text="Cargando secci?n?" /> })
const EstudiantesList = dynamic(() => import('@/views/shared').then((module) => module.EstudiantesList), { loading: () => <Loading /> })
const SolicitudesList = dynamic(() => import('@/views/shared').then((module) => module.SolicitudesList), { loading: () => <Loading text="Cargando secci?n?" /> })
const StudentSolicitudes = dynamic(() => import('@/views/student/solicitudes').then((module) => module.StudentSolicitudes), { loading: () => <Loading text="Cargando secci?n?" /> })
const StudentSolicitudDetalle = dynamic(() => import('@/views/student/solicitud-detalle').then((module) => module.StudentSolicitudDetalle), { loading: () => <Loading text="Cargando secci?n?" /> })
const StudentPerfil = dynamic(() => import('@/views/student/perfil').then((module) => module.StudentPerfil), { loading: () => <Loading text="Cargando secci?n?" /> })
const StudentNotificaciones = dynamic(() => import('@/views/student/notificaciones').then((module) => module.StudentNotificaciones), { loading: () => <Loading text="Cargando secci?n?" /> })
const CoordinatorSolicitudDetalle = dynamic(() => import('@/views/coordinator/solicitud-detalle').then((module) => module.CoordinatorSolicitudDetalle), { loading: () => <Loading text="Cargando secci?n?" /> })
const MallaDetalle = dynamic(() => import('@/views/coordinator/mallas').then((module) => module.MallaDetalle), { loading: () => <Loading text="Cargando secci?n?" /> })
const MallasList = dynamic(() => import('@/views/coordinator/mallas').then((module) => module.MallasList), { loading: () => <Loading text="Cargando secci?n?" /> })
const AdminUsuarios = dynamic(() => import('@/views/admin/usuarios').then((module) => module.AdminUsuarios), { loading: () => <Loading text="Cargando secci?n?" /> })

// ---------------------------------------------------------------------------
// Login
// ---------------------------------------------------------------------------

function LoginView({ onLogin, notice, onRecover }: { onLogin: (user: ApiUser) => void; notice?: string; onRecover: () => void }) {
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [remember, setRemember] = useState(false)
  const [showPassword, setShowPassword] = useState(false)
  const [error, setError] = useState('')
  const [loading, setLoading] = useState(false)

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setError('')
    setLoading(true)
    try {
      const user = await loginRequest(email, password, remember)
      onLogin(user)
    } catch (loginError) {
      setError(loginError instanceof Error ? loginError.message : 'No se pudo iniciar sesión.')
    } finally {
      setLoading(false)
    }
  }

  return (
    <main className="ueb-login">
      <header className="ueb-login-header">
        <div className="ueb-login-header-inner">
          <div className="ueb-login-identity">
            <img src="/LOGO%20UEB.webp" alt="Universidad Estatal de Bolívar" />
            <span>Sistema de Homologación y Reconocimiento</span>
          </div>
          <a href="#acceso" className="ueb-login-header-action">Iniciar sesión <ArrowRight size={16} aria-hidden="true" /></a>
        </div>
      </header>
      <div className="ueb-login-main">
        <section className="ueb-login-hero" aria-labelledby="ueb-hero-title">
          <span className="ueb-login-hero-watermark" aria-hidden="true">GUARANDA, ECUADOR</span>
          <div className="ueb-login-hero-copy">
            <p className="ueb-login-hero-kicker">SISTEMA ACADÉMICO INTEGRAL</p>
            <h1 id="ueb-hero-title">Tu trayectoria<br /><strong>también cuenta.</strong></h1>
            <p>Gestiona la homologación de tus estudios con transparencia, agilidad y el respaldo de la Universidad Estatal de Bolívar.</p>
            <span className="ueb-login-location"><i aria-hidden="true" /><i aria-hidden="true" /><i aria-hidden="true" />Guaranda · Ecuador</span>
          </div>
        </section>
        <section className="ueb-welcome-card" id="acceso" aria-labelledby="ueb-welcome-title">
          <div className="ueb-login-panel-top">
            <div className="ueb-login-panel-brand"><span><GraduationCap size={22} aria-hidden="true" /></span><div><strong>UEB</strong><small>Universidad Estatal de Bolívar</small></div></div>
            <span className="ueb-login-help" aria-hidden="true">?</span>
          </div>
          <div className="ueb-welcome-body">
            <img className="ueb-login-mascot" src="/images/foxi-login.png" alt="Foxi, mascota de la Universidad Estatal de Bolívar" />
            <h2 id="ueb-welcome-title">Bienvenido de nuevo</h2>
            <p className="login-subtitle">Ingresa tus credenciales para continuar con tu solicitud.</p>
          {notice && <p className="form-notice" role="status">{notice}</p>}
          <form onSubmit={handleSubmit}>
            <label>Correo institucional<input type="email" placeholder="nombre@ejemplo.com" value={email} onChange={(event) => { setEmail(event.target.value); setError('') }} autoComplete="username" required /></label>
            <label>Contraseña<div className="password-field"><input type={showPassword ? 'text' : 'password'} placeholder="••••••••" value={password} onChange={(event) => { setPassword(event.target.value); setError('') }} autoComplete="current-password" required /><button type="button" className="password-toggle" aria-label={showPassword ? 'Ocultar contraseña' : 'Mostrar contraseña'} title={showPassword ? 'Ocultar contraseña' : 'Mostrar contraseña'} aria-pressed={showPassword} onClick={() => setShowPassword((value) => !value)}>{showPassword ? <EyeOff size={19} aria-hidden="true" /> : <Eye size={19} aria-hidden="true" />}</button></div></label>
            <div className="form-row"><label className="remember"><input type="checkbox" checked={remember} onChange={(event) => setRemember(event.target.checked)} /> <span>Recordarme</span></label><button type="button" className="link-button" onClick={onRecover}>¿Olvidaste tu contraseña?</button></div>
            {error && <p className="form-error" role="alert">{error}</p>}<button className="primary-button" type="submit" disabled={loading}>{loading ? 'Validando...' : 'Ingresar al sistema'} {!loading && <ArrowRight size={17} />}</button>
          </form>
          <div className="login-note"><ShieldCheck size={15} /> Tus datos están protegidos por la infraestructura institucional.</div>
        </div>
          <footer className="ueb-login-panel-footer"><span>© {new Date().getFullYear()} UEB</span><span>Soporte técnico</span><span>Política de privacidad</span></footer>
        </section>
      </div>
    </main>
  )
}

// ---------------------------------------------------------------------------
// Rutas por rol (#/seccion/id)
// ---------------------------------------------------------------------------

function NotFound() {
  return <PageHeader title="Sección no disponible" subtitle="Esta página no existe o no corresponde a tu rol." back="" />
}

function RoleRoutes({ user, role, segments }: { user: ApiUser; role: UserRole; segments: string[] }) {
  const [section, param] = segments
  const id = param ? Number(param) : NaN

  if (['coordinador','decano'].includes(role) && section === 'decanato') return Number.isFinite(id)?<DecanatoDetail id={id} role={role}/>:<DecanatoInbox role={role}/>
  if(role === 'decano' && !section)return <DecanatoInbox role={role}/>

  if (role === 'secretaria') {
    if (!section || section === 'homologacion') return <SecretaryModule />
    if (section === 'estudiantes') return <SecretaryModule section={section}><SecretaryStudents /></SecretaryModule>
    if (section === 'solicitudes') return <SecretaryModule section={section}>{Number.isFinite(id) ? <SecretaryDetail id={id} /> : <SecretaryRequests />}</SecretaryModule>
    if (section === 'decanato') return <SecretaryModule section={section}>{Number.isFinite(id) ? <DecanatoDetail id={id} role={role}/> : <DecanatoInbox role={role}/>}</SecretaryModule>
  }

  if (!section) return role === 'administrador' ? <AdminDashboardView /> : <DashboardView user={user} role={role} />

  if (role === 'estudiante') {
    if (section === 'solicitudes') return Number.isFinite(id) ? <StudentSolicitudDetalle id={id} /> : <StudentSolicitudes />
    if (section === 'perfil') return <StudentPerfil />
    if (section === 'notificaciones') return <StudentNotificaciones />
  }

  if (role === 'coordinador') {
    if (section === 'iniciar-reconocimiento') return <SecretaryStudents base="/coordinator" />
    if (section === 'homologacion' || section === 'reconocimiento') return <SolicitudesList base="/coordinator" careers={user.carreras_coordinadas} procedure={section} />
    if (section === 'importar-estudiantes') return <AdminStudentImport base="/coordinator" />
    if (section === 'solicitudes') return Number.isFinite(id) ? <CoordinatorSolicitudDetalle id={id} /> : <SolicitudesList base="/coordinator" careers={user.carreras_coordinadas} />
    if (section === 'estudiantes' && ['importar', 'registrar'].includes(param)) return <AdminStudentImport key={param} base="/coordinator" initialMode={param === 'registrar' ? 'manual' : 'csv'} />
    if (section === 'estudiantes') return <CoordinatorStudents me={user} view={param} />
    if (section === 'requisitos') return <CoordinatorRequirements />
    if (section === 'mallas') return Number.isFinite(id) ? <MallaDetalle id={id} /> : <MallasList />
  }

  if (section === 'notificaciones') return <StudentNotificaciones base="/notifications" />
  if (role === 'administrador') {
    if (section === 'mallas') return Number.isFinite(id) ? <MallaDetalle id={id} base="/admin" /> : <AdminCurricula />
    if (section === 'firma-electronica') return <SignatureConfiguration />
    if (section === 'plantillas') return <InstitutionalTemplates />
    if (section === 'importar-estudiantes') return <AdminStudentImport />
    if (section === 'requisitos') return <AdminRequirements />
    if (section === 'catalogos') return <AdminCatalogos />
    if (section === 'usuarios') return <AdminUsuarios me={user} initialCreate={param === 'nuevo'} />
    if (section === 'estudiantes') return param === 'cuentas' ? <EstudiantesList base="/admin" /> : <AdminStudentsView />
    if (section === 'informacion-academica') return <AdminStudentsView academic />
    if (section === 'importaciones') return <AdminImportHistory />
  }

  return <NotFound />
}

function AuthenticatedApp({ user, onLogout }: { user: ApiUser; onLogout: () => void }) {
  const segments = useHashRoute()
  const role = primaryRole(user)

  if (!user.roles.length) {
    return (
      <main className="session-loading">
        <BrandMark />
        <p>Tu cuenta no tiene un rol asignado. Solicita al Administrador que te asigne uno.</p>
        <button className="btn btn-outline" onClick={onLogout}>Cerrar sesión</button>
      </main>
    )
  }

  return (
    <AppShell user={user} role={role} section={segments[0] ?? ''} onLogout={onLogout}>
      <RoleRoutes key={segments.join('/')} user={user} role={role} segments={segments} />
    </AppShell>
  )
}

// ---------------------------------------------------------------------------
// Raíz: restaura la sesión con /me, maneja 401 y logout
// ---------------------------------------------------------------------------

export default function Page() {
  const [user, setUser] = useState<ApiUser | null>(null)
  const [checking, setChecking] = useState(true)
  const [notice, setNotice] = useState('')
  const [passwordMode, setPasswordMode] = useState<'forgot' | 'reset' | null>(null)

  useEffect(() => {
    const params = new URLSearchParams(window.location.search)
    if (params.has('reset_token') || params.has('token')) setPasswordMode('reset')
    onUnauthorized(() => {
      setUser(null)
      setNotice('Tu sesión expiró o fue cerrada. Inicia sesión nuevamente.')
    })
    if (!getToken()) {
      setChecking(false)
      return () => onUnauthorized(null)
    }
    getCurrentUser()
      .then(setUser)
      .catch(() => setUser(null))
      .finally(() => setChecking(false))
    return () => onUnauthorized(null)
  }, [])

  async function handleLogout() {
    await logoutRequest().catch(() => undefined)
    setNotice('')
    setUser(null)
    window.location.hash = ''
    window.history.replaceState({}, '', '/')
    setPasswordMode(null)
  }

  function handleLogin(loggedUser: ApiUser) {
    setNotice('')
    if (!/^#\/solicitudes\/\d+$/.test(window.location.hash) && !(loggedUser.roles.some(role=>['coordinador','decano'].includes(role)) && /^#\/decanato\/\d+$/.test(window.location.hash))) {
      window.location.hash = ''
    }
    setUser(loggedUser)
  }

  if (checking) return <main className="session-loading"><BrandMark /><p>Verificando sesión...</p></main>
  if (passwordMode) return <PasswordView mode={passwordMode} onDone={handleLogout} />
  if (user?.password_temporal || user?.must_change_password) return <PasswordView mode="change" loginEmail={user.email} onChanged={handleLogin} onDone={handleLogout} />
  if (!user) return <LoginView notice={notice} onLogin={handleLogin} onRecover={() => setPasswordMode('forgot')} />
  return <AuthenticatedApp key={user.id} user={user} onLogout={handleLogout} />
}
