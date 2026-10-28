// Se utiliza la misma lista en los formularios del coordinador y del estudiante.
export const academicCycles = Array.from({length: 10}, (_, index) => String(index + 1))

export function signatureLabel(doc: { firmado: boolean; paso_firma_completado?: boolean; firma_estado?: string | null; firma_revocacion_verificada?: boolean | null }) {
  if (doc.firmado) {
    if (doc.firma_estado === 'certificado_no_reconocido') return 'Firmado · certificado no reconocido'
    return doc.firma_revocacion_verificada === false ? 'Firma criptográfica válida' : 'Firma verificada'
  }
  return doc.paso_firma_completado ? 'Paso completado' : 'Sin firma verificada'
}

export const estadoLabels: Record<string, string> = {
  informe_pendiente_firma: 'Informe pendiente de firma',
  decanato_informe_pendiente_firma:'Informe pendiente de firma',
  decanato_informe_enviado:'Informe enviado a Secretaría',
  decanato_informe_recibido:'Informe recibido en Secretaría',
  decanato_resolucion_borrador:'Resolución en borrador',
  decanato_resolucion_enviada:'En revisión del Decano',
  decanato_resolucion_devuelta:'Resolución devuelta para corrección',
  decanato_resolucion_firmada:'Resolución firmada por el Decano',
  decanato_documentos_remitidos: 'Pendiente de finalización por el Coordinador',

  pendiente: 'Pendiente',
  en_revision: 'En revisión',
  observado: 'Observado',
  en_proceso: 'Análisis académico',
  aprobado: 'Aprobado',
  en_consejo: 'En Consejo',
  listo: 'Finalizado',
  revisado: 'Revisado',
  terminado: 'Terminado',
  en_recepcion: 'Recepción en Secretaría',
  pendiente_entrega: 'Pendiente de entrega del resultado',
  cerrado: 'Cerrado administrativamente',
  rechazado: 'Rechazado',
}

export const docEstadoLabels: Record<string, string> = {
  pendiente: 'Pendiente de entrega',
  presentado: 'Recibido',
  aprobado: 'Validado',
  observado: 'Observado',
}

export const conclusionLabels: Record<string, string> = {
  total: 'Homologación total',
  parcial: 'Homologación parcial',
  rechazada: 'Rechazada',
}

export function academicConclusion(tipoTramite: string | undefined, conclusion: string, credits: number) {
  if (tipoTramite === 'reconocimiento') {
    return credits === 0 ? 'Sin asignaturas reconocidas' : 'Reconocimiento de asignaturas por cambio de malla'
  }
  return conclusionLabels[conclusion] ?? conclusion
}

export function estadoLabel(estado?: string | null) {
  if (!estado) return 'Sin estado'
  return estadoLabels[estado] ?? docEstadoLabels[estado] ?? estado
}

export function estadoClass(estado?: string | null) {
  if (estado === 'aprobado' || estado === 'listo' || estado === 'terminado' || estado === 'cerrado' || estado === 'revisado') return 'approved'
  if (estado === 'pendiente' || estado === 'en_revision' || estado === 'presentado') return 'received'
  if (estado === 'rechazado') return 'rejected'
  return ''
}

export function initials(name?: string | null) {
  if (!name) return '?'
  const parts = name.trim().split(/\s+/)
  return ((parts[0]?.[0] ?? '') + (parts.length > 2 ? parts[2][0] : parts[1]?.[0] ?? '')).toUpperCase()
}

export function firstName(name?: string | null) {
  return name?.trim().split(/\s+/)[0] ?? ''
}

export function formatDate(value?: string | null, withTime = false) {
  if (!value) return '—'
  const date = new Date(value)
  if (Number.isNaN(date.getTime())) return value
  return date.toLocaleDateString('es-EC', {
    day: '2-digit', month: 'short', year: 'numeric',
    ...(withTime ? { hour: '2-digit', minute: '2-digit' } : {}),
  })
}

export function todayLabel() {
  const text = new Date().toLocaleDateString('es-EC', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })
  return text.charAt(0).toUpperCase() + text.slice(1)
}

export function greeting() {
  const hour = new Date().getHours()
  if (hour < 12) return 'Buenos días'
  if (hour < 19) return 'Buenas tardes'
  return 'Buenas noches'
}
