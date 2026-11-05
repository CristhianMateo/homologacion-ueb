'use client'

import { useState } from 'react'
import { ArrowRight, BookOpen, CalendarDays, Download, FileText, GraduationCap, Landmark, Upload, Users } from 'lucide-react'
import { adminApi, api, download, ImportSummary } from '@/lib/api'
import { formatDate } from '@/lib/format'
import { href } from '@/lib/router'
import { roleLabels } from '@/components/app/shell'
import { Alert, Empty, Loading, PageHeader, Pager, Panel, useAction, useAsync } from '@/components/app/ui'
import { RegisterList } from './importar-estudiantes'
import type { RegisterCatalog } from './student-register-form'

const number = (value: number) => value.toLocaleString('es-EC')

export function ImportTable({ rows }: { rows: ImportSummary[] }) {
  return rows.length ? <div className="table-wrap"><table className="data-table admin-import-table">
    <thead><tr><th>Importación</th><th>Estudiantes</th><th>Estado</th><th>Fecha</th></tr></thead>
    <tbody>{rows.map(row => <tr key={row.id}>
      <td><strong>Lote #{row.id}</strong></td>
      <td>{row.resultado ? number(row.resultado.creados) : 'Sin resumen'}{row.resultado && <small className="cell-sub">{row.resultado.existentes} existentes · {row.resultado.errores} rechazados</small>}</td>
      <td><span className={`badge ${!row.resultado ? 'badge-off' : row.resultado.errores ? 'admin-badge-warning' : 'badge-ok'}`}>{!row.resultado ? 'Sin resumen' : row.resultado.errores ? 'Con errores' : 'Completada'}</span></td>
      <td>{formatDate(row.confirmado_at)}</td>
    </tr>)}</tbody>
  </table></div> : <Empty>Aún no se han confirmado importaciones de estudiantes.</Empty>
}

export function AdminDashboardView() {
  const dashboard = useAsync(() => adminApi.dashboard().then(response => response.data), [])
  const data = dashboard.data
  const metrics = [
    { label: 'Usuarios registrados', value: data?.usuarios.total, icon: Users, tone: 'blue', path: 'usuarios', link: 'Ver usuarios' },
    { label: 'Estudiantes registrados', value: data?.estudiantes.total, icon: GraduationCap, tone: 'green', path: 'estudiantes', link: 'Ver estudiantes' },
    { label: 'Carreras activas', value: data?.carreras.activas, icon: Landmark, tone: 'purple', path: 'informacion-academica', link: 'Ver información' },
    { label: 'Importaciones realizadas', value: data?.importaciones.total, icon: FileText, tone: 'amber', path: 'importaciones', link: 'Ver historial' },
  ]
  return <div className="admin-overview">
    <section className="admin-welcome" aria-labelledby="admin-title">
      <div><h1 id="admin-title">Panel del Administrador</h1><p>Bienvenido al Sistema de Homologación o Reconocimiento de la UEB.</p></div>
      <div className="admin-date"><CalendarDays size={23} aria-hidden="true" /><div><span>Fecha</span><time dateTime={new Date().toLocaleDateString('en-CA', { timeZone: 'America/Guayaquil' })}>{new Date().toLocaleDateString('es-EC', { day: 'numeric', month: 'long', year: 'numeric', timeZone: 'America/Guayaquil' })}</time></div></div>
    </section>
    <Alert error={dashboard.error} onRetry={dashboard.reload} />
    <div className="admin-metrics" aria-label="Resumen administrativo" aria-busy={dashboard.loading}>
      {metrics.map(({ label, value, icon: Icon, tone, path, link }) => <article className={`admin-stat admin-tone-${tone}`} key={label}>
        <div className="admin-stat-icon"><Icon size={26} aria-hidden="true" /></div>
        <div><p>{label}</p><strong>{value === undefined ? '—' : number(value)}</strong><a href={href(path)}>{link} <ArrowRight size={14} aria-hidden="true" /></a></div>
      </article>)}
    </div>
    <div className="admin-recent-grid">
      <section className="admin-card" aria-labelledby="admin-users-title">
        <div className="admin-card-head"><h2 id="admin-users-title">Últimos usuarios registrados</h2><a href={href('usuarios')}>Ver todos <ArrowRight size={13} aria-hidden="true" /></a></div>
        {dashboard.loading && !data ? <Loading /> : data?.usuarios_recientes.length ? <div className="table-wrap"><table className="data-table admin-users-table"><thead><tr><th>Nombre completo</th><th>Correo electrónico</th><th>Rol</th><th>Fecha</th></tr></thead><tbody>{data.usuarios_recientes.map(user => <tr key={user.id}><td><strong>{user.nombres_completos}</strong></td><td>{user.email}</td><td><div className="admin-role-list">{user.roles.map(role => <span key={role} className={`admin-role-badge admin-role-${role}`}>{roleLabels[role] ?? role}</span>)}{!user.roles.length && 'Sin rol'}</div></td><td>{formatDate(user.created_at)}</td></tr>)}</tbody></table></div> : <Empty>{dashboard.error ? 'No se pudieron cargar los usuarios.' : 'Aún no hay usuarios registrados.'}</Empty>}
      </section>
      <section className="admin-card" aria-labelledby="admin-imports-title">
        <div className="admin-card-head"><h2 id="admin-imports-title">Últimas importaciones de estudiantes</h2><a href={href('importaciones')}>Ver todas <ArrowRight size={13} aria-hidden="true" /></a></div>
        {dashboard.loading && !data ? <Loading /> : data ? <ImportTable rows={data.importaciones.recientes} /> : <Empty>No se pudieron cargar las importaciones.</Empty>}
      </section>
    </div>
  </div>
}

export function AdminStudentsView({ academic = false }: { academic?: boolean }) {
  const action = useAction()
  const catalog = useAsync(() => api<{data: RegisterCatalog}>('/admin/catalogs').then(result => result.data), [])
  return <>
    <PageHeader icon={academic ? BookOpen : GraduationCap} kicker="ADMINISTRACIÓN" title={academic ? 'Información académica' : 'Gestión de estudiantes'} subtitle={academic ? 'Consulta la carrera y el ciclo académico de los estudiantes del padrón.' : 'Consulta el padrón y busca por identificación o apellidos completos o parciales.'} actions={!academic && <div className="admin-settings-links"><button type="button" className="btn btn-outline" disabled={action.busy} onClick={() => action.run(() => download('/admin/student-register/template', 'plantilla-estudiantes.csv'))}><Download size={16} />Descargar plantilla</button><a className="btn btn-primary" href={href('importar-estudiantes')}><Upload size={16} />Importar estudiantes</a></div>} />
    {!academic && <Alert error={action.error} message={action.message} />}
    {!academic && <div className="admin-settings-links"><a className="btn btn-outline" href={href('estudiantes/cuentas')}><Users size={16} />Consultar cuentas de estudiantes</a><a className="btn btn-outline" href={href('importaciones')}><FileText size={16} />Historial de importaciones</a></div>}
    {academic && <Panel title="Administración institucional"><p className="muted">Accede a las configuraciones administrativas existentes del sistema.</p><div className="admin-settings-links"><a className="btn btn-outline" href={href('catalogos')}>Facultades y carreras</a><a className="btn btn-outline" href={href('requisitos')}>Configuración de requisitos</a><a className="btn btn-outline" href={href('plantillas')}>Plantillas institucionales</a><a className="btn btn-outline" href={href('firma-electronica')}>Configuración de firma electrónica</a></div></Panel>}
    <Alert error={catalog.error} onRetry={catalog.reload} />
    <RegisterList refresh={0} base="/admin" readOnly={academic} careerOptions={catalog.data?.carreras ?? []} />
  </>
}

export function AdminImportHistory() {
  const [page, setPage] = useState(1)
  const list = useAsync(() => api<{ data: ImportSummary[]; current_page: number; last_page: number; total: number }>('/admin/student-imports', { query: { page } }), [page])
  return <><PageHeader icon={FileText} kicker="ADMINISTRACIÓN" title="Historial de importaciones" subtitle="Lotes confirmados, estudiantes importados y registros rechazados. Los lotes históricos se identifican por su número." back="" actions={<a className="btn btn-primary" href={href('importar-estudiantes')}>Importar estudiantes</a>} /><Panel><Alert error={list.error} onRetry={list.reload} />{list.loading ? <Loading /> : list.data && <ImportTable rows={list.data.data} />}<Pager meta={list.data ?? undefined} onPage={setPage} /></Panel></>
}
