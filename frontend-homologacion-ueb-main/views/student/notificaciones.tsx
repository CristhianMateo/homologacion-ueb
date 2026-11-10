'use client'

import { Bell } from 'lucide-react'

import { useEffect, useState } from 'react'
import { api, Paginated } from '@/lib/api'
import { formatDate } from '@/lib/format'
import { navigate } from '@/lib/router'
import { Alert, Empty, Loading, PageHeader, Pager, Panel, useAction, useAsync } from '@/components/app/ui'

type Notificacion = { id: string; data: { solicitud_id: number; evento: string; mensaje: string; url: string }; read_at: string | null; created_at: string }

export function StudentNotificaciones({base='/student/notificaciones'}:{base?:string}) {
  const [soloPendientes, setSoloPendientes] = useState(false)
  const [page, setPage] = useState(1)
  const list = useAsync(() => api<Paginated<Notificacion> & { sin_leer: number }>(base, { query: { page, sin_leer: soloPendientes ? 1 : undefined }, fresh: true }), [page, soloPendientes, base])
  const action = useAction()

  useEffect(() => {
    const refresh = () => { if (document.visibilityState !== 'hidden') void list.reload() }
    const timer = window.setInterval(refresh, 30000)
    window.addEventListener('focus', refresh)
    document.addEventListener('visibilitychange', refresh)
    return () => {
      window.clearInterval(timer)
      window.removeEventListener('focus', refresh)
      document.removeEventListener('visibilitychange', refresh)
    }
  }, [list.reload])

  async function abrir(n: Notificacion) {
    if (!n.read_at) {
      const result = await action.run(() => api(`${base}/${n.id}/leer`, { method: 'PATCH' }))
      if (!result) return
    }
    window.dispatchEvent(new Event('ueb:notifications-changed'))
    navigate(n.data.url.startsWith('decanato/')?n.data.url:`solicitudes/${n.data.solicitud_id}`)
  }

  async function marcar(n: Notificacion) {
    const result = await action.run(() => api(`${base}/${n.id}/leer`, { method: 'PATCH' }))
    if (!result) return
    window.dispatchEvent(new Event('ueb:notifications-changed'))
    await list.reload()
  }

  return (
    <>
      <PageHeader icon={Bell} kicker="AVISOS" title="Notificaciones" subtitle={list.data?.sin_leer ? `${list.data.sin_leer} sin leer` : undefined} />
      <Panel title="Bandeja" actions={<><button className="btn btn-ghost" onClick={() => void list.reload()} disabled={list.refreshing}>Actualizar</button><label className="check-inline"><input type="checkbox" checked={soloPendientes} onChange={(e) => { setSoloPendientes(e.target.checked); setPage(1) }} /> Solo sin leer</label></>}>
        <Alert error={list.error ?? action.error} onRetry={list.reload} />
        {list.loading && !list.data ? <Loading /> : list.data?.data.length ? (
          <ul className="notice-list">{list.data.data.map((n) => (
            <li key={n.id} className={n.read_at ? '' : 'unread'}>
              <button className="notice-main" onClick={() => abrir(n)}><strong>{n.data.mensaje}</strong><small>Solicitud #{n.data.solicitud_id} · {formatDate(n.created_at, true)}</small></button>
              {!n.read_at && <button className="btn btn-ghost" onClick={() => marcar(n)}>Marcar leída</button>}
            </li>
          ))}</ul>
        ) : <Empty>{soloPendientes ? 'No tienes notificaciones sin leer.' : 'No tienes notificaciones.'}</Empty>}
        <Pager meta={list.data?.meta} onPage={setPage} />
      </Panel>
    </>
  )
}
