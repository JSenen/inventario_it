(() => {
'use strict';
const root=document.querySelector('#organizador-ubicaciones');if(!root)return;
const $=id=>document.getElementById('ua-'+id), admin=root.dataset.admin==='1';
let datos={fisicas:[],sap:[],activos:[]}, seleccion=new Map(), rama=null,pagina=1,token=null,visibles=[],nodoInicial='';
const norm=s=>String(s??'').normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase();
const nodo=(tag,texto,clase)=>{const e=document.createElement(tag);if(texto!==undefined)e.textContent=texto;if(clase)e.className=clase;return e;};
const clave=a=>a.tipo+':'+a.id;
const parametros=new URLSearchParams(location.search);let foco=parametros.get('tipo')&&parametros.get('id')?{tipo:parametros.get('tipo'),id:parametros.get('id')}:null;
if(foco)$('rama').textContent='Activo abierto desde su ficha. Pulsa «Ver todos los activos» para recorrer el inventario.';
function aviso(texto,error=false){$('aviso').textContent=texto;$('aviso').className='alert '+(error?'alert-danger':'alert-info');$('aviso').scrollIntoView({block:'nearest',behavior:'smooth'});}
async function api(datosPost){const r=await fetch('organizar_ubicaciones_api.php',{credentials:'same-origin',...(datosPost?{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({...datosPost,csrf:root.dataset.csrf})}:{})});let d;try{d=await r.json();}catch{throw Error('No se pudo leer la respuesta. Comprueba tu sesión.');}if(!r.ok)throw Error(d.error||'No se pudo completar la operación.');return d;}
function invalidar(){token=null;if($('previa'))$('previa').hidden=true;}
function ruta(tipo,id){const ns=tipo==='fisica'?datos.fisicas:datos.sap,k=tipo==='fisica'?'id':'codigo',p=tipo==='fisica'?'padre_id':'codigo_superior',label=tipo==='fisica'?'nombre':'denominacion';let n=ns.find(n=>String(n[k])===String(id)),r=[],vistos=new Set();while(n&&!vistos.has(String(n[k]))){vistos.add(String(n[k]));r.unshift(n[label]);n=ns.find(x=>String(x[k])===String(n[p]));}return r.join(' → ');}
function valor(tipo,u){const id=tipo==='fisica'?u.fisica_id:u.sap_codigo,rev=Number(u[tipo+'_revisada']);if(!rev)return 'Pendiente de revisar';return id===null?'Sin asignación (revisada)':(ruta(tipo,id)||String(id))+(tipo==='sap'?' · '+id:'');}
function descendientes(tipo,id){const lista=tipo==='fisica'?datos.fisicas:datos.sap,k=tipo==='fisica'?'id':'codigo',p=tipo==='fisica'?'padre_id':'codigo_superior';const set=new Set([String(id)]);let cambio=true;while(cambio){cambio=false;for(const n of lista)if(set.has(String(n[p]))&&!set.has(String(n[k]))){set.add(String(n[k]));cambio=true;}}return set;}
function elegirRama(tipo,id,label){foco=null;rama={tipo,id,label};pagina=1;$('rama').textContent=label;renderActivos();arboles();}
function arbol(tipo){const target=$('arbol-'+tipo),q=norm($('buscar-'+tipo).value),abiertas=new Set([...target.querySelectorAll('details[open]')].map(d=>d.dataset.rama));target.replaceChildren();let ns,k,p,label;
 if(tipo==='local'){
  const map=new Map();for(const a of datos.activos){const partes=a.organizacion.split(' / ');let padre=null;for(let i=0;i<partes.length;i++){const id=partes.slice(0,i+1).join(' / ');if(!map.has(id))map.set(id,{id,padre_id:padre,nombre:partes[i]||'Sin nombre'});padre=id;}}ns=[...map.values()];k='id';p='padre_id';label='nombre';
 }else{ns=tipo==='fisica'?datos.fisicas:datos.sap;k=tipo==='fisica'?'id':'codigo';p=tipo==='fisica'?'padre_id':'codigo_superior';label=tipo==='fisica'?'nombre':'denominacion';}
 const ROOT=Symbol('raiz'),ids=new Set(ns.map(n=>String(n[k]))),children=new Map();for(const n of ns){const parent=n[p]!==null&&ids.has(String(n[p]))?String(n[p]):ROOT;if(!children.has(parent))children.set(parent,[]);children.get(parent).push(n);}
 const mostrados=new Set(),ul=nodo('ul');target.append(ul);
 function agregar(n,padre,ancestros=new Set()){
  const id=String(n[k]);if(ancestros.has(id)||ancestros.size>100)return;const next=new Set(ancestros);next.add(id);
  const hijos=children.get(id)||[];const li=nodo('li');const content=nodo('div');let lugar=content;
  if(hijos.length){const d=nodo('details');d.dataset.rama=id;d.open=!!q||abiertas.has(id);const sum=nodo('summary');sum.setAttribute('aria-label','Abrir rama '+n[label]);d.append(sum,content);li.append(d);lugar=sum;}else li.append(content);
  const b=nodo('button',(tipo==='sap'?id+' · ':'')+n[label],'ua-rama');b.type='button';b.setAttribute('aria-pressed',String(rama?.tipo===tipo&&String(rama.id)===id));b.onclick=e=>{e.preventDefault();e.stopPropagation();elegirRama(tipo,id,n[label]);};lugar.append(b);
  if(tipo==='fisica')lugar.append(nodo('small',({ubicacion:'Ubicación',departamento:'Departamento',seccion:'Sección'})[n.nivel||'ubicacion'],'text-muted ms-1'));
  if(tipo==='fisica'&&admin){const edit=nodo('button','Editar','btn btn-sm btn-link');edit.type='button';edit.onclick=e=>{e.preventDefault();e.stopPropagation();editarNodo(n);};lugar.append(edit);if(n.nivel!=='seccion'){const nivel=(n.nivel||'ubicacion')==='ubicacion'?'departamento':'seccion',add=nodo('button',nivel==='departamento'?'+ Departamento':'+ Sección','btn btn-sm btn-link');add.type='button';add.onclick=e=>{e.preventDefault();e.stopPropagation();editarNodo(null,nivel,n.id);};lugar.append(add);}}
  if(hijos.length){const lista=nodo('ul');content.append(lista);for(const h of hijos)agregar(h,lista,next);}
  const coincide=!q||norm((tipo==='sap'?id+' ':'')+n[label]).includes(q),hijoVisible=!!content.querySelector('li:not([hidden])');li.hidden=!coincide&&!hijoVisible;padre.append(li);mostrados.add(id);
 }
 for(const n of children.get(ROOT)||[])agregar(n,ul);
 for(const n of ns)if(!mostrados.has(String(n[k])))agregar(n,ul);
 if(!ns.length)target.append(nodo('p','Todavía no hay ubicaciones. Crea una para empezar.','text-muted'));
}
function arboles(){['fisica','local','sap'].forEach(arbol);}
function opciones(){if(!admin)return;for(const tipo of ['fisica','sap']){const select=$('destino-'+tipo),prev=select.value;select.replaceChildren(new Option('Conservar valor actual','mantener'),new Option('Sin asignación · marcar revisada','quitar'));for(const n of tipo==='fisica'?datos.fisicas:datos.sap){const id=tipo==='fisica'?n.id:n.codigo;select.add(new Option(ruta(tipo,id)+(tipo==='sap'?' · '+id:''),String(id)));}if([...select.options].some(o=>o.value===prev))select.value=prev;}}
function renderActivos(){const q=norm($('buscar').value),tipo=$('tipo').value,pendiente=$('pendiente').value;const descend=rama&&rama.tipo!=='local'?descendientes(rama.tipo,rama.id):null;let activos=datos.activos.filter(a=>{
 if(tipo&&a.tipo!==tipo)return false;
 if(foco&&(a.tipo!==foco.tipo||String(a.id)!==foco.id))return false;
 if(pendiente==='alguna'&&Number(a.fisica_revisada)&&Number(a.sap_revisada))return false;if(pendiente==='fisica'&&Number(a.fisica_revisada))return false;if(pendiente==='sap'&&Number(a.sap_revisada))return false;
 if(rama){if(rama.tipo==='local'&&a.organizacion!==rama.id&&!a.organizacion.startsWith(rama.id+' / '))return false;if(descend&&!descend.has(String(rama.tipo==='fisica'?a.fisica_id:a.sap_codigo)))return false;}
 return !q||norm([a.nombre,a.organizacion,a.id,valor('fisica',a),valor('sap',a)].join(' ')).includes(q);
 });const paginas=Math.max(1,Math.ceil(activos.length/50));pagina=Math.min(pagina,paginas);visibles=activos.slice((pagina-1)*50,pagina*50);const tbody=$('activos');tbody.replaceChildren();
 for(const a of visibles){const tr=nodo('tr'),td=nodo('td'),check=nodo('input');check.type='checkbox';check.checked=seleccion.has(clave(a));check.disabled=!admin;check.setAttribute('aria-label','Seleccionar '+a.tipo+' '+a.nombre);check.onchange=()=>{if(check.checked){if(seleccion.size>=500){check.checked=false;aviso('Selecciona como máximo 500 activos por lote.',true);return;}seleccion.set(clave(a),a);}else seleccion.delete(clave(a));invalidar();renderActivos();};td.append(check);tr.append(td);const name=nodo('td'),link=nodo('a',a.nombre||a.tipo+' '+a.id);link.href=({equipo:'equipo',telefono:'telefonos',sim:'sims'})[a.tipo]+'_ver.php?id='+a.id;name.append(link,nodo('small',a.tipo+' · '+a.estado,'d-block text-muted'));tr.append(name,nodo('td',a.organizacion),nodo('td',valor('fisica',a)),nodo('td',valor('sap',a)));tbody.append(tr);}
 if(!visibles.length){const td=nodo('td','No hay activos con estos filtros.');td.colSpan=5;const tr=nodo('tr');tr.append(td);tbody.append(tr);}
 $('cuenta').textContent=activos.length+' activos encontrados · '+seleccion.size+' seleccionados (se conservan al cambiar de rama o página).';$('pagina').textContent='Página '+pagina+' de '+paginas;$('anterior').disabled=pagina===1;$('siguiente').disabled=pagina===paginas;$('seleccionar').checked=!!visibles.length&&visibles.every(a=>seleccion.has(clave(a)));
 root.dispatchEvent(new CustomEvent('ua:seleccion',{detail:{cantidad:seleccion.size}}));
}
async function cargar(){invalidar();datos=await api();root.uaDatos=datos;root.dispatchEvent(new CustomEvent('ua:datos',{detail:datos}));for(const [k,a] of seleccion)if(!datos.activos.some(n=>clave(n)===k))seleccion.delete(k);arboles();opciones();renderActivos();}
function padresNodo(preferido=''){const form=$('form-nodo'),nivel=form.elements.nivel.value,parent=form.elements.padre,permitido=nivel==='seccion'?'departamento':'ubicacion';parent.replaceChildren(new Option(nivel==='ubicacion'?'Sin superior · raíz':'Selecciona '+(permitido==='ubicacion'?'una ubicación':'un departamento'),''));for(const x of datos.fisicas)if((x.nivel||'ubicacion')===permitido&&String(x.id)!==form.elements.id.value)parent.add(new Option(ruta('fisica',x.id),x.id));parent.value=preferido;}
function editarNodo(n=null,nivel='ubicacion',padre=null){invalidar();const form=$('form-nodo');form.elements.id.value=n?.id||'';form.elements.version.value=n?.version||'';form.elements.nombre.value=n?.nombre||'';form.elements.nivel.value=n?.nivel||nivel;padresNodo(n?.padre_id||padre||'');nodoInicial=JSON.stringify([...new FormData(form)]);$('editor-nodo').hidden=false;form.scrollIntoView({behavior:'smooth'});form.elements.nombre.focus();}
function manejar(fn){return async e=>{const b=e?.currentTarget?.tagName==='BUTTON'?e.currentTarget:null;if(b)b.disabled=true;try{await fn(e);}catch(error){aviso(error.message,true);}finally{if(b)b.disabled=false;}};}
for(const tipo of ['fisica','local','sap'])$('buscar-'+tipo).oninput=()=>arbol(tipo);
root.querySelectorAll('[data-ua-todos]').forEach(b=>b.onclick=()=>{foco=null;rama=null;pagina=1;$('rama').textContent='Todos los activos';arboles();renderActivos();});
['buscar','tipo','pendiente'].forEach(id=>$(id).addEventListener(id==='buscar'?'input':'change',()=>{pagina=1;renderActivos();}));
$('anterior').onclick=()=>{pagina--;renderActivos();};$('siguiente').onclick=()=>{pagina++;renderActivos();};$('vaciar').onclick=()=>{seleccion.clear();invalidar();renderActivos();};$('recargar').onclick=manejar(cargar);root.addEventListener('ua:recargar',()=>cargar().catch(e=>aviso(e.message,true)));
$('seleccionar').onchange=e=>{for(const a of visibles)if(e.target.checked){if(seleccion.size>=500)break;seleccion.set(clave(a),a);}else seleccion.delete(clave(a));invalidar();renderActivos();};
if(admin){for(const tipo of ['fisica','sap'])$('destino-'+tipo).onchange=invalidar;
 $('previsualizar').onclick=manejar(async()=>{invalidar();const d=await api({accion:'previsualizar',activos:[...seleccion.values()].map(a=>({tipo:a.tipo,id:a.id})),cambios:{fisica:$('destino-fisica').value,sap:$('destino-sap').value}});token=d.token;datos.fisicas=d.catalogos.fisicas;datos.sap=d.catalogos.sap;const box=$('resumen');box.replaceChildren();for(const i of d.activos){const a=seleccion.get(i.tipo+':'+i.id),p=nodo('p'),strong=nodo('strong',a?.nombre||i.tipo+' '+i.id);p.append(strong);for(const tipo of ['fisica','sap'])if(Object.hasOwn(d.destinos,tipo)){const dest=d.destinos[tipo],txt=dest===null?'Sin asignación (revisada)':ruta(tipo,dest)+(tipo==='sap'?' · '+dest:'');p.append(nodo('span',(tipo==='fisica'?'Física: ':'SAP: ')+valor(tipo,i.antes)+' → '+txt,'d-block'));}box.append(p);}box.prepend(nodo('p',d.activos.length+' activos. Los datos no indicados se conservarán.'));$('previa').hidden=false;$('previa').scrollIntoView({behavior:'smooth'});});
 $('guardar').onclick=manejar(async()=>{if(!token)return;$('guardar').disabled=true;try{const d=await api({accion:'guardar',token});seleccion.clear();await cargar();aviso('Asignaciones guardadas en '+d.guardados+' activos.');}finally{$('guardar').disabled=false;}});
 $('cancelar').onclick=invalidar;$('nuevo-nodo').onclick=()=>editarNodo();$('cerrar-nodo').onclick=()=>{$('editor-nodo').hidden=true;};
 $('form-nodo').elements.nivel.onchange=()=>padresNodo();
 $('form-nodo').onsubmit=manejar(async e=>{e.preventDefault();const f=e.target;await api({accion:'nodo',id:f.elements.id.value,version:f.elements.version.value,nombre:f.elements.nombre.value,padre:f.elements.padre.value,nivel:f.elements.nivel.value});$('editor-nodo').hidden=true;await cargar();aviso('Rama guardada en la estructura local.');});
}
window.addEventListener('beforeunload',e=>{const f=$('form-nodo');if(f&&!$('editor-nodo').hidden&&JSON.stringify([...new FormData(f)])!==nodoInicial){e.preventDefault();e.returnValue='';}});
cargar().catch(e=>aviso(e.message,true));
})();
