import { test } from 'node:test'
import assert from 'node:assert/strict'
import { withBrowser } from './browser-harness.mjs'
import { writeFile } from 'node:fs/promises'
import { resolve } from 'node:path'

const catalog = {facultades:[{id:1,nombre:'Ingeniería',activa:true},{id:2,nombre:'Administración',activa:true}],carreras:[{id:1,nombre:'Software',activa:true,facultad_id:1,numero_ciclos:8,modalidades:[{id:1,nombre:'Presencial',activa:true}]},{id:2,nombre:'Contabilidad',activa:true,facultad_id:2,numero_ciclos:10,modalidades:[]}]}

test('catálogos muestra solo activos, permite consultar el historial y registrar otra facultad', {timeout:60000},async()=>{
  await withBrowser(`
    const catalog={facultades:[{id:1,nombre:'Ciencias Administrativas',activa:true},{id:2,nombre:'Salud histórica',activa:false}],carreras:[{id:1,nombre:'Contabilidad',activa:true},{id:2,nombre:'Enfermería histórica',activa:false}],modalidades:[{id:1,nombre:'Presencial',activa:true}],tramites:[]};
    const original=window.fetch.bind(window);window.fetch=async(url,options={})=>{
      const path=new URL(typeof url==='string'?url:url.url,location.origin).pathname.split('/api/v1')[1];
      if(!path)return original(url,options);
      if(path==='/me')return Response.json({user:{id:1,nombres_completos:'Administrador',roles:['administrador'],cuenta_activa:true}});
      if(path==='/admin/catalogs/facultades'&&options.method==='POST'){
        const record={id:3,...JSON.parse(options.body)};catalog.facultades.push(record);return Response.json({data:record},{status:201});
      }
      if(path==='/admin/catalogs')return Response.json({data:catalog});
      return Response.json({data:[],sin_leer:0});
    };
  `,'catalogos',async({until,evaluate,fill})=>{
    await until("document.querySelector('.data-table tbody tr')")
    const rows=()=>evaluate("Array.from(document.querySelectorAll('.data-table tbody tr td:first-child')).map(e=>e.textContent)")
    assert.deepEqual(await rows(),['Ciencias Administrativas'])
    await evaluate("document.querySelector('.table-action-menu summary').click()")
    assert.equal(await evaluate("document.querySelector('.table-action-menu').open"), true)
    assert.equal(await evaluate("document.querySelector('.table-action-menu button[aria-label=\"Eliminar Ciencias Administrativas\"]').getClientRects().length > 0"), true)
    await evaluate("document.querySelector('.table-action-menu summary').click()")
    await evaluate("document.querySelector('.panel input[type=checkbox]').click()")
    assert.deepEqual(await rows(),['Ciencias Administrativas','Salud histórica'])
    await evaluate("document.querySelector('.panel input[type=checkbox]').click()")
    await evaluate("Array.from(document.querySelectorAll('.catalog-tabs button')).find(b=>b.textContent.includes('Carreras')).click()")
    assert.deepEqual(await rows(),['Contabilidad'])
    await evaluate("Array.from(document.querySelectorAll('.catalog-tabs button')).find(b=>b.textContent.includes('Facultades')).click()")
    await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent.includes('Nueva facultad')).click()")
    await fill('form input[maxlength="150"]','Nueva Facultad de Ingeniería')
    await evaluate("document.querySelector('form').requestSubmit()")
    await until("Array.from(document.querySelectorAll('.data-table tbody tr')).some(e=>e.textContent.includes('Nueva Facultad de Ingeniería'))")
    assert.deepEqual(await rows(),['Ciencias Administrativas','Nueva Facultad de Ingeniería'])
  })
})

test('compara mallas lado a lado y guarda grupos de origen sin elegir modalidad', {timeout:60000},async()=>{
  await withBrowser(`
    window.__rows=[];window.__bodies=[];window.__requests=[];
    const origin={id:1,nombre:'Malla de origen 2024',tipo:'origen',activa:true,asignaturas:[{id:11,codigo_asignatura:'ORI-1',nombre_asignatura:'Contabilidad básica',numero_creditos:2,nivel_ciclo:1},{id:12,codigo_asignatura:'ORI-2',nombre_asignatura:'Práctica contable',numero_creditos:2,nivel_ciclo:2},{id:13,codigo_asignatura:'ORI-3',nombre_asignatura:'Matemática',numero_creditos:4,nivel_ciclo:1}]};
    const destination={id:2,nombre:'Malla UEB 2026',tipo:'institucional',activa:true,asignaturas:[{id:21,codigo_asignatura:'UEB-1',nombre_asignatura:'Fundamentos de contabilidad',numero_creditos:4,nivel_ciclo:1}]};
    const ref=(a,m)=>({id:a.id,codigo:a.codigo_asignatura,nombre:a.nombre_asignatura,creditos:a.numero_creditos,nivel_ciclo:a.nivel_ciclo,malla:{id:m.id,nombre:m.nombre}});
    const original=window.fetch.bind(window);window.fetch=async(url,options={})=>{const parsed=new URL(typeof url==='string'?url:url.url,location.origin),path=parsed.pathname.split('/api/v1')[1];if(!path)return original(url,options);
      window.__requests.push(path);
      if(path==='/me')return Response.json({user:{id:4,nombres_completos:'Coordinador',roles:['coordinador'],cuenta_activa:true}});
      if(path==='/coordinator/solicitudes/40')return Response.json({data:{id:40,estudiante:{id:5,nombres_completos:'Ana Perez'},carrera:{id:1,nombre:'Contabilidad'},tramite:{id:1,tipo_tramite:{nombre:'reconocimiento'},tipo_proceso:{nombre:'malla_a_malla'}},estado_actual:{nombre:'en_proceso'},created_at:'2026-10-26T12:00:00Z'}});
      if(path==='/coordinator/curricula')return Response.json({data:parsed.searchParams.get('tipo')==='origen'?[origin]:[destination],meta:{current_page:1,last_page:1,total:1}});
      if(path==='/coordinator/solicitudes/40/comparisons'||path==='/coordinator/comparisons/1'){
        if(options.method==='POST'||options.method==='PUT'){const body=JSON.parse(options.body);window.__bodies.push(body);const grades=Object.values(body.calificaciones_origen);const average=Math.round(grades.reduce((sum,grade)=>sum+grade,0)/grades.length*100)/100;window.__rows=[{id:1,asignatura_origen:ref(origin.asignaturas[0],origin),asignaturas_origen:origin.asignaturas.filter(a=>body.asignaturas_origen_ids.includes(a.id)).map(a=>ref(a,origin)),asignatura_destino:ref(destination.asignaturas[0],destination),porcentaje_coincidencia:90,calificaciones_origen:body.calificaciones_origen,calificacion_origen:average,calificacion_destino:average,observacion:null}]}
        return Response.json({data:window.__rows});
      }return Response.json({data:[],sin_leer:0});
    };
  `,'solicitudes/40',async({until,evaluate,fill,send})=>{
    await until("document.querySelector('.manual-comparison-form')")
    assert.equal(await evaluate("(()=>{const button=document.querySelector('.comparison-preview-trigger'),head=button.closest('.panel-head');return !!button.querySelector('svg')&&button.getBoundingClientRect().left>head.getBoundingClientRect().left+head.clientWidth/2})()"),true)
    await evaluate("document.querySelector('.comparison-preview-trigger').click()")
    await until("document.querySelector('dialog:modal .comparison-preview-empty')")
    await send('Input.dispatchKeyEvent',{type:'keyDown',key:'Escape',code:'Escape',windowsVirtualKeyCode:27})
    await send('Input.dispatchKeyEvent',{type:'keyUp',key:'Escape',code:'Escape',windowsVirtualKeyCode:27})
    await until("!document.querySelector('.comparison-preview-dialog')")
    await until("document.activeElement===document.querySelector('.comparison-preview-trigger')")
    await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent==='1. Elegir mallas').click()")
    await until("document.querySelector('.analysis-stage select')")
    await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent==='Continuar a equivalencias').click()")
    await until("document.querySelectorAll('.curriculum-side').length===2")
    assert.equal(await evaluate("(()=>{const [a,b]=document.querySelectorAll('.curriculum-side');const left=a.getBoundingClientRect(),right=b.getBoundingClientRect();return Math.abs(left.top-right.top)<5&&left.right<=right.left})()"),true)
    assert.equal(await evaluate("document.querySelector('select[aria-label=\"Modalidad de comparación\"]')"),null)
    await evaluate("document.querySelectorAll('.curriculum-side input[type=checkbox]')[0].click()")
    await evaluate("document.querySelectorAll('.curriculum-side input[type=checkbox]')[1].click()")
    assert.equal(await evaluate("document.querySelectorAll('.curriculum-side input[type=checkbox]')[2].disabled"),true)
    await evaluate("document.querySelector('input[name=comparison-destination]').click()")
    await evaluate("document.querySelector('button[aria-label=\"90 % de similitud\"]').click()")
    await fill('input[id="origin-grade-11"]','7.1')
    await fill('input[id="origin-grade-12"]','7.1')
    assert.equal(await evaluate("document.querySelector('input[name=calificacion_destino]')"),null)
    await evaluate("document.querySelector('.manual-comparison-form').requestSubmit()")
    await until("Array.from(document.querySelectorAll('button')).some(b=>b.textContent==='Confirmar y guardar automáticamente')")
    await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent==='Confirmar y guardar automáticamente').click()")
    await until('window.__bodies.length===1')
    assert.deepEqual(await evaluate('window.__bodies[0].asignaturas_origen_ids'),[11,12])
    assert.equal(await evaluate("'comparison_mode' in window.__bodies[0]"),false)
    assert.deepEqual(await evaluate("window.__bodies[0].calificaciones_origen"),{'11':7.1,'12':7.1})
    assert.equal(await evaluate("'calificacion_destino' in window.__bodies[0]"),false)
    await until("document.querySelector('.correspondence-table')")
    assert.deepEqual(await evaluate("Array.from(document.querySelectorAll('.correspondence-table thead tr:last-child th')).map(th=>th.textContent)"),['No.','Ciclo','Asignatura','Calif.','Ciclo','Asignatura','Calif.','Resultado','Similitud (%)'])
    assert.deepEqual(await evaluate("Array.from(document.querySelectorAll('.correspondence-table tbody td:nth-child(4) div')).map(node=>node.textContent)"),['7,1','7,1'])
    assert.equal(await evaluate("document.querySelector('.correspondence-table tbody td:nth-child(7)').textContent"),'7,1')
    await evaluate("document.querySelector('.comparison-preview-trigger').click()")
    await until("document.querySelector('dialog:modal .equivalence-table')")
    assert.deepEqual(await evaluate("Array.from(document.querySelectorAll('dialog .equivalence-table tbody td:nth-child(4) div')).map(node=>node.textContent)"),['7,1','7,1'])
    assert.equal(await evaluate("document.querySelectorAll('dialog .equivalence-table button,dialog .equivalence-table small').length"),0)
    assert.equal(await evaluate("document.querySelector('dialog .equivalence-table tbody td:nth-child(8)').textContent"),'Aprueba')
    assert.equal(await evaluate("getComputedStyle(document.querySelector('dialog .equivalence-table tbody td:first-child')).backgroundColor"),'rgb(250, 230, 217)')
    assert.equal(await evaluate("getComputedStyle(document.querySelector('dialog .equivalence-table tbody td:last-child')).backgroundColor"),'rgb(227, 239, 216)')
    assert.equal(await evaluate("document.querySelectorAll('dialog .equivalence-table tbody tr:first-child td').length"),9)
    assert.match(await evaluate("document.querySelector('dialog .comparison-similarity').textContent"),/%/)
    assert.equal(await evaluate("getComputedStyle(document.querySelector('dialog .equivalence-table thead th')).color"),'rgb(23, 33, 43)')
    const previewCapture=await send('Page.captureScreenshot',{format:'png'})
    await writeFile(resolve('../backend-homologacion-main/storage/framework/cache/comparison-preview-desktop.png'),Buffer.from(previewCapture.data,'base64'))
    assert.equal(await evaluate("window.__requests.some(path=>path.includes('comparative-preview'))"),false)
    assert.equal(await evaluate("document.body.textContent.includes('Solicita al Administrador cargar y validar el Formato V')"),false)
    await evaluate("document.querySelector('[aria-label=\"Cerrar vista previa\"]').click()")
    assert.equal(await evaluate("document.querySelector('.correspondence-table tbody td:nth-child(3)').textContent.includes('Práctica contable')"),true)
    await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent==='Continuar a revisión final').click()")
    await until("!document.querySelector('.manual-comparison-form')")
    await evaluate("document.querySelector('.correspondence-table').scrollIntoView({block:'end'})")
    assert.equal(await evaluate("document.querySelectorAll('.correspondence-table tbody .row-actions button').length"),1)
    await evaluate("document.querySelector('.correspondence-table button[aria-label^=\"Editar comparación de\"]').click()")
    await until("document.querySelectorAll('.curriculum-side input[type=checkbox]:checked').length===2")
    assert.equal(await evaluate("Array.from(document.querySelectorAll('.comparison-save button')).some(button=>button.textContent==='Eliminar equivalencia')"),true)
    await until("document.activeElement===document.querySelector('.manual-comparison-form')")
    assert.equal(await evaluate("document.querySelector('input[id=origin-grade-11]').value"),'7.1')
    await until("Math.abs(document.querySelector('.manual-comparison-form').getBoundingClientRect().top)<100")
    await evaluate("document.querySelector('.equivalence-summary').scrollIntoView({block:'center'})")
    const capture=await send('Page.captureScreenshot',{format:'png'})
    await writeFile(resolve('../backend-homologacion-main/storage/framework/cache/review-comparison-desktop.png'),Buffer.from(capture.data,'base64'))
    await evaluate("document.querySelectorAll('.curriculum-side input[type=checkbox]')[1].click()")
    await fill('input[id=origin-grade-11]','8.5')
    await evaluate("document.querySelector('.manual-comparison-form').requestSubmit()")
    await until("Array.from(document.querySelectorAll('button')).some(b=>b.textContent==='Confirmar y guardar automáticamente')")
    await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent==='Confirmar y guardar automáticamente').click()")
    await until('window.__bodies.length===2')
    assert.deepEqual(await evaluate('window.__bodies[1].asignaturas_origen_ids'),[11])
    assert.deepEqual(await evaluate("window.__bodies[1].calificaciones_origen"),{'11':8.5})
    assert.equal(await evaluate("'calificacion_destino' in window.__bodies[1]"),false)
    await send('Emulation.setDeviceMetricsOverride',{width:390,height:1000,deviceScaleFactor:1,mobile:true})
    assert.equal(await evaluate('document.documentElement.scrollWidth<=innerWidth'),true)
    await evaluate("document.querySelector('.comparison-preview-trigger').click()")
    await until("document.querySelector('dialog:modal .equivalence-table')")
    assert.deepEqual(await evaluate("(()=>{const dialog=document.querySelector('dialog'),wrap=dialog.querySelector('.table-wrap');return {width:dialog.getBoundingClientRect().width<=innerWidth,contained:dialog.scrollWidth<=dialog.clientWidth,scrollable:wrap.scrollWidth>wrap.clientWidth}})()"),{width:true,contained:true,scrollable:true})
    await evaluate("document.querySelector('[aria-label=\"Cerrar vista previa\"]').click()")
  })
})

test('registro manual filtra las carreras por facultad y exige confirmar antes de guardar', {timeout:60000}, async()=>{
  await withBrowser(`
    window.__saved=null;const original=window.fetch.bind(window);window.fetch=async(url,options={})=>{const path=new URL(typeof url==='string'?url:url.url,location.origin).pathname.split('/api/v1')[1];if(!path)return original(url,options);
      if(path==='/me')return Response.json({user:{id:3,nombres_completos:'Administradora',roles:['administrador'],cuenta_activa:true}});
      if(path==='/admin/catalogs')return Response.json({data:${JSON.stringify(catalog)}});
      if(path==='/admin/student-register'&&options.method==='POST'){window.__saved=JSON.parse(options.body);return Response.json({data:{id:7},message:'Estudiante registrado en el padrón.'},{status:201})}
      if(path==='/admin/student-register')return Response.json({data:[],current_page:1,last_page:1,total:0});return Response.json({data:[],sin_leer:0});
    };
  `,'importar-estudiantes',async({until,evaluate,fill,send})=>{
    await until("Array.from(document.querySelectorAll('button')).some(b=>b.textContent==='Registro manual')")
    await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent==='Registro manual').click()")
    await until("document.querySelector('.manual-student-register')")
    assert.equal(await evaluate("document.querySelector('select[name=carrera_id]').disabled"),true)
    await fill('select[name=facultad_id]','1')
    assert.deepEqual(await evaluate("Array.from(document.querySelector('select[name=carrera_id]').options).map(o=>o.value)"),['','1'])
    await fill('select[name=carrera_id]','1')
    assert.equal(await evaluate("document.querySelector('select[name=ciclo_academico]').options.length"),9)
    await fill('select[name=tipo_identificacion]','pasaporte')
    for(const [field,value] of Object.entries({cedula:'MANUAL001',nombres:'Ana',apellidos:'Perez',email:'manual@example.test'}))await fill(`input[name=${field}]`,value)
    await evaluate("document.querySelector('.manual-student-register').requestSubmit()")
    await until("document.body.textContent.includes('Confirmar registro manual')")
    assert.equal(await evaluate('window.__saved'),null)
    await evaluate("document.querySelector('.manual-student-register').requestSubmit()")
    await until('window.__saved!==null')
    assert.deepEqual(await evaluate('({career:window.__saved.carrera_id,faculty:window.__saved.facultad_id,phone:window.__saved.numero_celular,cycle:window.__saved.ciclo_academico,confirmed:window.__saved.confirmar})'),{career:1,faculty:1,phone:null,cycle:null,confirmed:true})
    await send('Emulation.setDeviceMetricsOverride',{width:390,height:1000,deviceScaleFactor:1,mobile:true})
    assert.equal(await evaluate('document.documentElement.scrollWidth<=innerWidth'),true)
  })
})

test('Secretaría inicia sin selector de facultad y filtra por carrera, ciclo y búsqueda', {timeout:60000},async()=>{
  await withBrowser(`
    window.__queries=[];const original=window.fetch.bind(window);window.fetch=async(url,options={})=>{const parsed=new URL(typeof url==='string'?url:url.url,location.origin),path=parsed.pathname.split('/api/v1')[1];if(!path)return original(url,options);
      if(path==='/me')return Response.json({user:{id:8,nombres_completos:'Secretaría',roles:['secretaria'],cuenta_activa:true}});
      if(path==='/secretary/catalog')return Response.json({data:{...${JSON.stringify(catalog)},coordinaciones:[{id:4,carrera_id:1,coordinador:'Coordinador'}],carreras_origen:[{id:1,nombre:'Software'}],tramites:[{id:2,tipo_tramite:'homologacion',tipo_proceso:'carreras_facultad'}]}});
      if(path==='/secretary/students'){window.__queries.push(parsed.search);return Response.json({data:[{id:7,nombres:'Ana',apellidos:'Perez',cedula:'TEST001',email:'student@example.test',carrera_id:1,ciclo_academico:3}],current_page:1,last_page:1,total:1})}return Response.json({data:[],sin_leer:0});
    };
  `,'',async({until,evaluate,fill,send})=>{
    await until("document.querySelector('.secretary-home')")
    assert.deepEqual(await evaluate("Array.from(document.querySelectorAll('.sidebar nav a')).map(a=>a.textContent.trim())"),['Inicio','Registrar homologación','Recepción y seguimiento','Informes y resoluciones'])
    await evaluate("location.hash='#/estudiantes'")
    await until("document.querySelector('select[aria-label=\"Carrera del estudiante\"] option[value=\"1\"]')")
    assert.equal(await evaluate("document.querySelector('select[aria-label=\"Facultad del estudiante\"]')"),null)
    assert.equal(await evaluate("document.querySelector('select[aria-label=\"Carrera del estudiante\"]').disabled"),false)
    assert.equal(await evaluate('window.__queries.length'),0)
    assert.equal(await evaluate("new URLSearchParams(window.__queries.at(-1)??'').has('facultad_id')"),false)
    assert.deepEqual(await evaluate("Array.from(document.querySelector('select[aria-label=\"Carrera del estudiante\"]').options).map(o=>o.value)"),['','1','2'])
    await fill('select[aria-label="Carrera del estudiante"]','1')
    await fill('select[aria-label="Ciclo del estudiante"]','3')
    await fill('input[aria-label="Buscar estudiante para iniciar trámite"]','Ana')
    await until("new URLSearchParams(window.__queries.at(-1)).get('search')==='Ana'")
    assert.deepEqual(await evaluate("Object.fromEntries(['carrera_id','ciclo','search'].map(k=>[k,new URLSearchParams(window.__queries.at(-1)).get(k)]))"),{carrera_id:'1',ciclo:'3',search:'Ana'})
    assert.equal(await evaluate("document.querySelector('select[aria-label=\"Ciclo del estudiante\"] option[value=\"9\"]')"),null)
    await fill('select[aria-label="Ciclo del estudiante"]','none')
    await until("new URLSearchParams(window.__queries.at(-1)).get('sin_ciclo')==='1'")
    assert.equal(await evaluate("new URLSearchParams(window.__queries.at(-1)).has('ciclo')"),false)
    await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent==='Limpiar filtros').click()")
    await until("document.querySelector('select[aria-label=\"Carrera del estudiante\"]').value==='' && !document.querySelector('select[aria-label=\"Ciclo del estudiante\"]')")
    assert.equal(await evaluate("document.querySelector('.intake-students-table')"),null)
    await fill('select[aria-label="Carrera del estudiante"]','1')
    await fill('select[aria-label="Ciclo del estudiante"]','3')
    await until("document.body.textContent.includes('Ana Perez')")
    assert.equal(await evaluate("document.querySelector('.intake-students-table').textContent.includes('Ciclo 3')"),true)
    const desktop=await send('Page.captureScreenshot',{format:'png'})
    await writeFile(resolve('../backend-homologacion-main/storage/framework/cache/secretary-student-filters-desktop.png'),Buffer.from(desktop.data,'base64'))
    await send('Emulation.setDeviceMetricsOverride',{width:390,height:844,deviceScaleFactor:1,mobile:true})
    await until("document.querySelector('.sidebar').getBoundingClientRect().right<=0")
    assert.equal(await evaluate('document.documentElement.scrollWidth<=innerWidth'),true)
    assert.equal(await evaluate("getComputedStyle(document.querySelector('.intake-filters')).gridTemplateColumns.split(' ').length"),1)
    const mobile=await send('Page.captureScreenshot',{format:'png'})
    await writeFile(resolve('../backend-homologacion-main/storage/framework/cache/secretary-student-filters-mobile.png'),Buffer.from(mobile.data,'base64'))
    await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent.includes('Iniciar trámite')).click()")
    await until("document.querySelector('.secretary-start-form')")
    assert.equal(await evaluate("document.querySelector('.process-choice-menu')"),null)
    assert.equal(await evaluate("document.querySelector('input[value=homologacion]')"),null)
  })
})

test('ADM administra documentos de Homologación con facultades dependientes y sin Reconocimiento', {timeout:60000},async()=>{
  await withBrowser(`
    const original=window.fetch.bind(window);window.fetch=async(url,options={})=>{const path=new URL(typeof url==='string'?url:url.url,location.origin).pathname.split('/api/v1')[1];if(!path)return original(url,options);
      if(path==='/me')return Response.json({user:{id:3,nombres_completos:'Administradora',roles:['administrador'],cuenta_activa:true}});
      if(path==='/admin/catalogs')return Response.json({data:{...${JSON.stringify(catalog)},requisitos:[],tramites:[{id:1,tipo_tramite:'reconocimiento',tipo_proceso:'malla_a_malla'},{id:2,tipo_tramite:'homologacion',tipo_proceso:'carreras_facultad'},{id:3,tipo_tramite:'homologacion',tipo_proceso:'otra_universidad'}]}});
      if(path==='/admin/requirement-templates')return Response.json({data:[]});return Response.json({data:[],sin_leer:0});
    };
  `,'requisitos',async({until,evaluate})=>{
    await until("document.querySelector('.quick-requirement-assignment')")
    assert.equal(await evaluate("document.querySelector('.process-choice-menu')"),null)
    assert.equal(await evaluate("document.body.textContent.includes('Requisitos de reconocimiento')"),false)
    assert.equal(await evaluate("document.querySelector('.requirement-assignment input[aria-label=\"Buscar carreras para asignar requisitos\"]').disabled"),true)
    await evaluate("(()=>{const select=Array.from(document.querySelectorAll('.requirement-assignment label')).find(l=>l.textContent.includes('Filtrar por facultad')).querySelector('select');select.value='1';select.dispatchEvent(new Event('change',{bubbles:true}))})()")
    await until("document.querySelector('.requirement-assignment-columns section:first-child .assignment-options').textContent.includes('Software')")
    assert.equal(await evaluate("document.querySelector('.requirement-assignment-columns section:first-child .assignment-options').textContent.includes('Contabilidad')"),false)
  })
})
