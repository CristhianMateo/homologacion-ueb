'use client'

import { ReactNode } from 'react'
import { ClipboardCheck, FileText, GraduationCap } from 'lucide-react'
import { href } from '@/lib/router'
import { PageHeader, Panel } from '@/components/app/ui'

const sections = [
  {path:'estudiantes', title:'Registrar solicitud', description:'Busca al estudiante por facultad y carrera y registra su Homologación.', icon:GraduationCap},
  {path:'solicitudes', title:'Recepción y seguimiento', description:'Recibe los documentos, revisa las observaciones y consulta el expediente.', icon:ClipboardCheck},
  {path:'decanato', title:'Consejo, resoluciones y entrega', description:'Continúa con el informe firmado, Consejo, resolución y entrega final.', icon:FileText},
]

export function SecretaryModule({section, children}:{section?:string;children?:ReactNode}) {
  return <><PageHeader icon={ClipboardCheck} kicker="SECRETARÍA DEL DECANATO" title="Homologación" subtitle="Registro, seguimiento y cierre del proceso en un solo módulo."/>
    <nav className="analysis-steps" aria-label="Secciones de Homologación">{sections.map(item=><a key={item.path} href={href(item.path)} className={section===item.path?'is-current':''} aria-current={section===item.path?'page':undefined}>{item.title}</a>)}</nav>
    {children ?? <div className="secretary-module-cards">{sections.map(({path,title,description,icon:Icon})=><Panel key={path} title={title}><Icon size={28}/><p>{description}</p><a className="btn btn-primary" href={href(path)}>Abrir {title.toLocaleLowerCase()}</a></Panel>)}</div>}
  </>
}
