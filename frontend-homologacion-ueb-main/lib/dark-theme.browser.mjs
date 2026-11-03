import { test } from 'node:test'
import assert from 'node:assert/strict'
import { writeFile } from 'node:fs/promises'
import { resolve } from 'node:path'
import { withBrowser } from './browser-harness.mjs'

const catalog = { facultades: [{id:1,nombre:'Facultad de prueba',activa:true}], carreras:[{id:1,facultad_id:1,nombre:'Software',activa:true,modalidades:[]}], modalidades:[], tramites:[], coordinaciones:[], carreras_origen:[] }
const curriculum = {id:1,nombre:'Plan de Software',tipo:'institucional',activa:true,carrera:{id:1,nombre:'Software',numero_ciclos:8,facultad:{id:1,nombre:'Facultad de prueba'}},asignaturas:[]}
const user = {id:2,nombres:'Ana',apellidos:'Torres',nombres_completos:'Ana Torres',email:'ana@example.test',cedula:'TEST002',roles:['coordinador'],cuenta_activa:true,created_at:'2026-10-27T12:00:00Z',carreras_coordinadas:[]}
function mock(role) {
  return `localStorage.setItem('ueb-workspace-preferences',JSON.stringify({theme:'dark'}));
  const original=window.fetch.bind(window);window.fetch=async(url,options={})=>{
    const path=new URL(typeof url==='string'?url:url.url,location.origin).pathname.split('/api/v1')[1];
    if(!path)return original(url,options);
    const meta={current_page:1,last_page:1,total:1};
    if(path==='/me')return Response.json({user:{...${JSON.stringify(user)},roles:['${role}'],carreras_coordinadas:[{id:1,nombre:'Software',numero_ciclos:8}]}});
    if(path==='/admin/dashboard')return Response.json({data:{usuarios:{total:1,activos:1,inactivos:0,por_rol:[]},estudiantes:{total:1},carreras:{activas:1},importaciones:{total:1,recientes:[{id:1,confirmado_at:'2026-10-27',resultado:{creados:1,existentes:0,errores:0}}]},usuarios_recientes:[${JSON.stringify(user)}]}});
    if(path==='/roles')return Response.json({data:[{id:1,nombre:'coordinador'}]});
    if(path==='/notifications'||path==='/student/notificaciones')return Response.json({data:[{id:'notice-1',data:{solicitud_id:40,mensaje:'Documento recibido para revision',url:'decanato/40'},read_at:null,created_at:'2026-10-27T12:00:00Z'}],meta,sin_leer:1});
    if(path==='/admin/users')return Response.json({data:[${JSON.stringify(user)}],meta});
    if(path==='/coordinator/student-register/cycle-summary')return Response.json({data:{total:1,con_ciclo:0,sin_ciclo:1,ciclos:Array.from({length:8},(_,i)=>({ciclo:i+1,total:0}))}});
    if(path==='/coordinator/student-register')return Response.json({data:[{id:1,nombres:'Ana',apellidos:'Torres',cedula:'TEST002',email:'ana@example.test',ciclo_academico:null,carrera_id:1,carrera:{id:1,nombre:'Software',numero_ciclos:8},reconocimiento_activo_id:40}],...meta});
    if(path.endsWith('/catalogs')||path.endsWith('/catalog'))return Response.json({data:${JSON.stringify(catalog)}});
    if(path.endsWith('/curricula/1'))return Response.json({data:${JSON.stringify(curriculum)}});
    if(path.endsWith('/curricula'))return Response.json({data:[${JSON.stringify(curriculum)}],meta});
    if(path==='/decanato/solicitudes/40')return Response.json({data:{id:1,solicitud_id:40,estado:'resolucion_enviada',solicitud:{estudiante:{nombres_completos:'Ana Torres'},carrera:{nombre:'Software'}}},documentos:[{id:1,tipo:'resolucion',version:1,plantilla_id:1,firmado:false,pdf_disponible:true}],eventos:[{id:1,responsable:'Secretaria',observacion:'Documento remitido para revision',created_at:'2026-10-27'}],decanos:[],firma_disponible:false});
    if(path==='/document-signatures/1/demonstration')return Response.json({available:false});
    return Response.json({data:[],meta:{...meta,total:0},current_page:1,last_page:1,total:0,sin_leer:0});
  };`
}

// Inspect rendered text against the actual composited background, including nested badges.
const audit = `(() => {
  const rgb=value=>(value.match(/[\\d.]+/g)||[]).map(Number);
  const luminance=c=>c.slice(0,3).map(v=>{v/=255;return v<=.04045?v/12.92:((v+.055)/1.055)**2.4}).reduce((s,v,i)=>s+v*[.2126,.7152,.0722][i],0);
  const background=element=>{
    let result=[255,255,255], chain=[];
    for(let node=element;node;node=node.parentElement)chain.unshift(node);
    for(const node of chain){const color=rgb(getComputedStyle(node).backgroundColor),alpha=color[3]??1;result=result.map((v,i)=>(color[i]??0)*alpha+v*(1-alpha))}
    return result;
  };
  const failures=[],walker=document.createTreeWalker(document.querySelector('.dashboard-shell'),NodeFilter.SHOW_TEXT);
  while(walker.nextNode()){
    const node=walker.currentNode,element=node.parentElement,text=node.textContent.trim();
    if(!text||element.closest('svg,script,style,[disabled],.sr-only'))continue;
    const range=document.createRange();range.selectNodeContents(node);if(!range.getBoundingClientRect().height)continue;
    let gradient=false;for(let p=element;p;p=p.parentElement){if(getComputedStyle(p).backgroundImage!=='none')gradient=true}if(gradient)continue;
    const style=getComputedStyle(element),fg=rgb(style.color),bg=background(element),alpha=fg[3]??1;
    const front=luminance(bg.map((v,i)=>fg[i]*alpha+v*(1-alpha))),back=luminance(bg),ratio=(Math.max(front,back)+.05)/(Math.min(front,back)+.05);
    const large=parseFloat(style.fontSize)>=24||(parseFloat(style.fontSize)>=18.66&&parseInt(style.fontWeight)>=700);
    if(ratio<(large?3:4.5))failures.push({text:text.slice(0,65),class:element.className,ratio:Number(ratio.toFixed(2))});
  }
  return failures;
})()`

for (const [role,path,ready] of [
  ['administrador','','.admin-stat'],
  ['administrador','usuarios','.data-table tbody strong'],
  ['administrador','usuarios/nuevo','.admin-user-form'],
  ['administrador','mallas','.admin-curriculum-filters'],
  ['administrador','mallas/1','.curriculum-csv-help'],
  ['secretaria','decanato','.secretary-inbox-empty'],
  ['decano','decanato/40','.decanato-history-person'],
  ['coordinador','mallas/1','.curriculum-csv-help'],
  ['coordinador','reconocimiento','.recognition-overview'],
  ['estudiante','','.dashboard-section'],
  ['estudiante','notificaciones','.notice-list'],
  ['coordinador','notificaciones','.notice-list'],
]) {
  test(`tema oscuro: contraste de ${role} en ${path||'inicio'}`,{timeout:60000},async()=>{
    await withBrowser(mock(role),path,async({until,evaluate,send})=>{
      await until(`document.documentElement?.dataset.theme==='dark'&&document.querySelector('${ready}')`)
      assert.deepEqual(await evaluate(audit),[])
      if(role==='administrador'&&path==='mallas')assert.equal(await evaluate("parseFloat(getComputedStyle(document.querySelector('.curriculum-search-input input')).paddingLeft)>=35"),true)
      assert.deepEqual(await evaluate(`Array.from(document.querySelectorAll('.admin-card,.admin-curriculum-filters,.panel-head,.search-input,.csv-instructions li,.decanato-history article')).filter(element=>{const rgba=getComputedStyle(element).backgroundColor.match(/[\\d.]+/g).map(Number);return (rgba[3]??1)>0&&Math.max(...rgba.slice(0,3))>100}).map(element=>element.className)`),[])
      const screenshot=await send('Page.captureScreenshot',{format:'png'})
      await writeFile(resolve(`../backend-homologacion-main/storage/framework/cache/dark-${role}-${path.replaceAll('/','-')||'inicio'}.png`),Buffer.from(screenshot.data,'base64'))
      await evaluate("document.documentElement.classList.add('a11y-contrast')")
      assert.deepEqual(await evaluate(audit),[])
      await send('Emulation.setDeviceMetricsOverride',{width:390,height:844,deviceScaleFactor:1,mobile:true})
      assert.equal(await evaluate('document.documentElement.scrollWidth<=innerWidth'),true)
      await evaluate("document.documentElement.classList.remove('a11y-contrast');document.querySelector('.accessibility-preferences summary').click();Array.from(document.querySelectorAll('.theme-options button')).find(button=>button.textContent==='Claro').click()")
      await until("document.documentElement.dataset.theme==='light'")
      assert.equal(await evaluate("getComputedStyle(document.querySelector('.dashboard-main')).backgroundColor==='rgb(14, 23, 38)'"),false)
    })
  })
}
