(() => {
'use strict';
const normal=s=>String(s??'').normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase();
function unidad(texto,valor){const partes=texto.split(' → '),final=partes.pop()||texto;const titulo=final.replace(/ · [^·]+$/,'');const rama=partes.find(p=>/^COMANDANCIA\b/i.test(p))||(/^COMANDANCIA\b/i.test(titulo)?titulo:null)||([...partes,titulo].some(p=>/^ZONA\b/i.test(p))?'ZONA · unidades de zona':'Otras unidades del catálogo');return {valor,texto,titulo,codigo:final.includes(' · ')?final.split(' · ').pop():valor,ruta:partes.join(' → '),rama};}
if(typeof module!=='undefined'&&module.exports)module.exports={normal,unidad};
if(typeof document==='undefined')return;
let secuencia=0;
function mejorar(select){if(select.dataset.sapMejorado)return;select.dataset.sapMejorado='1';
 const box=document.createElement('div');box.className='sap-selector';select.after(box);
 const crear=(tag,cls,text)=>{const e=document.createElement(tag);e.className=cls||'';if(text!==undefined)e.textContent=text;return e;};
 const busqueda=crear('input','form-control');busqueda.type='search';busqueda.placeholder='Buscar unidad o código SAP · ej. GEAS, Puerto, 207…';busqueda.id='sap-buscar-'+(++secuencia);busqueda.setAttribute('aria-label','Buscar unidad o código SAP');
 const label=document.createElement('label');label.htmlFor=busqueda.id;label.className='form-label small';label.textContent='Buscar unidad o código';
 const rama=crear('select','form-select');rama.setAttribute('aria-label','Filtrar SAP por Zona o Comandancia');
 const actual=crear('div','sap-actual small'),contador=crear('div','small text-muted');contador.setAttribute('role','status');contador.setAttribute('aria-live','polite');
 const resultados=crear('div','sap-resultados'),mas=crear('button','btn btn-sm btn-outline-secondary','Mostrar más resultados');mas.type='button';
 const detalles=crear('details','sap-opciones');detalles.append(crear('summary','small','Buscar o cambiar la unidad SAP'),label,busqueda,rama,contador,resultados,mas);
 box.append(actual,detalles);let opciones=[],limite=30;
 function pintar(){const palabras=normal(busqueda.value).trim().split(/\s+/).filter(Boolean);const filtradas=opciones.filter(o=>(!rama.value||o.rama===rama.value||o.especial)&&palabras.every(p=>normal(o.texto+' '+o.valor).includes(p)));resultados.replaceChildren();
  for(const o of filtradas.slice(0,limite)){const b=crear('button','sap-opcion');b.type='button';b.disabled=o.disabled;b.setAttribute('aria-pressed',String(select.value===o.valor));b.append(crear('strong','',o.especial?o.texto:o.titulo+' · '+o.codigo));if(o.ruta)b.append(crear('small','d-block text-muted',o.ruta));b.onclick=()=>{select.value=o.valor;select.dispatchEvent(new Event('input',{bubbles:true}));select.dispatchEvent(new Event('change',{bubbles:true}));detalles.open=false;actualizar();detalles.querySelector('summary').focus();};resultados.append(b);}
  contador.textContent=filtradas.length+' resultados · '+Math.min(limite,filtradas.length)+' visibles';mas.hidden=filtradas.length<=limite;if(!filtradas.length)resultados.append(crear('p','text-muted','No hay coincidencias. Prueba otro nombre o código, o cambia la rama.'));
 }
 function actualizar(){const o=opciones.find(o=>o.valor===select.value);actual.replaceChildren();if(o){actual.append(crear('strong','',o.especial?o.texto:o.titulo+' · '+o.codigo));if(o.ruta)actual.append(crear('span','d-block text-muted',o.ruta));}pintar();}
 function cargar(){opciones=[...select.options].map(o=>({...unidad(o.textContent.trim(),o.value),especial:['','mantener','quitar'].includes(o.value),disabled:o.disabled}));const previo=rama.value;rama.replaceChildren(new Option('Todas las ramas SAP',''));for(const r of [...new Set(opciones.filter(o=>!o.especial).map(o=>o.rama))].sort())rama.add(new Option(r,r));rama.value=[...rama.options].some(o=>o.value===previo)?previo:'';actualizar();}
 busqueda.oninput=()=>{limite=30;pintar();};rama.onchange=()=>{limite=30;pintar();};mas.onclick=()=>{limite+=30;pintar();};busqueda.onkeydown=e=>{if(e.key==='Enter'){e.preventDefault();resultados.querySelector('button')?.focus();}if(e.key==='ArrowDown'){e.preventDefault();resultados.querySelector('button')?.focus();}if(e.key==='Escape'){detalles.open=false;detalles.querySelector('summary').focus();}};
 detalles.addEventListener('toggle',()=>{if(detalles.open)busqueda.focus();});select.addEventListener('change',actualizar);new MutationObserver(cargar).observe(select,{childList:true,subtree:true,characterData:true});cargar();select.hidden=true;
}
function iniciar(){document.querySelectorAll('select[name="ua_sap"],select#ua-destino-sap').forEach(mejorar);}
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',iniciar);else iniciar();
})();
