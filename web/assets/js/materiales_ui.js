(() => {
    const tipo=document.querySelector('#mat-tipo'), cantidad=document.querySelector('#mat-cantidad'), resultado=document.querySelector('#stock-previsto');
    if (tipo && cantidad && resultado) {
        const stock=Number(resultado.dataset.stock);
        const actualizar=()=>{cantidad.min=tipo.value==='AJUSTE'?'0':'1';const n=Number(cantidad.value),nuevo=tipo.value==='AJUSTE'?n:stock+(tipo.value==='SALIDA'?-n:n);const valido=cantidad.value!==''&&Number.isSafeInteger(n)&&n>=Number(cantidad.min)&&nuevo>=0&&nuevo<=2147483647;resultado.textContent=valido?`Existencias después de guardar: ${nuevo}`:'Revisa la cantidad: la operación no es válida.';resultado.className=valido?'alert alert-info':'alert alert-danger';};
        tipo.addEventListener('change',actualizar);cantidad.addEventListener('input',actualizar);actualizar();
    }
    const filtro=document.querySelector('#buscar-equipo'), equipos=document.querySelector('#mat-equipo');
    const normal=s=>s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g,'');
    if (filtro&&equipos) {const opciones=[...equipos.options].map(o=>o.cloneNode(true));filtro.addEventListener('input',()=>{const elegido=equipos.value,q=normal(filtro.value);equipos.replaceChildren(...opciones.filter(o=>!o.value||o.value===elegido||normal(o.textContent).includes(q)).map(o=>o.cloneNode(true)));equipos.value=elegido;});}
    const imagen=document.querySelector('#mat-imagen_nueva'), existente=document.querySelector('#imagen-existente'), preview=document.querySelector('#material-preview');
    if (imagen && existente && preview) {
        let blob=null;
        const actualizarImagen=()=>{if (blob) {URL.revokeObjectURL(blob);blob=null;}const file=imagen.files?.[0];const ruta=file?(blob=URL.createObjectURL(file)):(existente.value?'uploads/materiales/'+encodeURIComponent(existente.value):preview.dataset.original);preview.hidden=!ruta;if (ruta) preview.src=ruta;};
        imagen.addEventListener('change',actualizarImagen);existente.addEventListener('change',actualizarImagen);actualizarImagen();
    }
    const tabla=document.querySelector('#tablaMateriales');
    if (tabla && window.jQuery?.fn.DataTable) {
        const dt=jQuery(tabla).DataTable({pageLength:25,order:[[0,'asc']],columnDefs:[{targets:-1,orderable:false,searchable:false}],language:{url:'vendor/datatables/i18n/es-ES.json'},dom:'Bfrtip',buttons:[{extend:'excel',exportOptions:{columns:':not(:last-child)'}},{extend:'csv',exportOptions:{columns:':not(:last-child)'}},{extend:'print',text:'Imprimir',exportOptions:{columns:':not(:last-child)'}}]});
        document.querySelectorAll('[data-material-filter]').forEach(s=>s.addEventListener('change',()=>dt.column(Number(s.dataset.materialFilter)).search(s.value?`^${jQuery.fn.dataTable.util.escapeRegex(s.value)}$`:'',true,false).draw()));
    }
})();
