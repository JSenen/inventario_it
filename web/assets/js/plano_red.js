(() => {
    'use strict';
    const datos = JSON.parse(document.getElementById('plano-datos').textContent);
    const $ = id => document.getElementById(id);
    const tipos = { rack: 'Rack', router: 'Router', switch: 'Switch', firewall: 'Firewall', panel: 'Panel de parcheo', toma: 'Toma', equipo: 'Equipo', ap: 'Punto de acceso', otro: 'Otro' };
    const simbolos = { rack: '▤', router: '⇄', switch: '⇆', firewall: '▥', panel: '▦', toma: '□', equipo: '▣', ap: '◉', otro: '◇' };
    const medios = { cobre: 'Cobre', fibra: 'Fibra', wifi: 'Wi-Fi', otro: 'Otro' };
    const copia = valor => JSON.parse(JSON.stringify(valor));
    let documento = copia(datos.plano.documento), version = datos.plano.version;
    let zoom = 1, sucio = false, guardando = false, seleccion = null, historial = [], arrastre = null, ignorarClick = false;
    let visibles = new Set(), ancho = 1800, alto = 1100;
    const editable = datos.editable;
    const equipos = datos.equipos;
    const nodosDOM = new Map();
    const normalizar = valor => String(valor ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
    const equipoDe = nodo => nodo.equipo_id ? equipos[nodo.equipo_id] : null;
    const ubicacionDe = nodo => nodo.ubicacion || equipoDe(nodo)?.ubicacion || '';
    const nombreNodo = id => documento.nodos.find(n => n.id === id)?.nombre || 'Elemento no disponible';
    const puedeCambiar = () => editable && !guardando;
    const nuevoId = prefijo => prefijo + (globalThis.crypto?.randomUUID?.().replaceAll('-', '') || Date.now().toString(36) + Math.random().toString(36).slice(2));

    function mensaje(texto, error = false) {
        $('plano-mensaje').textContent = texto;
        $('plano-mensaje').className = 'alert ' + (error ? 'alert-danger' : 'alert-success');
        $('plano-mensaje').hidden = false;
    }
    function actualizarEstado() {
        $('plano-estado').textContent = guardando ? 'Guardando…' : sucio ? 'Cambios sin guardar' : 'Guardado · versión ' + version;
        if (editable) {
            $('plano-guardar').disabled = guardando || !sucio;
            $('plano-deshacer').disabled = guardando || !historial.length;
            for (const id of ['plano-nuevo', 'plano-conectar', 'plano-ordenar']) $(id).disabled = guardando;
        }
    }
    function recordar(estado = documento) {
        historial.push(copia(estado));
        if (historial.length > 30) historial.shift();
    }
    function cambio() { sucio = true; actualizarEstado(); }
    function opcion(valor, texto) { return new Option(texto, valor); }
    function rellenarFiltros() {
        const ubicacion = $('plano-ubicacion').value, rack = $('plano-rack').value;
        const ubicaciones = [...new Set(documento.nodos.map(ubicacionDe).filter(Boolean))].sort((a,b) => a.localeCompare(b, 'es'));
        $('plano-ubicacion').replaceChildren(opcion('', 'Todas'), ...ubicaciones.map(v => opcion(v,v)));
        if (ubicaciones.includes(ubicacion)) $('plano-ubicacion').value = ubicacion;
        const racks = documento.nodos.filter(n => n.tipo === 'rack').sort((a,b) => a.nombre.localeCompare(b.nombre, 'es'));
        $('plano-rack').replaceChildren(opcion('', 'Todos'), ...racks.map(n => opcion(n.id,n.nombre)));
        if (racks.some(n => n.id === rack)) $('plano-rack').value = rack;
    }
    function aplicarZoom() {
        $('plano-mundo').style.width = ancho + 'px'; $('plano-mundo').style.height = alto + 'px';
        $('plano-mundo').style.transform = `scale(${zoom})`;
        $('plano-espacio').style.width = Math.ceil(ancho * zoom) + 'px';
        $('plano-espacio').style.height = Math.ceil(alto * zoom) + 'px';
        $('plano-zoom-reset').textContent = Math.round(zoom * 100) + '%';
    }
    function dimensiones() {
        ancho = Math.max(1800, ...documento.nodos.map(n => n.x + 450));
        alto = Math.max(1100, ...documento.nodos.map(n => n.y + 300));
        aplicarZoom();
    }
    function crearNodoDOM(nodo) {
        const boton = document.createElement('button'); boton.type = 'button';
        boton.className = 'plano-nodo tipo-' + nodo.tipo + (editable ? ' editable' : '');
        boton.style.left = nodo.x + 'px'; boton.style.top = nodo.y + 'px';
        const titulo = document.createElement('strong'); titulo.textContent = simbolos[nodo.tipo] + ' ' + nodo.nombre;
        const tipo = document.createElement('small'); tipo.textContent = tipos[nodo.tipo] + (nodo.rack_id ? ' · ' + nombreNodo(nodo.rack_id) : '');
        const equipo = equipoDe(nodo), linea = document.createElement('small');
        linea.textContent = equipo ? [equipo.etiqueta, equipo.hostname].filter(Boolean).join(' · ') || 'Equipo #' + equipo.id : nodo.equipo_id ? 'Vínculo no disponible' : ubicacionDe(nodo) || 'Sin vínculo al inventario';
        const ips = document.createElement('small'); ips.textContent = equipo?.ips || '';
        boton.append(titulo, tipo, linea, ips);
        boton.title = [nodo.nombre, ubicacionDe(nodo), equipo?.ips].filter(Boolean).join(' · ');
        boton.setAttribute('aria-label', nodo.nombre + ', ' + tipos[nodo.tipo]);
        boton.addEventListener('click', () => { if (!ignorarClick) seleccionar('nodo', nodo.id); });
        boton.addEventListener('dblclick', () => { if (puedeCambiar()) abrirNodo(nodo); });
        boton.addEventListener('pointerdown', evento => iniciarArrastre(evento, nodo, boton));
        boton.addEventListener('pointermove', moverArrastre);
        boton.addEventListener('pointerup', terminarArrastre);
        boton.addEventListener('pointercancel', cancelarArrastre);
        boton.addEventListener('keydown', evento => {
            if (!puedeCambiar() || !['ArrowLeft','ArrowRight','ArrowUp','ArrowDown'].includes(evento.key)) return;
            evento.preventDefault(); recordar();
            const paso = evento.shiftKey ? 20 : 5;
            if (evento.key === 'ArrowLeft') nodo.x = Math.max(0, nodo.x - paso);
            if (evento.key === 'ArrowRight') nodo.x = Math.min(8000, nodo.x + paso);
            if (evento.key === 'ArrowUp') nodo.y = Math.max(0, nodo.y - paso);
            if (evento.key === 'ArrowDown') nodo.y = Math.min(8000, nodo.y + paso);
            boton.style.left = nodo.x + 'px'; boton.style.top = nodo.y + 'px';
            dimensiones(); dibujarEnlaces(); cambio();
        });
        return boton;
    }
    function renderizar() {
        nodosDOM.clear(); $('plano-nodos').replaceChildren();
        for (const nodo of documento.nodos) { const el = crearNodoDOM(nodo); nodosDOM.set(nodo.id, el); $('plano-nodos').append(el); }
        rellenarFiltros(); dimensiones(); filtrar(); mostrarDetalle(); actualizarEstado();
    }
    function filtrar() {
        const terminos = normalizar($('plano-buscar').value).split(/\s+/).filter(Boolean);
        const lugar = $('plano-ubicacion').value, rack = $('plano-rack').value;
        visibles = new Set();
        for (const nodo of documento.nodos) {
            const equipo = equipoDe(nodo);
            const texto = normalizar([nodo.nombre, tipos[nodo.tipo], nodo.notas, ubicacionDe(nodo), equipo?.etiqueta, equipo?.hostname, equipo?.ips, nombreNodo(nodo.rack_id)].join(' '));
            const visible = (!lugar || ubicacionDe(nodo) === lugar) && (!rack || nodo.id === rack || nodo.rack_id === rack) && terminos.every(t => texto.includes(t));
            nodosDOM.get(nodo.id).hidden = !visible;
            if (visible) visibles.add(nodo.id);
        }
        $('plano-recuento').textContent = visibles.size + ' de ' + documento.nodos.length + ' elementos · ' + documento.enlaces.filter(e => visibles.has(e.origen) && visibles.has(e.destino)).length + ' conexiones visibles';
        $('plano-vacio').hidden = visibles.size > 0;
        $('plano-vacio').textContent = documento.nodos.length ? 'No hay elementos que coincidan. Prueba a quitar los filtros.' : editable ? 'Este plano está vacío. Empieza por «Añadir elemento»: puedes crear un rack, un router o elegir un dispositivo del inventario.' : 'Este plano todavía no tiene elementos.';
        dibujarEnlaces(); listarEnlaces();
    }
    function svg(tag, atributos = {}) {
        const el = document.createElementNS('http://www.w3.org/2000/svg', tag);
        for (const [clave, valor] of Object.entries(atributos)) el.setAttribute(clave, valor);
        return el;
    }
    function textoEnlace(enlace) { return nombreNodo(enlace.origen) + (enlace.puerto_origen ? ' [' + enlace.puerto_origen + ']' : '') + ' ↔ ' + nombreNodo(enlace.destino) + (enlace.puerto_destino ? ' [' + enlace.puerto_destino + ']' : '') + ' · ' + medios[enlace.medio]; }
    function dibujarEnlaces() {
        const capa = $('plano-enlaces'); capa.replaceChildren(); capa.setAttribute('width', ancho); capa.setAttribute('height', alto);
        const mapa = new Map(documento.nodos.map(n => [n.id,n]));
        const pares = new Map();
        for (const enlace of documento.enlaces) {
            if (!visibles.has(enlace.origen) || !visibles.has(enlace.destino)) continue;
            const a = mapa.get(enlace.origen), b = mapa.get(enlace.destino);
            if (!a || !b) continue;
            const clave = [a.id,b.id].sort().join(':'); const indice = pares.get(clave) || 0; pares.set(clave, indice + 1);
            const derecha = b.x >= a.x;
            const x1 = a.x + (derecha ? 200 : 0), y1 = a.y + 50, x2 = b.x + (derecha ? 0 : 200), y2 = b.y + 50;
            const desplazamiento = Math.max(70, Math.abs(x2 - x1) / 2) + indice * 25;
            const path = svg('path', { d: `M ${x1} ${y1} C ${x1 + (derecha ? desplazamiento : -desplazamiento)} ${y1 + indice * 25}, ${x2 + (derecha ? -desplazamiento : desplazamiento)} ${y2 + indice * 25}, ${x2} ${y2}`, class: 'plano-enlace ' + enlace.medio + (seleccion?.tipo === 'enlace' && seleccion.id === enlace.id ? ' seleccionado' : ''), tabindex: '0', role: 'button', 'aria-label': textoEnlace(enlace) });
            const titulo = svg('title'); titulo.textContent = textoEnlace(enlace); path.append(titulo);
            path.addEventListener('click', () => seleccionar('enlace', enlace.id));
            path.addEventListener('keydown', evento => { if (evento.key === 'Enter' || evento.key === ' ') { evento.preventDefault(); seleccionar('enlace', enlace.id); } });
            capa.append(path);
            const texto = svg('text', { x: (x1 + x2) / 2, y: (y1 + y2) / 2 - 8 + indice * 20, 'text-anchor': 'middle', class: 'plano-etiqueta-enlace' });
            texto.textContent = [enlace.puerto_origen || '?', enlace.puerto_destino || '?'].join(' ↔ '); capa.append(texto);
        }
    }
    function listarEnlaces() {
        const lista = $('plano-lista-enlaces'); lista.replaceChildren(); const grupo = document.createElement('div'); grupo.className = 'list-group';
        for (const enlace of documento.enlaces.filter(e => visibles.has(e.origen) && visibles.has(e.destino))) {
            const boton = document.createElement('button'); boton.type = 'button'; boton.className = 'list-group-item list-group-item-action'; boton.textContent = textoEnlace(enlace); boton.addEventListener('click', () => seleccionar('enlace', enlace.id)); grupo.append(boton);
        }
        if (!grupo.children.length) lista.textContent = 'No hay conexiones registradas entre los elementos visibles.'; else lista.append(grupo);
    }
    function seleccionar(tipo, id) { seleccion = { tipo, id }; mostrarDetalle(); dibujarEnlaces(); }
    function botonDetalle(texto, accion, clase = 'btn-outline-primary') {
        const boton = document.createElement('button'); boton.type = 'button'; boton.className = 'btn btn-sm ' + clase + ' me-1 mb-2'; boton.textContent = texto; boton.addEventListener('click', accion); return boton;
    }
    function mostrarDetalle() {
        const panel = $('plano-detalle'); panel.replaceChildren();
        for (const [id,el] of nodosDOM) el.classList.toggle('seleccionado', seleccion?.tipo === 'nodo' && seleccion.id === id);
        if (!seleccion) { panel.textContent = 'Selecciona un elemento o una conexión del plano.'; return; }
        const item = (seleccion.tipo === 'nodo' ? documento.nodos : documento.enlaces).find(n => n.id === seleccion.id);
        if (!item) { seleccion = null; panel.textContent = 'Selecciona un elemento o una conexión del plano.'; return; }
        const titulo = document.createElement('h3'); titulo.className = 'h6'; titulo.textContent = seleccion.tipo === 'nodo' ? item.nombre : 'Conexión'; panel.append(titulo);
        const lista = document.createElement('dl');
        function dato(nombre, valor) { const dt = document.createElement('dt'), dd = document.createElement('dd'); dt.textContent = nombre; dd.textContent = valor || '—'; lista.append(dt,dd); }
        if (seleccion.tipo === 'nodo') {
            const equipo = equipoDe(item);
            dato('Tipo', tipos[item.tipo]); dato('Ubicación', ubicacionDe(item)); dato('Rack', item.rack_id ? nombreNodo(item.rack_id) : 'Sin asignar');
            if (item.equipo_id) {
                dato('Inventario', equipo ? [equipo.etiqueta, equipo.hostname, equipo.marca, equipo.modelo].filter(Boolean).join(' · ') : 'El vínculo ya no está disponible. Puedes quitarlo al editar.');
                dato('IP registradas', equipo?.ips);
            }
            dato('Notas', item.notas); panel.append(lista);
            if (equipo) { const enlace = document.createElement('a'); enlace.href = 'equipo_ver.php?id=' + equipo.id; enlace.className = 'btn btn-sm btn-outline-secondary mb-2'; enlace.textContent = 'Abrir ficha del inventario'; panel.append(enlace); }
            if (editable) {
                panel.append(botonDetalle('Editar elemento', () => { if (puedeCambiar()) abrirNodo(item); }));
                panel.append(botonDetalle('Conectar con…', () => abrirEnlace(null, item.id)));
                panel.append(botonDetalle('Eliminar elemento', () => eliminarNodo(item), 'btn-outline-danger'));
            }
        } else {
            dato('Origen', nombreNodo(item.origen)); dato('Puerto de origen', item.puerto_origen); dato('Destino', nombreNodo(item.destino)); dato('Puerto de destino', item.puerto_destino); dato('Medio', medios[item.medio]); dato('Notas', item.notas); panel.append(lista);
            if (editable) {
                panel.append(botonDetalle('Editar conexión', () => abrirEnlace(item)));
                panel.append(botonDetalle('Eliminar conexión', () => { if (!puedeCambiar() || !confirm('¿Quitar esta conexión del plano? Los cambios se aplicarán al guardar.')) return; recordar(); documento.enlaces = documento.enlaces.filter(e => e.id !== item.id); seleccion = null; cambio(); renderizar(); }, 'btn-outline-danger'));
            }
        }
    }
    function iniciarArrastre(evento, nodo, el) {
        if (!puedeCambiar() || evento.button !== 0) return;
        arrastre = { id: nodo.id, el, puntero: evento.pointerId, inicioX: evento.clientX, inicioY: evento.clientY, x: nodo.x, y: nodo.y, previo: copia(documento), movido: false };
        el.setPointerCapture(evento.pointerId);
    }
    function moverArrastre(evento) {
        if (!arrastre || evento.pointerId !== arrastre.puntero) return;
        const dx = (evento.clientX - arrastre.inicioX) / zoom, dy = (evento.clientY - arrastre.inicioY) / zoom;
        if (!arrastre.movido && Math.hypot(dx,dy) < 4) return;
        const nodo = documento.nodos.find(n => n.id === arrastre.id);
        arrastre.movido = true; arrastre.el.classList.add('arrastrando');
        nodo.x = Math.round(Math.max(0, Math.min(8000, arrastre.x + dx))); nodo.y = Math.round(Math.max(0, Math.min(8000, arrastre.y + dy)));
        arrastre.el.style.left = nodo.x + 'px'; arrastre.el.style.top = nodo.y + 'px'; dibujarEnlaces();
    }
    function terminarArrastre(evento) {
        if (!arrastre || evento.pointerId !== arrastre.puntero) return;
        const anterior = arrastre; arrastre = null; anterior.el.classList.remove('arrastrando');
        if (anterior.el.hasPointerCapture(evento.pointerId)) anterior.el.releasePointerCapture(evento.pointerId);
        if (anterior.movido) { recordar(anterior.previo); cambio(); dimensiones(); seleccionar('nodo', anterior.id); ignorarClick = true; setTimeout(() => { ignorarClick = false; },0); }
    }
    function cancelarArrastre() { if (arrastre) { documento = arrastre.previo; arrastre = null; renderizar(); } }
    function posicionNueva() {
        const vista = $('plano-viewport');
        const origenX = Math.min(7800, Math.round(vista.scrollLeft / zoom + 40));
        const origenY = Math.min(7800, Math.round(vista.scrollTop / zoom + 40));
        const columnas = Math.max(1, Math.floor((vista.clientWidth / zoom - 60) / 240));
        for (let i = 0; i <= 500; i++) {
            const x = origenX + (i % columnas) * 240, y = origenY + Math.floor(i / columnas) * 140;
            if (x > 8000 || y > 8000) continue;
            if (documento.nodos.every(n => x + 220 <= n.x || n.x + 220 <= x || y + 120 <= n.y || n.y + 120 <= y)) return { x, y };
        }
        return { x: origenX, y: origenY };
    }
    function abrirNodo(nodo = null) {
        if (!puedeCambiar()) return;
        const form = $('plano-form-nodo'); form.reset(); $('nodo-error').hidden = true;
        const actual = nodo || { id: '', nombre: '', tipo: 'rack', ubicacion: '', notas: '', equipo_id: null, rack_id: null, ...posicionNueva() };
        for (const campo of ['id','nombre','tipo','ubicacion','notas','x','y']) form.elements[campo].value = actual[campo];
        form.elements.equipo_id.value = actual.equipo_id || '';
        form.elements.rack_id.replaceChildren(opcion('', 'Sin rack'), ...documento.nodos.filter(n => n.tipo === 'rack' && n.id !== actual.id).map(n => opcion(n.id,n.nombre)));
        form.elements.rack_id.value = actual.rack_id || ''; actualizarTipoNodo(); mostrarVinculo(); $('plano-editor-nodo').showModal();
    }
    function actualizarTipoNodo() { const form = $('plano-form-nodo'); const esRack = form.elements.tipo.value === 'rack'; form.elements.rack_id.disabled = esRack; if (esRack) form.elements.rack_id.value = ''; }
    function mostrarVinculo() { const id = $('plano-form-nodo').elements.equipo_id.value; const eq = equipos[id]; $('nodo-vinculo').textContent = id ? eq ? [eq.etiqueta, eq.hostname, eq.ips].filter(Boolean).join(' · ') || 'Equipo #' + id : 'Vínculo no disponible: usa «Sin vínculo» para quitarlo.' : 'Elemento independiente, sin ficha de inventario.'; }
    function eliminarNodo(nodo) {
        if (!puedeCambiar()) return;
        const cantidad = documento.enlaces.filter(e => e.origen === nodo.id || e.destino === nodo.id).length;
        if (!confirm('¿Quitar «' + nodo.nombre + '» del plano y sus ' + cantidad + ' conexiones? El dispositivo del inventario se conserva. Los elementos de su rack quedarán sin rack asignado.')) return;
        recordar(); documento.nodos = documento.nodos.filter(n => n.id !== nodo.id); documento.enlaces = documento.enlaces.filter(e => e.origen !== nodo.id && e.destino !== nodo.id);
        for (const n of documento.nodos) if (n.rack_id === nodo.id) n.rack_id = null;
        seleccion = null; cambio(); renderizar();
    }
    function abrirEnlace(enlace = null, origen = '') {
        if (!puedeCambiar()) return;
        if (documento.nodos.length < 2) { mensaje('Añade al menos dos elementos para registrar una conexión.', true); return; }
        const form = $('plano-form-enlace'); form.reset(); $('enlace-error').hidden = true;
        const opciones = documento.nodos.slice().sort((a,b) => a.nombre.localeCompare(b.nombre,'es'));
        for (const campo of ['origen','destino']) form.elements[campo].replaceChildren(opcion('', 'Selecciona elemento'), ...opciones.map(n => opcion(n.id,n.nombre)));
        const actual = enlace || { id: '', origen, destino: '', puerto_origen: '', puerto_destino: '', medio: 'cobre', notas: '' };
        for (const campo of ['id','origen','destino','puerto_origen','puerto_destino','medio','notas']) form.elements[campo].value = actual[campo];
        $('plano-editor-enlace').showModal();
    }
    async function peticion(url, opciones = {}) {
        const respuesta = await fetch(url, { credentials: 'same-origin', ...opciones });
        let salida;
        try { salida = await respuesta.json(); } catch { throw new Error('No se pudo interpretar la respuesta. Comprueba tu sesión y la conexión.'); }
        if (!respuesta.ok) throw new Error(salida.error || 'No se pudo completar la operación.');
        return salida;
    }
    if (editable) {
        $('plano-nuevo').addEventListener('click', () => abrirNodo());
        $('plano-conectar').addEventListener('click', () => abrirEnlace(null, seleccion?.tipo === 'nodo' ? seleccion.id : ''));
        $('nodo-tipo').addEventListener('change', actualizarTipoNodo);
        $('nodo-desvincular').addEventListener('click', () => { $('plano-form-nodo').elements.equipo_id.value = ''; mostrarVinculo(); });
        $('nodo-buscar-equipo').addEventListener('click', () => { $('plano-resultados-equipo').replaceChildren(); $('plano-buscador-equipo').showModal(); $('plano-buscar-equipo').focus(); });
        $('plano-form-buscar').addEventListener('submit', async evento => {
            evento.preventDefault(); const boton = evento.submitter || evento.currentTarget.querySelector('button'); boton.disabled = true;
            const resultados = $('plano-resultados-equipo'); resultados.textContent = 'Buscando…';
            try {
                const salida = await peticion('plano_red_api.php?accion=equipos&q=' + encodeURIComponent($('plano-buscar-equipo').value));
                resultados.replaceChildren();
                const lista = document.createElement('div'); lista.className = 'list-group';
                for (const eq of salida.equipos) {
                    const botonElegir = document.createElement('button'); botonElegir.type = 'button'; botonElegir.className = 'list-group-item list-group-item-action';
                    const usado = documento.nodos.some(n => n.equipo_id === eq.id && n.id !== $('plano-form-nodo').elements.id.value);
                    botonElegir.textContent = [eq.etiqueta || 'Equipo #' + eq.id, eq.tipo, eq.hostname, eq.ips, eq.ubicacion, usado ? 'Ya está en este plano' : ''].filter(Boolean).join(' · '); botonElegir.disabled = usado;
                    botonElegir.addEventListener('click', () => {
                        equipos[eq.id] = eq; const form = $('plano-form-nodo'); form.elements.equipo_id.value = eq.id;
                        if (!form.elements.nombre.value.trim()) form.elements.nombre.value = (eq.etiqueta || eq.hostname || [eq.tipo,eq.marca,eq.modelo].filter(Boolean).join(' ') || 'Equipo #' + eq.id).slice(0,100);
                        const tipoEq = normalizar(eq.tipo);
                        const elegido = tipoEq.includes('switch') ? 'switch' : tipoEq.includes('router') ? 'router' : tipoEq.includes('firewall') ? 'firewall' : tipoEq.includes('rack') ? 'rack' : 'equipo';
                        form.elements.tipo.value = elegido; actualizarTipoNodo(); mostrarVinculo(); $('plano-buscador-equipo').close();
                    }); lista.append(botonElegir);
                }
                if (!lista.children.length) resultados.textContent = 'No se encontraron dispositivos. Prueba con otra etiqueta o IP.'; else resultados.append(lista);
            } catch (error) { resultados.textContent = error.message; } finally { boton.disabled = false; }
        });
        $('plano-form-nodo').addEventListener('submit', evento => {
            evento.preventDefault(); if (!puedeCambiar()) return;
            const form = evento.currentTarget, id = form.elements.id.value || nuevoId('n');
            const equipoId = form.elements.equipo_id.value ? Number(form.elements.equipo_id.value) : null;
            if (equipoId && documento.nodos.some(n => n.equipo_id === equipoId && n.id !== id)) { $('nodo-error').textContent = 'Ese dispositivo ya está en este plano.'; $('nodo-error').hidden = false; return; }
            if (documento.nodos.length >= 500 && !form.elements.id.value) { $('nodo-error').textContent = 'El plano admite hasta 500 elementos.'; $('nodo-error').hidden = false; return; }
            const nodo = { id, nombre: form.elements.nombre.value.trim(), tipo: form.elements.tipo.value, ubicacion: form.elements.ubicacion.value.trim(), notas: form.elements.notas.value.trim(), x: Number(form.elements.x.value), y: Number(form.elements.y.value), equipo_id: equipoId, rack_id: form.elements.rack_id.value || null };
            if (!nodo.nombre) return;
            const anterior = documento.nodos.find(n => n.id === id);
            if (anterior?.tipo === 'rack' && nodo.tipo !== 'rack' && documento.nodos.some(n => n.rack_id === id)) { $('nodo-error').textContent = 'Este rack tiene elementos asignados. Quítales primero el rack antes de cambiar su tipo.'; $('nodo-error').hidden = false; return; }
            recordar(); if (anterior) documento.nodos[documento.nodos.indexOf(anterior)] = nodo; else documento.nodos.push(nodo);
            seleccion = { tipo: 'nodo', id }; $('plano-editor-nodo').close(); cambio(); renderizar();
        });
        $('plano-form-enlace').addEventListener('submit', evento => {
            evento.preventDefault(); if (!puedeCambiar()) return;
            const form = evento.currentTarget, id = form.elements.id.value || nuevoId('e');
            const enlace = { id }; for (const campo of ['origen','destino','puerto_origen','puerto_destino','medio','notas']) enlace[campo] = form.elements[campo].value.trim();
            let error = '';
            if (enlace.origen === enlace.destino) error = 'Elige dos elementos distintos.';
            if (documento.enlaces.length >= 1000 && !form.elements.id.value) error = 'El plano admite hasta 1000 conexiones.';
            for (const [nodo,puerto] of [[enlace.origen,enlace.puerto_origen],[enlace.destino,enlace.puerto_destino]]) {
                if (puerto && documento.enlaces.some(e => e.id !== id && ((e.origen === nodo && e.puerto_origen.toUpperCase() === puerto.toUpperCase()) || (e.destino === nodo && e.puerto_destino.toUpperCase() === puerto.toUpperCase())))) error = 'Ese puerto ya está utilizado. Revisa las conexiones o deja el puerto sin especificar.';
            }
            if (error) { $('enlace-error').textContent = error; $('enlace-error').hidden = false; return; }
            recordar(); const indice = documento.enlaces.findIndex(e => e.id === id); if (indice < 0) documento.enlaces.push(enlace); else documento.enlaces[indice] = enlace;
            seleccion = { tipo: 'enlace', id }; $('plano-editor-enlace').close(); cambio(); renderizar();
        });
        $('plano-deshacer').addEventListener('click', () => { if (!puedeCambiar() || !historial.length) return; documento = historial.pop(); seleccion = null; cambio(); renderizar(); });
        $('plano-ordenar').addEventListener('click', () => {
            if (!puedeCambiar() || !documento.nodos.length) return;
            recordar(); const lista = documento.nodos.slice().sort((a,b) => (a.tipo === 'rack' ? a.nombre : nombreNodo(a.rack_id)).localeCompare(b.tipo === 'rack' ? b.nombre : nombreNodo(b.rack_id), 'es') || (a.tipo === 'rack' ? -1 : b.tipo === 'rack' ? 1 : a.nombre.localeCompare(b.nombre,'es')));
            const columnas = Math.max(5, Math.ceil(lista.length / 50));
            lista.forEach((n,i) => { n.x = 50 + (i % columnas) * 280; n.y = 50 + Math.floor(i / columnas) * 140; });
            cambio(); renderizar();
        });
        $('plano-guardar').addEventListener('click', async () => {
            if (!puedeCambiar() || !sucio || arrastre) return;
            guardando = true; actualizarEstado();
            try {
                const salida = await peticion('plano_red_api.php', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': datos.csrf }, body: JSON.stringify({ tipo: datos.plano.tipo, version, documento }) });
                version = salida.plano.version; documento = salida.plano.documento; sucio = false; historial = []; mensaje('Plano guardado. La otra infraestructura conserva su propio plano.'); renderizar();
            } catch (error) { mensaje(error.message, true); } finally { guardando = false; actualizarEstado(); }
        });
        document.querySelectorAll('[data-cerrar]').forEach(boton => boton.addEventListener('click', () => $(boton.dataset.cerrar).close()));
    }
    $('plano-buscar').addEventListener('input', filtrar); $('plano-ubicacion').addEventListener('change', filtrar); $('plano-rack').addEventListener('change', filtrar);
    $('plano-limpiar').addEventListener('click', () => { $('plano-buscar').value = ''; $('plano-ubicacion').value = ''; $('plano-rack').value = ''; filtrar(); });
    function cambiarZoom(nuevo) { const vista = $('plano-viewport'), factor = Math.min(2, Math.max(.15,nuevo)) / zoom; const x = (vista.scrollLeft + vista.clientWidth / 2) * factor - vista.clientWidth / 2, y = (vista.scrollTop + vista.clientHeight / 2) * factor - vista.clientHeight / 2; zoom = Math.min(2,Math.max(.15,nuevo)); aplicarZoom(); vista.scrollLeft = x; vista.scrollTop = y; }
    $('plano-zoom-menos').addEventListener('click', () => cambiarZoom(zoom - .1)); $('plano-zoom-mas').addEventListener('click', () => cambiarZoom(zoom + .1)); $('plano-zoom-reset').addEventListener('click', () => cambiarZoom(1));
    $('plano-ajustar').addEventListener('click', () => {
        const lista = documento.nodos.filter(n => visibles.has(n.id)); if (!lista.length) return;
        const minX = Math.min(...lista.map(n => n.x)), minY = Math.min(...lista.map(n => n.y)), maxX = Math.max(...lista.map(n => n.x + 200)), maxY = Math.max(...lista.map(n => n.y + 100));
        const vista = $('plano-viewport'); zoom = Math.max(.15,Math.min(1.5, (vista.clientWidth - 60) / Math.max(260,maxX-minX), (vista.clientHeight-60) / Math.max(160,maxY-minY))); aplicarZoom(); vista.scrollLeft = Math.max(0,minX*zoom-30); vista.scrollTop = Math.max(0,minY*zoom-30);
    });
    window.addEventListener('beforeunload', evento => { if (sucio || arrastre?.movido) { evento.preventDefault(); evento.returnValue = ''; } });
    renderizar();
})();
