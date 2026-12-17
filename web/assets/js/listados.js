(() => {
    'use strict';
    const pagina = location.pathname.split('/').pop() || 'index.php';
    if (!['index.php','telefonos.php','sims.php'].includes(pagina)) return;
    const usuario = document.querySelector('meta[name="inventario-user"]')?.content || '';
    const version = pagina === 'sims.php' ? 'v2' : 'v1';
    const historico = new URLSearchParams(location.search).get('historico') === '1';
    const key = 'inventario:listado:' + version + ':' + usuario + ':' + pagina + (historico ? ':historico' : '');
    const leer = () => { try { return JSON.parse(sessionStorage.getItem(key) || '{}'); } catch { return {}; } };
    const guardar = data => { try { sessionStorage.setItem(key,JSON.stringify({...leer(),...data})); } catch {} };
    const filtros = () => [...document.querySelectorAll('select[id^="filtro"],input[id^="filtro"]')];
    function restaurarFiltros() {
        const estado=leer();
        for(const el of filtros())if(Object.hasOwn(estado.filtros || {},el.id) && !new URLSearchParams(location.search).has(el.id.replace('filtro','').toLowerCase()))el.value=estado.filtros[el.id];
    }
    document.addEventListener('DOMContentLoaded',restaurarFiltros);
    document.addEventListener('change',event=>{if(filtros().includes(event.target))guardar({filtros:Object.fromEntries(filtros().map(el=>[el.id,el.value]))});});
    document.addEventListener('click',event=>{
        if(event.target.closest('#limpiarFiltros'))guardar({filtros:{}});
        const a=event.target.closest('a[href]');if(!a)return;
        if(/(?:equipo|telefonos?|sims)_(?:ver|editar)\.php/.test(a.getAttribute('href')))guardar({scroll:window.scrollY,volver:true,filtros:Object.fromEntries(filtros().map(el=>[el.id,el.value]))});
    },true);
    if(!window.jQuery)return;
    jQuery(document).on('init.dt',function(event,settings){
        const api=new jQuery.fn.dataTable.Api(settings), id=settings.nTable.id;
        const esenciales={tablaEquipos:[0,1,4,5,6,8,9,13,14],tablaTelefonos:[0,1,3,6,7,8,10,11],tablaSims:[0,1,2,5,7,8,9]}[id];
        if(!esenciales)return;
        const barra=document.createElement('div');barra.className='listado-vistas d-flex flex-wrap gap-2 my-2';barra.setAttribute('aria-label','Presentación del listado');
        const texto=document.createElement('span');texto.className='align-self-center small text-muted';texto.textContent='Presentación:';barra.append(texto);
        const botones=[];let aplicando=false;
        function aplicar(modo,redibujar=true){
            aplicando=true;
            const visibles=modo==='personalizada'?(leer().columnas || esenciales):modo==='completa'?api.columns().indexes().toArray().filter(i=>!(id!=='tablaSims'&&i===2)):esenciales;
            api.columns().every(function(i){this.visible(visibles.includes(i),false);});api.columns.adjust();if(redibujar)api.draw(false);
            guardar({vista:modo});aplicando=false;botones.forEach(b=>b.setAttribute('aria-pressed',String(b.dataset.vista===modo)));
            document.dispatchEvent(new CustomEvent('inventario:columnas'));
        }
        for(const [modo,label] of [['esencial','Vista esencial'],['completa','Vista completa']]){const b=document.createElement('button');b.type='button';b.className='btn btn-sm btn-outline-secondary';b.dataset.vista=modo;b.textContent=label;b.onclick=()=>aplicar(modo);botones.push(b);barra.append(b);}
        settings.nTable.closest('.dt-container')?.before(barra);aplicar(leer().vista || 'esencial',false);
        api.on('column-visibility',()=>{if(aplicando)return;guardar({vista:'personalizada',columnas:api.columns().indexes().toArray().filter(i=>api.column(i).visible())});botones.forEach(b=>b.setAttribute('aria-pressed','false'));});
        const recuperar=()=>{const s=leer();if(s.volver){guardar({volver:false});requestAnimationFrame(()=>window.scrollTo({top:Number(s.scroll)||0,behavior:'instant'}));}};
        recuperar();
        api.on('draw',recuperar);
    });
})();
