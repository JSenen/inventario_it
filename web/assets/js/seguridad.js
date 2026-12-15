(() => {
    'use strict';
    const token = () => document.querySelector('meta[name="inventario-csrf"]')?.content;
    const local = url => { try { return new URL(url, location.href).origin === location.origin; } catch { return false; } };
    const fetchOriginal = window.fetch;
    window.fetch = function (input, init = {}) {
        const request = input instanceof Request ? input : null;
        const method = String(init.method || request?.method || 'GET').toUpperCase();
        if (method === 'POST' && local(request?.url || input) && token()) {
            const headers = new Headers(init.headers || request?.headers);
            headers.set('X-Inventario-CSRF', token()); init = {...init, headers};
        }
        return fetchOriginal.call(this, input, init);
    };
    const open = XMLHttpRequest.prototype.open, send = XMLHttpRequest.prototype.send;
    XMLHttpRequest.prototype.open = function (method, url, ...args) {
        this.inventarioProtegido = String(method).toUpperCase() === 'POST' && local(url);
        return open.call(this, method, url, ...args);
    };
    XMLHttpRequest.prototype.send = function (...args) {
        if (this.inventarioProtegido && token()) this.setRequestHeader('X-Inventario-CSRF', token());
        return send.apply(this, args);
    };
    // Los enlaces antiguos abren una confirmación segura. Los botones nuevos envían POST.
    document.addEventListener('submit', event => {
        const form = event.target;
        if (form.method?.toLowerCase() !== 'post' || !local(form.action) || !token()) return;
        let hidden = form.querySelector('input[name="_csrf"]');
        if (!hidden) { hidden = document.createElement('input'); hidden.type = 'hidden'; hidden.name = '_csrf'; form.append(hidden); }
        hidden.value = token();
    }, true);
    function prepararAcciones() {
        const acciones = new Set(['equipo_borrar.php','monitor_desvincular.php','sim_liberar.php','ubicacion_borrar.php','tipo_borrar.php','servicio_borrar.php']);
        let numero=0,pendiente=false;
        function actualizar() {
            pendiente=false;
            for(const a of document.querySelectorAll('a[href]')) {
                const url=new URL(a.href,location.href),ruta=url.pathname.split('/').pop();
                if(url.origin!==location.origin||!acciones.has(ruta))continue;
                const form=document.createElement('form');form.method='post';form.action=url.pathname;form.hidden=true;form.id='accion-segura-'+(++numero);form.dataset.accionSegura='1';
                form.dataset.confirmMessage=a.dataset.confirmMessage || '¿Confirmar esta operación?';form.dataset.confirmOkClass='btn btn-danger';
                for(const [name,value] of [...url.searchParams,['_csrf',token()]]){const input=document.createElement('input');input.type='hidden';input.name=name;input.value=value;form.append(input);}
                const button=document.createElement('button');button.type='submit';button.setAttribute('form',form.getAttribute('id'));button.className=a.className;button.innerHTML=a.innerHTML;
                if(a.title)button.title=a.title;
                document.body.append(form);a.replaceWith(button);
            }
            for(const f of document.querySelectorAll('form[data-accion-segura]'))if(!document.querySelector('button[form="'+f.getAttribute('id')+'"]'))f.remove();
        }
        new MutationObserver(()=>{if(!pendiente){pendiente=true;requestAnimationFrame(actualizar);}}).observe(document.body,{childList:true,subtree:true});
        actualizar();
    }
    document.addEventListener('DOMContentLoaded',prepararAcciones);
})();
