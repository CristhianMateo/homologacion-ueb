'use client'

import { FormEvent, useEffect, useState } from 'react'
import { api } from '@/lib/api'
import { Alert, Field, Loading, Panel, fieldError, useAction, useAsync } from '@/components/app/ui'

type Status = { enabled: boolean; available: boolean; configured: boolean; mode: string; environment: string; system: string; service_url: string; api_url: string; api_key_configured: boolean; callback_key_configured: boolean; callback_url: string; callback_https: boolean; reason: string | null; runtime_ready: boolean }

export function FirmaEcConfiguration() {
  const current = useAsync(() => api<{data: Status}>('/admin/firmaec-configuration').then(result => result.data), [])
  const action = useAction()
  const [enabled, setEnabled] = useState(false)
  const [mode, setMode] = useState('descentralizada')
  const [environment, setEnvironment] = useState('pruebas')
  const [system, setSystem] = useState('')
  const [serviceUrl, setServiceUrl] = useState('')
  const [apiUrl, setApiUrl] = useState('')
  const [apiKey, setApiKey] = useState('')
  const [callbackKey, setCallbackKey] = useState('')
  const [password, setPassword] = useState('')
  const [confirmed, setConfirmed] = useState(false)

  useEffect(() => {
    const value = current.data
    if (!value || typeof value.enabled !== 'boolean') return
    setEnabled(value.enabled); setMode(value.mode); setEnvironment(value.environment); setSystem(value.system); setServiceUrl(value.service_url); setApiUrl(value.api_url)
  }, [current.data])

  async function save(event: FormEvent) {
    event.preventDefault()
    try {
      const result = await action.run(() => api<{data: Status; message: string}>('/admin/firmaec-configuration', { method: 'POST', body: { enabled, mode, environment, system, service_url: serviceUrl, api_url: apiUrl, api_key: apiKey || null, callback_key: callbackKey || null, current_password: password, confirmar: confirmed } }), 'Configuración FirmaEC guardada. Comprueba la conexión firmando un documento.')
      if (result) { setConfirmed(false); current.reload() }
    } finally { setPassword(''); setApiKey(''); setCallbackKey('') }
  }

  return <Panel title="Integración con FirmaEC">
    <Alert error={current.error ?? action.error} message={action.message} />
    <p>FirmaEC abre su aplicación en el equipo del firmante y devuelve el PDF a este sistema. El servicio institucional debe estar registrado y habilitado.</p>
    <p>Solicita a TI el nombre registrado del sistema, la URL del servicio y, en modalidad descentralizada, la URL del componente API. Las claves se introducen aquí y se guardan cifradas; nunca se muestran al firmante.</p>
    <details><summary>Datos que TI debe configurar en FirmaEC</summary><p>Registrar el sistema con su clave de envío, la URL completa de retorno indicada abajo y una clave de retorno independiente (campo apikeyrest del sistema en FirmaEC). La clave de envío se entrega a esta aplicación en texto original; FirmaEC administra su hash según su configuración.</p><p>Habilitar HTTPS, acceso de red entre ambos servidores y las autoridades, revocaciones y servicios de tiempo utilizados por FirmaEC. Instalar la aplicación actual de FirmaEC en los equipos de Coordinación y Decanato.</p><p><a href="https://www.firmadigital.gob.ec/informacion-para-desarrolladores/" target="_blank" rel="noopener noreferrer">Documentación oficial de integración</a></p></details>
    {current.loading ? <Loading /> : <>
      <p role="status">{current.data?.available ? 'Configuración lista para intentar la conexión. Falta acreditar el funcionamiento con una firma real.' : current.data?.reason || 'FirmaEC pendiente de configuración.'}</p>
      <p>URL de retorno que debe registrarse: <code>{current.data?.callback_url || 'Pendiente de configurar la URL del backend'}</code></p>
      {current.data && !current.data.callback_https && <p role="alert">El backend necesita su dirección pública HTTPS en APP_URL para recibir el retorno de FirmaEC. La dirección local de desarrollo no es accesible desde un servicio externo.</p>}
      <form className="form-grid firmaec-configuration" onSubmit={save}>
        <label><input type="checkbox" checked={enabled} disabled={action.busy} onChange={event => setEnabled(event.target.checked)} /> Habilitar FirmaEC institucional</label>
        <Field label="Modalidad"><select value={mode} disabled={action.busy} onChange={event => setMode(event.target.value)}><option value="descentralizada">Descentralizada · servidor institucional</option><option value="centralizada">Centralizada · servicio MINTEL autorizado</option></select></Field>
        <Field label="Entorno"><select value={environment} disabled={action.busy} onChange={event => setEnvironment(event.target.value)}><option value="pruebas">Pruebas</option><option value="produccion">Producción</option></select></Field>
        <Field label="Nombre del sistema registrado en FirmaEC" required={enabled} error={fieldError(action.error, 'system')}><input name="firmaec_system" required={enabled} maxLength={80} pattern="[a-zA-Z0-9][a-zA-Z0-9_-]*" value={system} disabled={action.busy} onChange={event => setSystem(event.target.value)} /></Field>
        <Field label="URL HTTPS de firmadigital-servicio" required={enabled} error={fieldError(action.error, 'service_url')} hint="URL base que termina en /servicio. La aplicación añade /documentos."><input name="firmaec_service_url" type="url" required={enabled} maxLength={500} value={serviceUrl} disabled={action.busy} onChange={event => setServiceUrl(event.target.value)} /></Field>
        {mode === 'descentralizada' && <Field label="URL HTTPS de firmadigital-api" required={enabled} error={fieldError(action.error, 'api_url')} hint="URL base que termina en /api; la aplicación de escritorio la utiliza para conectarse al servicio institucional."><input name="firmaec_api_url" type="url" required={enabled} maxLength={500} value={apiUrl} disabled={action.busy} onChange={event => setApiUrl(event.target.value)} /></Field>}
        <Field label="Clave API para enviar documentos" required={enabled && !current.data?.api_key_configured} error={fieldError(action.error, 'api_key')} hint={current.data?.api_key_configured ? 'Ya existe una clave guardada. Deja vacío para conservarla.' : 'Solicítala a TI; no es la contraseña de ningún certificado.'}><input name="firmaec_api_key" type="password" autoComplete="new-password" required={enabled && !current.data?.api_key_configured} minLength={16} maxLength={512} value={apiKey} disabled={action.busy} onChange={event => setApiKey(event.target.value)} /></Field>
        <Field label="Clave API de retorno (apikeyrest)" required={enabled && !current.data?.callback_key_configured} error={fieldError(action.error, 'callback_key')} hint={current.data?.callback_key_configured ? 'Ya existe una clave guardada. Deja vacío para conservarla.' : 'Debe coincidir con apikeyrest registrado en FirmaEC. Usa una clave distinta de la de envío.'}><input name="firmaec_callback_key" type="password" autoComplete="new-password" required={enabled && !current.data?.callback_key_configured} minLength={16} maxLength={512} value={callbackKey} disabled={action.busy} onChange={event => setCallbackKey(event.target.value)} /></Field>
        <Field label="Contraseña del Administrador para configurar FirmaEC" required><input name="firmaec_admin_password" type="password" autoComplete="current-password" required value={password} disabled={action.busy} onChange={event => setPassword(event.target.value)} /></Field>
        <label><input type="checkbox" checked={confirmed} required disabled={action.busy} onChange={event => setConfirmed(event.target.checked)} /> Confirmo la configuración del servicio institucional. Cambiarla invalida los intentos de firma pendientes.</label>
        <div className="form-actions"><button className="btn btn-primary" disabled={action.busy || !confirmed}>{action.busy ? 'Guardando FirmaEC…' : 'Guardar configuración FirmaEC'}</button></div>
      </form>
    </>}
  </Panel>
}
