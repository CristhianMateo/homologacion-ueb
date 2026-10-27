'use client'
import { FormEvent, useState } from 'react'
import { api } from '@/lib/api'
import { Alert, Field, useAction } from './ui'
export function DemonstrationSignature({id,authorization,onSigned}:{id:number;authorization:{sha256:string;version:number};onSigned:()=>void}) {
 const action=useAction();const [confirming,setConfirming]=useState(false);const [password,setPassword]=useState('')
 async function submit(event:FormEvent){event.preventDefault();try{const result=await action.run(()=>api(`/document-signatures/${id}/demonstration`,{method:'POST',body:{...authorization,current_password:password,confirmar:true}}),'Paso completado correctamente.');if(result){setConfirming(false);onSigned()}}finally{setPassword('')}}
 return <div className="document-signature"><Alert error={action.error} message={action.message}/>{!confirming?<button type="button" className="btn btn-primary" onClick={()=>setConfirming(true)}>Firmar</button>:<form className="form-grid" onSubmit={submit}><p>Confirma que revisaste el documento y deseas continuar con esta versión.</p><Field label="Contraseña de acceso al sistema UEB" required><input name="demonstration_password" autoComplete="current-password" type="password" required value={password} disabled={action.busy} onChange={e=>setPassword(e.target.value)}/></Field><div className="form-actions"><button type="button" className="btn btn-outline" disabled={action.busy} onClick={()=>{setConfirming(false);setPassword('')}}>Cancelar</button><button className="btn btn-primary" disabled={action.busy}>{action.busy?'Procesando…':'Confirmar paso'}</button></div></form>}</div>
}
