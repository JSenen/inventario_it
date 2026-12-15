(() => {
    'use strict';
    const root=document.getElementById('organizador-ubicaciones');if(!root||root.dataset.admin!=='1')return;
    const el=id=>document.getElementById('ua-'+id);
    let paso=1,cantidad=0;
    const controles=document.createElement('div');controles.className='d-flex gap-2 my-3';
    const anterior=document.createElement('button'),siguiente=document.createElement('button');
    anterior.type=siguiente.type='button';anterior.className='btn btn-outline-secondary';siguiente.className='btn btn-primary';
    anterior.textContent='Paso anterior';siguiente.textContent='Continuar';controles.append(anterior,siguiente);el('listado-panel').after(controles);
    function mostrar(n){
        if(n>1&&!cantidad)return;
        if(n===4&&el('previa').hidden){el('previsualizar').click();return;}
        paso=n;
        root.querySelector('.ua-paneles').hidden=paso!==1;el('listado-panel').hidden=paso!==1;
        if(el('importador'))el('importador').hidden=paso!==1;
        el('asignacion-panel').hidden=paso===1;
        el('paso-fisica').hidden=paso!==2;el('paso-sap').hidden=paso!==3;
        el('previsualizar').hidden=paso!==3;
        if(paso!==4)el('previa').hidden=true;
        anterior.hidden=paso===1;siguiente.hidden=paso>=3;siguiente.disabled=!cantidad;
        root.querySelectorAll('[data-ua-paso]').forEach(b=>{const p=Number(b.dataset.uaPaso);b.disabled=p>1&&!cantidad;b.closest('li').toggleAttribute('aria-current',p===paso);if(p===paso)b.closest('li').setAttribute('aria-current','step');});
        el('seleccion-resumen').textContent=cantidad+' activos seleccionados. '+({1:'Selecciona los registros que vas a organizar.',2:'Elige la ubicación, departamento o sección donde se encuentran.',3:'Elige la unidad técnica SAP o conserva su valor actual.',4:'Comprueba la propuesta antes de confirmar.'})[paso];
    }
    anterior.onclick=()=>mostrar(paso-1);siguiente.onclick=()=>mostrar(paso+1);
    root.querySelectorAll('[data-ua-paso]').forEach(b=>b.onclick=()=>mostrar(Number(b.dataset.uaPaso)));
    root.addEventListener('ua:seleccion',e=>{cantidad=e.detail.cantidad;mostrar(cantidad?paso:1);});
    new MutationObserver(()=>{if(!el('previa').hidden&&paso!==4)mostrar(4);else if(el('previa').hidden&&paso===4)mostrar(cantidad?3:1);}).observe(el('previa'),{attributes:true,attributeFilter:['hidden']});
    mostrar(1);
})();
