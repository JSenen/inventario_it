(() => {
    'use strict';
    const root = document.querySelector('.asset-workspace');
    if (!root) return;
    const modo = root.dataset.assetMode, tipo = root.dataset.assetKind;
    const normal = valor => String(valor ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/\s+/g,' ').trim();
    const crear = (tag, clase = '', texto = '') => { const el = document.createElement(tag); el.className = clase; el.textContent = texto; return el; };
    const campos = form => [...form.elements].filter(el => ['INPUT','SELECT','TEXTAREA'].includes(el.tagName) && el.name);
    const controlNombre = (form,nombre) => campos(form).find(el => el.name === nombre || el.name === nombre + '[]');
    let secuencia = 0;
    const idCampo = el => el.id || (el.id = 'activo-campo-' + (++secuencia));
    const estadoColor = valor => {
        const texto = normal(valor);
        if (/definitiva|extraviad|\bbaja\b/.test(texto)) return 'out';
        if (/averiad|reservad/.test(texto)) return 'warning';
        if (/almacen|disponible/.test(texto)) return 'stock';
        if (/activo|asignad|en uso/.test(texto)) return 'ok';
        return 'neutral';
    };
    const aviso = crear('div','asset-status-message'); aviso.setAttribute('role','status'); aviso.setAttribute('aria-live','polite');
    root.append(aviso);
    function informar(texto) { aviso.textContent = texto; }
    function mostrarContenido(el) {
        for (let padre = el.parentElement; padre && root.contains(padre); padre = padre.parentElement) if (padre.tagName === 'DETAILS') padre.open = true;
        el.scrollIntoView({ block: 'center', behavior: 'smooth' });
        if (typeof el.focus === 'function') el.focus({ preventScroll: true });
    }
    function seccion(id,titulo,plegable = false) {
        const el = crear(plegable ? 'details' : 'section','asset-section'); el.id = 'activo-' + id;
        const encabezado = crear(plegable ? 'summary' : 'h2','',titulo);
        const cuerpo = crear('div','asset-section-body asset-fields'); el.append(encabezado,cuerpo);
        return { el, cuerpo, encabezado };
    }
    function navegacion(secciones, antes) {
        const nav = crear('nav','asset-navigation'); nav.setAttribute('aria-label','Secciones de la ficha');
        for (const s of secciones) {
            const a = crear('a','',s.encabezado.textContent); a.href = '#' + s.el.id;
            a.addEventListener('click', evento => { evento.preventDefault(); if (s.el.tagName === 'DETAILS') s.el.open = true; s.el.scrollIntoView({ behavior:'smooth', block:'start' }); });
            nav.append(a); s.enlace = a;
        }
        antes.before(nav); return nav;
    }
    function grupoCampo(nombre) {
        nombre = nombre.replace(/\[\]$/,'');
        if (['ua_fisica','ua_sap'].includes(nombre)) return 'ubicaciones';
        if (tipo === 'material') {
            if (['stock_actual','stock_minimo','cantidad','tipo','motivo'].includes(nombre)) return 'estado';
            if (['modelos_compatibles','equipo_id','destinatario_tip'].includes(nombre)) return 'relaciones';
        }
        if (['imagen','imagen_nueva','imagen_existente','imagen_actual','adjuntos','borrar_adjuntos'].includes(nombre)) return 'documentos';
        if (['gestion_averia','tipo_averia','num_asunto','desc_averia','empresa_ext'].includes(nombre)) return 'incidencias';
        if (['pin','puk'].includes(nombre)) return 'seguridad';
        if (['proveedor','coste','coste_unitario','tarifa','licencias','fecha_compra'].includes(nombre)) return nombre === 'fecha_compra' ? 'estado' : 'adicionales';
        if (['notas','observaciones'].includes(nombre)) return 'notas';
        if (['estado','fecha_alta','fecha_baja'].includes(nombre)) return 'estado';
        if (['usuario_asignado','ubicacion','departamento','seccion','seccion_id'].includes(nombre)) return 'asignacion';
        if (['red_id','ip','mac'].includes(nombre)) return 'red';
        if (['monitores','sim_id','sim_id_pti','dock_id_pti','numero','numero_corto','operador'].includes(nombre)) return 'relaciones';
        return 'identificacion';
    }
    function esColumna(el) { return [...el.classList].some(c => /^col(?:-(?:sm|md|lg|xl|xxl))?(?:-\d+)?$/.test(c)); }
    function organizarFormulario(form) {
        const legacyLabel=form.querySelector('[name="ubicacion"]')?.labels?.[0];
        if (tipo !== 'material' && legacyLabel) {legacyLabel.textContent='Ubicación anterior · referencia';for(const name of ['departamento','seccion','seccion_id']){const label=form.querySelector('[name="'+name+'"]')?.labels?.[0];if(label)label.textContent=(name==='departamento'?'Departamento':'Sección')+' anterior · referencia';}}
        const originales = campos(form), operaciones = [], contenedores = new Map();
        const antiguos = [...form.querySelectorAll('.card,.row')];
        const directos = [...form.children].filter(el => el.matches('h2,h3,hr,p.form-text'));
        const panelesMedia = new Set();
        for (const field of originales.filter(el => el.type !== 'hidden' && grupoCampo(el.name) === 'documentos')) {
            const card = field.closest('.card');
            if (card && form.contains(card) && [...card.querySelectorAll('input,select,textarea')].every(c => c.type === 'hidden' || ['documentos'].includes(grupoCampo(c.name || 'adjuntos')))) panelesMedia.add(card);
        }
        for (const imagen of form.querySelectorAll('img[id*="preview"]')) {
            const card = imagen.closest('.card');
            if (card && !card.querySelector('input:not([type="hidden"]),select,textarea')) panelesMedia.add(card);
        }
        function contenedor(field) {
            const bloqueEquipo = field.closest('[data-equipo-ubicaciones],[data-equipo-referencia]');
            if (bloqueEquipo) return bloqueEquipo;
            const panelUbicaciones = field.closest('.ua-form-panel'); if (panelUbicaciones) return panelUbicaciones;
            for (const card of panelesMedia) if (card.contains(field)) return card;
            const condicional = field.closest('#bloqueAveria,#bloque-imei-pti,#bloque-sim-pti,#bloque-dock-pti,#bloque-monitores'); if (condicional && form.contains(condicional)) return condicional;
            let fallback = null;
            for (let el = field.parentElement; el && el !== form; el = el.parentElement) {
                if (esColumna(el)) return el;
                if (!fallback && el.matches('.mb-3,.form-group')) fallback = el;
                if (el.classList.contains('card-body')) break;
            }
            return fallback || field.parentElement;
        }
        for (const field of originales) {
            if (field.type === 'hidden' || field.type === 'submit') continue;
            const bloque = contenedor(field);
            if (!bloque || bloque === form || bloque.contains(form)) continue;
            const grupo = panelesMedia.has(bloque) ? 'documentos' : bloque.classList.contains('ua-form-panel') ? 'ubicaciones' : bloque.id === 'bloqueAveria' ? 'incidencias' : grupoCampo(field.name);
            if (!contenedores.has(bloque)) contenedores.set(bloque,grupo);
        }
        for (const bloque of form.querySelectorAll('[data-equipo-ubicaciones],[data-equipo-referencia]')) {
            contenedores.set(bloque, 'asignacion');
        }
        for (const card of panelesMedia) contenedores.set(card,'documentos');
        const rau = form.querySelector('#rauEmailBox'); if (rau) contenedores.set(rau,'incidencias');
        // Un bloque especial incluye todos sus controles y no se descompone por dentro.
        for (const [bloque] of [...contenedores]) if ([...contenedores.keys()].some(otro => otro !== bloque && otro.contains(bloque))) contenedores.delete(bloque);
        const definiciones = [
            ['identificacion','Identificación',false],['ubicaciones','Ubicación física y SAP',false],['asignacion',tipo === 'material' ? 'Almacén y ubicación' : 'Asignación y ubicación',false],
            ['red','Red · IP y MAC',false],['relaciones',tipo === 'material' ? (form.querySelector('[name="tipo"]') ? 'Destino · opcional' : 'Compatibilidad') : tipo === 'sim' ? 'Línea y asignación' : 'Relaciones y red',false],['estado',tipo === 'material' ? 'Existencias y movimientos' : 'Estado y seguimiento',false],
            ['notas','Notas',false],['documentos',tipo === 'material' ? 'Imagen · opcional' : 'Imagen y adjuntos',true],['adicionales',tipo === 'material' ? 'Compra · opcional' : 'Compra y licencias · opcional',true],
            ['seguridad','Seguridad · PIN y PUK',true],['incidencias','Datos de avería',false]
        ];
        if (tipo === 'material' && form.querySelector('[name="tipo"]')) definiciones.sort((a,b) => (a[0] === 'estado' ? -1 : b[0] === 'estado' ? 1 : 0));
        const grupos = new Map(); const fragmento = document.createDocumentFragment();
        for (const [clave,titulo,plegable] of definiciones) {
            if (![...contenedores.values()].includes(clave)) continue;
            const s = seccion(clave,titulo,plegable);
            if (clave === 'estado' && tipo !== 'material') s.cuerpo.append(crear('p','form-text asset-field-wide','El estado describe su uso. Revisa también la ubicación física; pasar a Almacén no identifica por sí solo una sede.'));
            grupos.set(clave,s); fragmento.append(s.el);
        }
        const originalesPadres = [...contenedores.keys()].map(el => [el,el.parentNode,el.nextSibling]);
        try {
            for (const [bloque,clave] of contenedores) {
                operaciones.push(bloque); grupos.get(clave).cuerpo.append(bloque);
                bloque.classList.add(panelesMedia.has(bloque) ? 'asset-media-panel' : 'asset-field');
                if (bloque.matches('.ua-form-panel,[data-equipo-ubicaciones],[data-equipo-referencia]') || panelesMedia.has(bloque) || bloque.querySelector('textarea,select[multiple],input[type="file"]') || ['bloqueAveria','bloque-monitores'].includes(bloque.id)) bloque.classList.add('asset-field-wide');
            }
            form.prepend(fragmento);
            const actuales = new Set(campos(form));
            if (actuales.size !== originales.length || originales.some(c => !actuales.has(c))) throw new Error('Formulario incompleto');
        } catch {
            for (const [el,padre,siguiente] of originalesPadres.reverse()) { padre.insertBefore(el,siguiente?.parentNode === padre ? siguiente : null); el.classList.remove('asset-field','asset-media-panel','asset-field-wide'); }
            grupos.forEach(s => s.el.remove()); return [];
        }
        for (const card of antiguos) if (!operaciones.includes(card) && !card.querySelector('input:not([type="hidden"]),select,textarea,button,a[href],img')) card.hidden = true;
        directos.forEach(el => { if (!operaciones.some(op => op.contains(el))) el.hidden = true; });
        const lista = [...grupos.values()];
        if (lista.length) navegacion(lista,form);
        const observados = [...contenedores.keys()].filter(el => el.id.startsWith('bloque'));
        function refrescar() {
            for (const [clave,s] of grupos) {
                const bloques = [...contenedores].filter(([,g]) => g === clave).map(([el]) => el);
                const alguno = bloques.some(el => !el.hidden && getComputedStyle(el).display !== 'none');
                s.el.hidden = !alguno;
                if (s.enlace) s.enlace.hidden = !alguno;
            }
        }
        if (observados.length) { const observer = new MutationObserver(refrescar); observados.forEach(el => observer.observe(el,{ attributes:true,attributeFilter:['style','hidden'] })); }
        refrescar(); return lista;
    }
    const temporizadores = new Map();
    function ocultarSecreto(input,boton) { input.type = 'password'; boton.textContent = 'Mostrar ' + (input.name?.toUpperCase() || input.getAttribute('aria-label') || 'valor'); boton.setAttribute('aria-expanded','false'); clearTimeout(temporizadores.get(input)); }
    function prepararSecretos() {
        const camposSecretos = [...root.querySelectorAll('input[name="pin"],input[name="puk"],input[data-asset-secret]')];
        for (const input of camposSecretos) {
            input.type = 'password'; input.autocomplete = 'off';
            const id = idCampo(input);
            let boton = root.querySelector('[data-secret-target="'+id+'"]');
            if (!boton) { boton = crear('button','btn btn-sm btn-outline-secondary'); boton.type = 'button'; boton.dataset.secretTarget = id; input.after(boton); }
            boton.setAttribute('aria-controls',id); ocultarSecreto(input,boton);
            boton.addEventListener('click',() => {
                if (input.type === 'text') ocultarSecreto(input,boton);
                else { input.type = 'text'; boton.textContent = 'Ocultar ' + (input.name?.toUpperCase() || input.getAttribute('aria-label') || 'valor'); boton.setAttribute('aria-expanded','true'); temporizadores.set(input,setTimeout(() => ocultarSecreto(input,boton),60000)); }
            });
        }
        document.addEventListener('visibilitychange',() => { if (document.hidden) camposSecretos.forEach(input => { const boton = root.querySelector('[data-secret-target="'+input.id+'"]'); if (boton) ocultarSecreto(input,boton); }); });
    }
    async function copiar(texto,boton) {
        const original = boton.textContent;
        try {
            if (navigator.clipboard && window.isSecureContext) await navigator.clipboard.writeText(texto);
            else {
                const area = crear('textarea'); area.value = texto; area.style.position = 'fixed'; area.style.opacity = '0'; document.body.append(area); area.select();
                let copiado; try { copiado = document.execCommand('copy'); } finally { area.remove(); }
                if (!copiado) throw new Error('Copia no disponible');
            }
            boton.textContent = 'Copiado'; setTimeout(() => { boton.textContent = original; },1800); informar('Valor copiado al portapapeles.');
        } catch { informar('No se pudo acceder al portapapeles. Selecciona el valor y cópialo manualmente.'); }
    }
    function botonCopiar(destino,obtener,etiqueta) {
        const b = crear('button','btn btn-outline-secondary asset-copy','Copiar'); b.type = 'button'; b.setAttribute('aria-label','Copiar ' + etiqueta); b.addEventListener('click',() => copiar(obtener(),b)); destino.append(b);
    }
    function prepararCopias(form = null) {
        const nombres = new Set(['etiqueta','numero_alfil','numero_serie','imei','iccid','usuario_asignado','mac','ip','numero','numero_corto','referencia']);
        if (form) {
            for (const el of campos(form)) if (nombres.has(el.name) && el.type !== 'hidden') {
                const destino = el.closest('.asset-field') || el.parentElement;
                botonCopiar(destino,() => el.value,el.labels?.[0]?.textContent?.trim() || el.name);
            }
        } else {
            const etiquetas = /^(codigo alfil|referencia|etiqueta|numero alfil|numero de serie|serie|imei|iccid|usuario asignado|tip asignada|ip|mac|numero|numero corto)/;
            for (const fila of root.querySelectorAll('tr')) {
                if (fila.closest('thead') || fila.children.length !== 2 || fila.children[0].tagName !== 'TH' || !etiquetas.test(normal(fila.children[0].textContent))) continue;
                const celda = fila.children[1];
                const valor = celda.querySelector('.dato-contacto-destacado,.etiqueta-ok,.etiqueta-missing,.sim-numero-destacado,.sim-numero-corto') || celda;
                const texto = valor === celda ? [...celda.childNodes].filter(n => n.nodeType === Node.TEXT_NODE).map(n => n.textContent).join(' ').trim() || celda.textContent.trim() : valor.textContent.trim();
                if (!texto || ['-','—','Sin asignar'].includes(texto)) continue;
                botonCopiar(celda,() => texto,fila.children[0].textContent.trim());
            }
            // En tablas de direcciones, cada IP y MAC dispone de su propia acción.
            for (const tabla of root.querySelectorAll('table')) {
                const columnas = [...tabla.querySelectorAll('thead th')].map(th => normal(th.textContent));
                if (!columnas.includes('ip')) continue;
                for (const fila of tabla.querySelectorAll('tbody tr')) columnas.forEach((titulo,i) => { if (!['ip','mac'].includes(titulo) || !fila.cells[i]) return; const celda = fila.cells[i], valor = celda.textContent.trim(); if (valor && valor !== '-') botonCopiar(celda,() => valor,titulo.toUpperCase()); });
            }
        }
    }
    function organizarVista() {
        const tablas = [...root.querySelectorAll('table')].filter(tabla => !tabla.closest('.card') && tabla.querySelector('tr > th:first-child') && !tabla.querySelector('thead'));
        const filas = tablas.flatMap(tabla => [...tabla.rows].filter(fila => fila.cells.length === 2 && fila.cells[0].tagName === 'TH'));
        const filaPor = busqueda => filas.find(f => normal(f.cells[0].textContent) === busqueda);
        let resumen = root.querySelector('.asset-summary');
        if (resumen) {
            const dl = resumen.querySelector('dl');
            if (dl) for (const [titulo,busqueda] of [['Modelo','modelo'],['Ubicación','ubicacion'],['Ubicación','ubicacion del dispositivo asignado'],['Etiqueta','etiqueta']]) {
                if ([...dl.querySelectorAll('dt')].some(dt => normal(dt.textContent) === normal(titulo))) continue;
                const fila = filaPor(busqueda); if (!fila) continue;
                const bloque = crear('div'), dt = crear('dt','',titulo), dd = crear('dd'); dd.textContent = fila.cells[1].textContent.trim(); bloque.append(dt,dd); dl.append(bloque);
            }
        }
        for (const tabla of tablas) {
            const mapa = new Map();
            const orden = [['identificacion','Identificación',false],['asignacion',tipo === 'material' ? 'Almacén y ubicación' : 'Asignación y ubicación',false],['red','Red · IP y MAC',false],['relaciones','Dispositivos relacionados',false],['estado',tipo === 'material' ? 'Existencias y movimientos' : 'Estado y seguimiento',false],['notas','Notas',false],['adicionales','Compra y datos adicionales',true],['seguridad','Seguridad · PIN y PUK',true]];
            function grupo(etiqueta) {
                if (/^(pin|puk)$/.test(etiqueta)) return 'seguridad';
                if (/usuario|ubicacion|organizacion local|departamento|seccion/.test(etiqueta)) return 'asignacion';
                if (/^(ip|mac|red)/.test(etiqueta)) return 'red';
                if (/sim asignada|dock/.test(etiqueta)) return 'relaciones';
                if (/proveedor|coste|licencia|tarifa/.test(etiqueta)) return 'adicionales';
                if (/observaciones|notas/.test(etiqueta)) return 'notas';
                if (/estado|stock|fecha|creado en/.test(etiqueta)) return 'estado';
                return 'identificacion';
            }
            for (const fila of [...tabla.rows]) {
                if (fila.cells.length !== 2 || fila.cells[0].tagName !== 'TH') continue;
                const clave = grupo(normal(fila.cells[0].textContent));
                if (!mapa.has(clave)) mapa.set(clave,[]); mapa.get(clave).push(fila);
            }
            const contenedor = crear('div','asset-details'); const lista = [];
            for (const [clave,titulo,plegable] of orden) {
                if (!mapa.has(clave)) continue;
                const s = seccion('detalle-'+clave+'-'+(++secuencia),titulo,plegable); s.cuerpo.classList.remove('asset-fields');
                const nueva = crear('table','table asset-detail-table'); const cuerpo = document.createElement('tbody'); mapa.get(clave).forEach(fila => cuerpo.append(fila)); nueva.append(cuerpo); s.cuerpo.append(nueva); contenedor.append(s.el); lista.push(s);
            }
            if (lista.length) { tabla.before(contenedor); tabla.hidden = true; navegacion(lista,contenedor); }
        }
        const resumenes = root.querySelectorAll('.asset-summary dl > div');
        for (const bloque of resumenes) if (normal(bloque.querySelector('dt')?.textContent) === 'usuario asignado') bloque.querySelector('dt').textContent = 'TIP asignada';
    }
    function colorearEstados() {
        for (const fila of root.querySelectorAll('tr')) if (fila.cells.length === 2 && normal(fila.cells[0].textContent) === 'estado') {
            const celda = fila.cells[1], texto = celda.textContent.trim(); celda.replaceChildren(); const badge = crear('span','asset-state',texto); badge.dataset.state = estadoColor(texto); celda.append(badge);
        }
        for (const bloque of root.querySelectorAll('.asset-summary dl > div')) if (normal(bloque.querySelector('dt')?.textContent) === 'estado') {
            const dd = bloque.querySelector('dd'), texto = dd.textContent.trim(); dd.replaceChildren(); const badge = crear('span','asset-state',texto); badge.dataset.state = estadoColor(texto); dd.append(badge);
        }
        for (const radio of root.querySelectorAll('input[type="radio"][name="estado"]')) radio.closest('.form-check')?.classList.add('asset-state-choice');
    }
    function prepararFormulario(form) {
        organizarFormulario(form);
        for (const el of campos(form).filter(c => c.type !== 'hidden')) {
            idCampo(el);
            let label = el.labels?.[0];
            if (!label) {
                const bloque = el.closest('.asset-field') || el.parentElement; label = bloque.querySelector('label'); if (label && !label.htmlFor) label.htmlFor = el.id;
            }
            if (el.required && label && !label.querySelector('.asset-create-required,.asset-required') && !label.textContent.includes('*')) { const marca = crear('span','asset-required','*'); marca.setAttribute('aria-hidden','true'); label.append(marca); }
        }
        const summary = crear('div','asset-error-summary'); summary.setAttribute('role','alert'); summary.tabIndex = -1; summary.hidden = true; form.before(summary);
        const errores = new Map();
        function mensajeError(el,texto) {
            const id = idCampo(el); el.classList.add('is-invalid'); el.setAttribute('aria-invalid','true');
            let feedback = document.getElementById(id+'-ui-error');
            if (!feedback) { feedback = crear('div','asset-feedback'); feedback.id = id+'-ui-error'; el.after(feedback); }
            feedback.textContent = texto; feedback.hidden = false;
            const anteriores = (el.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean); if (!anteriores.includes(feedback.id)) anteriores.push(feedback.id); el.setAttribute('aria-describedby',anteriores.join(' '));
            errores.set(id,{ el,texto });
        }
        function dibujarErrores() {
            summary.replaceChildren(); summary.hidden = !errores.size;
            if (!errores.size) return;
            summary.append(crear('p','fw-semibold mb-1','Revisa estos datos antes de guardar:')); const lista = crear('ul','mb-0');
            for (const [id,error] of errores) { const li = crear('li'); if (error.el) { const a = crear('a','',error.texto); a.href = '#'+id; a.addEventListener('click',evento => { evento.preventDefault();mostrarContenido(error.el); });li.append(a); } else li.textContent = error.texto; lista.append(li); } summary.append(lista);
        }
        let erroresServidor = {}; try { erroresServidor = JSON.parse(root.dataset.assetErrors || '{}'); } catch {}
        const aliases = [['numero_alfil',/alfil/],['imei',/imei/],['iccid',/iccid/],['numero_serie',/serie/],['seccion_id',/seccion/],['seccion',/seccion/],['tipo',/tipo/],['marca',/marca/],['modelo',/modelo/],['departamento',/departamento/],['ubicacion',/ubicacion/],['numero',/numero/]];
        for (const [campo,texto] of Object.entries(erroresServidor)) {
            const el = controlNombre(form,campo) || (/^\d+$/.test(campo) ? aliases.map(([nombre,patron]) => patron.test(normal(texto)) ? controlNombre(form,nombre) : null).find(Boolean) : null);
            if (el) mensajeError(el,texto); else errores.set('general-'+campo,{ texto });
        }
        if (errores.size) {
            for (const alert of root.querySelectorAll('.alert-danger')) if (alert !== summary && !alert.closest('.modal')) alert.hidden = true;
            dibujarErrores(); for (const error of errores.values()) if (error.el) { for (let p = error.el.parentElement; p && p !== form; p = p.parentElement) if (p.tagName === 'DETAILS') p.open = true; }
        }
        form.addEventListener('invalid',evento => { const el = evento.target; mensajeError(el,el.validationMessage || 'Revisa este campo.'); dibujarErrores(); for (let p = el.parentElement; p && p !== form; p = p.parentElement) if (p.tagName === 'DETAILS') p.open = true; },true);
        form.addEventListener('input',evento => { const el = evento.target; if (errores.has(el.id) && el.validity?.valid) { errores.delete(el.id); el.classList.remove('is-invalid'); el.removeAttribute('aria-invalid'); const feedback = document.getElementById(el.id+'-ui-error'); if (feedback) feedback.hidden = true; dibujarErrores(); } });
        prepararCopias(form);
        // Reutiliza los controles reales para conservar confirmaciones y comportamiento original.
        const acciones = crear('div','asset-actions'); acciones.setAttribute('aria-label','Acciones de guardado');
        const estado = crear('span','asset-save-state','Sin cambios pendientes'); estado.setAttribute('role','status'); estado.setAttribute('aria-live','polite'); acciones.append(estado);
        const submit = form.querySelector('button[type="submit"],input[type="submit"]');
        let cancelar = [...form.querySelectorAll('a')].find(a => normal(a.textContent) === 'cancelar');
        if (!cancelar) { cancelar = crear('a','btn btn-outline-secondary','Cancelar'); cancelar.href = tipo === 'equipo' ? 'index.php' : tipo === 'telefono' ? 'telefonos.php' : 'sims.php'; }
        const antiguos = [submit?.closest('.asset-create-actions,.form-actions-fixed'),cancelar.parentElement].filter(Boolean);
        if (submit) { submit.classList.remove('btn-success');submit.classList.add('btn-primary','asset-submit');acciones.append(cancelar,submit);form.append(acciones); }
        for (const bloque of antiguos) if (bloque !== form && bloque !== acciones && !bloque.querySelector('input,select,textarea,button,a')) bloque.hidden = true;
        document.body.classList.add('asset-ui-form');
        function situarBarra() { const main = document.querySelector('.app-main');acciones.style.setProperty('--asset-left',Math.max(0,main?.getBoundingClientRect().left || 0)+'px'); }
        situarBarra(); window.addEventListener('resize',situarBarra);document.body.addEventListener('transitionend',situarBarra);
        if (window.ResizeObserver) new ResizeObserver(situarBarra).observe(document.querySelector('.app-main') || root);
        function snapshot() {
            const datos = new Map();
            for (const [clave,valor] of new FormData(form)) {
                if (/csrf|confirmar_movimiento/i.test(clave)) continue;
                if (!datos.has(clave)) datos.set(clave,[]);
                datos.get(clave).push(valor instanceof File ? (valor.name ? [valor.name,valor.size,valor.lastModified].join(':') : '') : valor);
            }
            return JSON.stringify([...datos].sort(([a],[b]) => a.localeCompare(b)));
        }
        let inicial = snapshot(), enviando = false, tocado = false;
        const inicialCampos = new Map(campos(form).map(el => [el,el.type === 'checkbox' || el.type === 'radio' ? el.checked : el.value]));
        function estaSucio() { return snapshot() !== inicial; }
        function actualizar() {
            const sucio = estaSucio(); estado.textContent = sucio ? 'Cambios sin guardar' : 'Sin cambios pendientes'; estado.classList.toggle('is-dirty',sucio);
            const bloques = new Map();
            for (const [el,valor] of inicialCampos) { const bloque = el.closest('.asset-field'); if (!bloque) continue; const cambio = (el.type === 'checkbox' || el.type === 'radio' ? el.checked : el.value) !== valor; bloques.set(bloque,(bloques.get(bloque) || false) || cambio); }
            for (const [bloque,cambio] of bloques) bloque.classList.toggle('asset-changed',cambio);
        }
        form.addEventListener('input',actualizar);form.addEventListener('change',actualizar);
        form.addEventListener('submit',evento => { queueMicrotask(() => { if (!evento.defaultPrevented) { enviando = true;estado.textContent = 'Guardando…'; } }); });
        const enviarOriginal = form.submit;
        if (typeof enviarOriginal === 'function') form.submit = function () { enviando = true;estado.textContent = 'Guardando…';return enviarOriginal.call(form); };
        window.addEventListener('beforeunload',evento => { if (tocado && !enviando && estaSucio()) { evento.preventDefault();evento.returnValue = ''; } });
        // Los cambios silenciosos iniciales de desplegables no deben marcar el formulario.
        form.addEventListener('input',() => { tocado = true; },{ once:true });form.addEventListener('change',() => { tocado = true; },{ once:true });
        window.addEventListener('load',() => { if (!tocado) { inicial = snapshot();actualizar(); } });
        root.dataset.assetControlsPreserved = 'true';
    }
    function iniciar() {
        try {
            if (modo === 'view') { organizarVista();prepararCopias(); }
            else { const form = root.querySelector('form[method="post"]'); if (form) prepararFormulario(form); }
            prepararSecretos();colorearEstados();root.classList.add('asset-ui-ready');
        } catch (error) { console.error('No se pudo completar la mejora visual de la ficha.',error); }
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded',iniciar); else iniciar();
})();
