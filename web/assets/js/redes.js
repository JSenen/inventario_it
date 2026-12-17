(() => {
    'use strict';
    document.addEventListener('DOMContentLoaded', () => {
        const root = document.getElementById('control-redes');
        if (!root) return;
        const gestion = root.dataset.gestion === '1';
        const buscar = document.getElementById('buscarIp');
        const red = document.getElementById('filtroRed');
        const estado = document.getElementById('filtroEstadoIp');
        const panels = [...root.querySelectorAll('.red-panel')];
        const url = new URL(location.href);
        const avisoKey = 'inventario:ips:aviso:' + document.querySelector('meta[name="inventario-user"]')?.content;
        function aviso(mensaje, error = false) {
            for (const id of ['redes-aviso', 'libres-aviso']) {
                const el = document.getElementById(id);
                el.textContent = mensaje;
                el.className = 'alert ' + (error ? 'alert-danger' : 'alert-success');
                el.hidden = false;
            }
        }
        try {
            const mensaje = sessionStorage.getItem(avisoKey);
            if (mensaje) { aviso(mensaje); sessionStorage.removeItem(avisoKey); }
        } catch { /* La pantalla también funciona sin almacenamiento del navegador. */ }
        function guardarContexto() {
            for (const [clave, valor] of [['q', buscar?.value.trim()], ['red', red?.value], ['estado', estado?.value]]) {
                if (valor) url.searchParams.set(clave, valor); else url.searchParams.delete(clave);
            }
            const abiertas = panels.filter(p => p.querySelector('.accordion-collapse').classList.contains('show')).map(p => p.dataset.redId);
            if (abiertas.length) url.searchParams.set('abiertas', abiertas.join(',')); else url.searchParams.delete('abiertas');
            history.replaceState(null, '', url);
        }
        function filtrar() {
            const texto = buscar.value.trim().toLocaleLowerCase('es');
            let visibles = 0, registros = 0;
            panels.forEach(panel => {
                let coincidencias = 0;
                panel.querySelectorAll('.ip-registro').forEach(fila => {
                    const coincide = (!texto || fila.textContent.toLocaleLowerCase('es').includes(texto)) && (!estado.value || fila.dataset.estado === estado.value);
                    fila.hidden = !coincide;
                    if (coincide) coincidencias++;
                });
                panel.hidden = (!!red.value && panel.dataset.redId !== red.value) || (!!(texto || estado.value) && !coincidencias);
                panel.querySelector('.red-vacia').hidden = coincidencias > 0;
                if (!panel.hidden) {
                    visibles++; registros += coincidencias;
                    if (texto || red.value || estado.value) bootstrap.Collapse.getOrCreateInstance(panel.querySelector('.accordion-collapse'), {toggle: false}).show();
                }
            });
            document.getElementById('redes-sin-resultados').hidden = visibles > 0;
            document.getElementById('redes-resultados').textContent = `${visibles} redes · ${registros} asignaciones y reservas. Los contadores de cada red muestran su ocupación total.`;
            guardarContexto();
        }
        if (buscar) {
            buscar.value = url.searchParams.get('q') || '';
            red.value = url.searchParams.get('red') || '';
            estado.value = url.searchParams.get('estado') || '';
            const abiertas = (url.searchParams.get('abiertas') || '').split(',');
            panels.forEach(panel => {
                const collapse = panel.querySelector('.accordion-collapse');
                if (abiertas.includes(panel.dataset.redId)) {
                    collapse.classList.add('show');
                    const button = panel.querySelector('.accordion-button');
                    button.classList.remove('collapsed'); button.setAttribute('aria-expanded', 'true');
                }
                collapse.addEventListener('shown.bs.collapse', guardarContexto);
                collapse.addEventListener('hidden.bs.collapse', guardarContexto);
            });
            buscar.addEventListener('input', filtrar);
            red.addEventListener('change', filtrar);
            estado.addEventListener('change', filtrar);
            document.getElementById('limpiarFiltrosRed').addEventListener('click', () => {
                buscar.value = red.value = estado.value = ''; filtrar(); buscar.focus();
            });
            filtrar();
        }

        const modalEl = document.getElementById('modalIpsLibres');
        const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
        const filtroLibre = document.getElementById('buscadorIpLibre');
        const tbody = document.querySelector('#tablaIpsLibres tbody');
        const mas = document.getElementById('masIpsLibres');
        let libres = [], redActual = '', limite = 100, carga = null, operando = false;
        function filaMensaje(mensaje) {
            tbody.replaceChildren();
            const celda = tbody.insertRow().insertCell(); celda.colSpan = 2; celda.textContent = mensaje;
        }
        function pintarLibres() {
            const lista = libres.filter(ip => ip.includes(filtroLibre.value.trim()));
            tbody.replaceChildren();
            lista.slice(0, limite).forEach(ip => {
                const fila = tbody.insertRow(); fila.insertCell().textContent = ip;
                const accion = fila.insertCell();
                if (gestion) {
                    const button = document.createElement('button');
                    button.type = 'button'; button.className = 'btn btn-sm btn-outline-secondary reservar-ip';
                    button.dataset.redId = redActual; button.dataset.ip = ip;
                    button.textContent = 'Reservar'; button.setAttribute('aria-label', 'Reservar ' + ip);
                    button.disabled = operando; accion.append(button);
                } else accion.textContent = 'Disponible';
            });
            if (!lista.length) filaMensaje('No hay direcciones libres que coincidan.');
            document.getElementById('libres-resultado').textContent = `Mostrando ${Math.min(limite, lista.length)} de ${lista.length} direcciones libres.`;
            mas.hidden = lista.length <= limite;
        }
        filtroLibre.addEventListener('input', () => { limite = 100; pintarLibres(); });
        mas.addEventListener('click', () => { limite += 100; pintarLibres(); });
        modalEl.addEventListener('hidden.bs.modal', () => carga?.abort());
        async function cargarLibres(button) {
            carga?.abort();
            const peticion = new AbortController(); carga = peticion;
            redActual = button.dataset.redId; libres = []; limite = 100;
            filtroLibre.value = ''; filtroLibre.disabled = true; mas.hidden = true;
            document.getElementById('libres-aviso').hidden = true;
            document.getElementById('modalNombreRed').textContent = button.dataset.redNombre;
            document.getElementById('libres-resultado').textContent = '';
            filaMensaje('Cargando direcciones libres…'); modal.show();
            try {
                const respuesta = await fetch('get_ips_libres.php?red_id=' + encodeURIComponent(redActual), {signal: peticion.signal, headers: {Accept: 'application/json'}});
                if (!respuesta.ok || respuesta.redirected) throw new Error('No se pudieron cargar las IPs libres. Recarga la página y vuelve a intentarlo.');
                const datos = await respuesta.json();
                if (!Array.isArray(datos) || datos.some(ip => typeof ip !== 'string')) throw new Error('La respuesta de direcciones libres no es válida.');
                if (carga !== peticion) return;
                libres = datos; pintarLibres();
            } catch (error) {
                if (error.name !== 'AbortError' && carga === peticion) filaMensaje(error.message || 'No se pudieron cargar las IPs libres.');
            } finally { if (carga === peticion) filtroLibre.disabled = false; }
        }
        async function esperarAnimaciones(el) {
            await Promise.all((el.getAnimations?.({subtree: true}) || []).map(a => a.finished.catch(() => {})));
        }
        function esperarCierre(el, cerrar) {
            return new Promise(resolve => {
                el.addEventListener('hidden.bs.modal', resolve, {once: true});
                if (cerrar) cerrar();
            });
        }
        document.addEventListener('click', async event => {
            const button = event.target.closest('.reservar-ip, .liberar-ip, .ver-ips-libres-completas');
            if (!button || operando) return;
            if (button.classList.contains('ver-ips-libres-completas')) { cargarLibres(button); return; }
            if (!gestion) return;
            operando = true;
            document.querySelectorAll('.reservar-ip, .liberar-ip').forEach(b => b.disabled = true);
            const reserva = button.classList.contains('reservar-ip');
            const desdeModal = modalEl.classList.contains('show');
            let recargando = false;
            try {
                if (desdeModal) {
                    await esperarAnimaciones(modalEl);
                    await esperarCierre(modalEl, () => modal.hide());
                }
                const equipo = button.dataset.equipo;
                const mensaje = reserva ? `¿Reservar la IP ${button.dataset.ip}? Quedará apartada sin equipo asociado.`
                    : `¿Liberar la IP ${button.dataset.ip}${equipo ? ' del equipo ' + equipo : ''}?\nSe eliminará su asignación o reserva del inventario. Revisa también la configuración del dispositivo.`;
                const confirmar = await window.appDialogs.confirm(mensaje, {
                    title: reserva ? 'Reservar dirección IP' : 'Liberar dirección IP',
                    okText: reserva ? 'Reservar' : 'Liberar', okClass: reserva ? 'btn btn-primary' : 'btn btn-danger'
                });
                const popup = document.getElementById('appPopupModal');
                if (popup) {
                    // Una cancelación rápida puede llegar durante la animación de apertura.
                    await esperarAnimaciones(popup);
                    if (popup.classList.contains('show')) await esperarCierre(popup, () => bootstrap.Modal.getOrCreateInstance(popup).hide());
                    else if (popup.getAttribute('aria-hidden') !== 'true') await esperarCierre(popup);
                }
                if (!confirmar) return;
                const body = new URLSearchParams(reserva ? {red_id: button.dataset.redId, ip: button.dataset.ip} : {id_ip: button.dataset.idIp});
                const respuesta = await fetch(reserva ? 'ip_reservar.php' : 'ip_liberar.php', {method: 'POST', body, headers: {Accept: 'text/plain'}});
                const mensajeServidor = await respuesta.text();
                if (respuesta.redirected) throw new Error('La sesión ha caducado. Recarga la página e inicia sesión.');
                if (!respuesta.ok) throw new Error(mensajeServidor.trim().startsWith('<') ? 'No se pudo completar la operación. Recarga la página y vuelve a intentarlo.' : mensajeServidor || 'No se pudo completar la operación.');
                if (mensajeServidor.trim() !== 'OK') throw new Error('El servidor no ha confirmado la operación. Recarga para comprobar el estado de la IP.');
                guardarContexto();
                try { sessionStorage.setItem(avisoKey, `IP ${button.dataset.ip} ${reserva ? 'reservada' : 'liberada'} correctamente.`); } catch { /* Aviso opcional. */ }
                recargando = true; location.reload();
            } catch (error) { aviso(error.message || 'No se pudo completar la operación. Comprueba la conexión.', true); }
            finally {
                if (!recargando) {
                    operando = false;
                    document.querySelectorAll('.reservar-ip, .liberar-ip').forEach(b => b.disabled = false);
                    if (desdeModal) modal.show();
                    else if (!document.getElementById('redes-aviso').hidden) document.getElementById('redes-aviso').scrollIntoView({block: 'nearest'});
                }
            }
        });
    });
})();
