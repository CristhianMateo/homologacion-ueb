import { test } from 'node:test'
import assert from 'node:assert/strict'
import { withBrowser } from './browser-harness.mjs'

function fixture(supported=true, fail=false) { return `
const original=window.fetch.bind(window);window.savedDraft=null;window.published=null;window.previews=0;
const schema={disponible:${supported},editable:true,modelo:'H_F Damaris Chanaguano.docx',revision:null,version_base:null,automaticos:{Estudiante:'Estudiante de ejemplo',Carrera:'Administración de Empresas'},campos:[{key:'numero_oficio',label:'Número de oficio del informe',group:'Oficio',type:'text'},{key:'fecha_informe',label:'Fecha del informe',group:'Oficio',type:'date'},{key:'puntaje_admision',label:'Puntaje de admisión',group:'Movilidad',type:'number'},{key:'recomendacion_matricula',label:'Indicación de matrícula',group:'Recomendación',type:'textarea'}],comparaciones:[{id:1,origen:'Materia de origen',destino:'Materia de destino'}],datos:{numero_oficio:'',fecha_informe:'2026-11-02',puntaje_admision:'',recomendacion_matricula:'',calificaciones:{1:{origen:8,destino:8,estado_origen:'Aprobado'}}}};
window.fetch=async(url,options={})=>{const path=new URL(typeof url==='string'?url:url.url,location.origin).pathname.split('/api/v1')[1];if(!path)return original(url,options);
if(path==='/me')return Response.json({user:{id:1,nombres_completos:'Coordinador',roles:['coordinador'],cuenta_activa:true}});
if(path==='/notifications')return Response.json({data:[],sin_leer:0});
if(path==='/coordinator/solicitudes/40')return Response.json({data:{id:40,estado_actual:{nombre:'revisado'},estudiante:{id:2,nombres_completos:'Estudiante de ejemplo'},carrera:{id:1,nombre:'Administración de Empresas'},historial_estados:[],created_at:'2026-11-02T10:00:00Z',resultado:{conclusion_general:'parcial',total_creditos_reconocidos:4,total_creditos_destino:8,porcentaje_cobertura:50,informe_tecnico_disponible:!!window.published}}});
if(path==='/coordinator/solicitudes/40/technical-report/preparation'){if(options.method==='PUT'){window.savedDraft=JSON.parse(options.body);schema.revision='revision-1';schema.datos=window.savedDraft.datos;}return Response.json({data:schema});}
if(path==='/coordinator/solicitudes/40/technical-report/preview'){window.previews++;if(${fail})return Response.json({message:'Complete la referencia institucional.',errors:{'datos.numero_oficio':['Número de oficio obligatorio.']}},{status:422});return Response.json({data:{vista_previa:'preview-token',pdf_base64:btoa('%PDF-1.4\\n%%EOF')}});}
if(path==='/coordinator/solicitudes/40/technical-report'&&options.method==='POST'){window.published=JSON.parse(options.body);return Response.json({success:true});}
return Response.json({data:[],meta:{current_page:1,last_page:1,total:0}});};` }

test('informe original: guarda borrador incompleto, exige campos y confirma la vista previa',{timeout:60000},async()=>{
 await withBrowser(fixture(),'solicitudes/40',async({until,evaluate,fill,send})=>{
  await until("document.querySelector('.official-report-preparation input[name=numero_oficio]')")
  assert.equal(await evaluate("document.querySelector('.official-report-preparation form').checkValidity()"),false)
  await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent.includes('Guardar borrador')).click()")
  await until('window.savedDraft!==null')
  assert.equal(await evaluate('window.previews'),0)
  await fill('input[name=numero_oficio]','001-2026-HOM')
  await fill('input[name=puntaje_admision]','931')
  await fill('textarea[name=recomendacion_matricula]','Se recomienda la matrícula en las asignaturas pendientes.')
  await evaluate("document.querySelector('.official-report-preparation form').requestSubmit()")
  await until("document.querySelector('.official-report-pdf')&&document.querySelector('.official-report-preparation dialog').open")
  assert.equal(await evaluate('window.published'),null)
  await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent.includes('Volver a revisar los campos')).click()")
  assert.equal(await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent.includes('Generar versión para firma')).disabled"),true)
  await evaluate("document.querySelector('.official-report-confirm input[type=checkbox]').click()")
  await evaluate("Array.from(document.querySelectorAll('button')).find(b=>b.textContent.includes('Generar versión para firma')).click()")
  await until('window.published!==null')
  assert.deepEqual(await evaluate('window.published'),{vista_previa:'preview-token',confirmar:true})
  await send('Emulation.setDeviceMetricsOverride',{width:390,height:900,deviceScaleFactor:1,mobile:true})
  assert.equal(await evaluate('document.documentElement.scrollWidth<=innerWidth'),true)
 })
})

test('un error de validación conserva los campos y no genera el informe',{timeout:60000},async()=>{
 await withBrowser(fixture(true,true),'solicitudes/40',async({until,evaluate,fill})=>{
  await until("document.querySelector('input[name=numero_oficio]')")
  await fill('input[name=numero_oficio]','001')
  await fill('input[name=puntaje_admision]','900')
  await fill('textarea[name=recomendacion_matricula]','Texto de recomendación.')
  await evaluate("document.querySelector('.official-report-preparation form').requestSubmit()")
  await until("document.body?.innerText.includes('Número de oficio obligatorio.')")
  assert.equal(await evaluate("document.querySelector('input[name=numero_oficio]').value"),'001')
  assert.equal(await evaluate('window.published'),null)
 })
})

test('no aplica el modelo de Administración a una carrera sin formato asignado',{timeout:60000},async()=>{
 await withBrowser(fixture(false),'solicitudes/40',async({until,evaluate})=>{
  await until("document.body?.innerText.includes('Esta carrera necesita su propio modelo institucional')")
  assert.equal(await evaluate("!!document.querySelector('.official-report-preparation form')"),false)
 })
})


test('el formulario muestra solo pendientes y permite revisar los datos precargados',{timeout:60000},async()=>{
 const data=fixture().replace("type:'text'},{key:'fecha_informe'", "type:'text',automatico:true},{key:'fecha_informe'").replace("type:'date'},{key:'puntaje_admision'", "type:'date',automatico:true},{key:'puntaje_admision'").replace("destino:'Materia de destino'}]", "destino:'Materia de destino',nota_origen_registrada:true,nota_destino_registrada:true}]");
 await withBrowser(data,'solicitudes/40',async({until,evaluate})=>{
  await until("document.querySelector('.official-report-adjustments')");
  assert.equal(await evaluate("document.querySelector('.official-report-adjustments').open"),false);
  assert.equal(await evaluate("!!document.querySelector('input[name=puntaje_admision]')"),true);
  assert.equal(await evaluate("!!document.querySelector('.official-report-grade')"),false);
  assert.equal(await evaluate("document.querySelector('input[name=numero_oficio]').closest('details').classList.contains('official-report-adjustments')"),true);
  await evaluate("document.querySelector('.official-report-adjustments summary').click()");
  assert.equal(await evaluate("document.querySelector('.official-report-adjustments').open"),true);
 });
});
