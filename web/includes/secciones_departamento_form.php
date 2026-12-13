<?php
$datosSecciones = json_encode($relacionesSecciones, JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
?>
<script>
(() => {
    const relaciones = <?= $datosSecciones ?>;
    const campo = document.querySelector('select[data-secciones-departamento]');
    if (!campo) return;

    const sede = campo.form.elements.namedItem('ubicacion');
    const departamento = campo.form.elements.namedItem('departamento');
    const normalizar = valor => valor.trim().toUpperCase();
    const opcionesDepartamento = Array.from(departamento.options);
    const primera = campo.options[0];
    const opciones = Array.from(campo.options).slice(1).map(opcion => ({
        opcion,
        texto: opcion.textContent.trim(),
        clave: normalizar(opcion.textContent)
    }));
    const inicial = {
        sede: normalizar(sede.value),
        departamento: normalizar(departamento.value),
        seccion: campo.value
    };
    const obligatoria = campo.required;
    const obtener = (objeto, clave) => Object.hasOwn(objeto, clave) ? objeto[clave] : undefined;

    function actualizar() {
        const ubicacion = normalizar(sede.value);
        const seleccionDepartamento = departamento.value;
        const excluidosDep = obtener(relaciones.departamentos_excluidos ?? {}, ubicacion) ?? {};
        departamento.replaceChildren(...opcionesDepartamento.filter(opcion => !obtener(excluidosDep, normalizar(opcion.value))));
        departamento.value = Array.from(departamento.options).some(opcion => opcion.value === seleccionDepartamento) ? seleccionDepartamento : '';
        const dep = normalizar(departamento.value);
        const deSede = obtener(relaciones.sap, ubicacion) ?? {};
        const locales = obtener(relaciones.locales, dep) ?? obtener(relaciones.registradas, dep) ?? {};
        const disponibles = Object.assign(Object.create(null), locales, obtener(obtener(relaciones.ramas ?? {}, ubicacion) ?? {}, dep), obtener(deSede, dep));
        const excluidas = obtener(obtener(relaciones.excluidas ?? {}, ubicacion) ?? {}, dep) ?? {};
        for (const clave of Object.keys(excluidas)) delete disponibles[clave];
        const conservaInicial = ubicacion === inicial.sede && dep === inicial.departamento;
        const seleccion = campo.value || (conservaInicial ? inicial.seccion : '');

        campo.replaceChildren(primera);
        for (const {opcion, texto, clave} of opciones) {
            const sap = obtener(disponibles, clave);
            if (sap || (conservaInicial && opcion.value === inicial.seccion)) {
                opcion.textContent = typeof sap === 'string' ? sap : texto;
                campo.append(opcion);
            }
        }

        campo.value = Array.from(campo.options).some(opcion => opcion.value === seleccion) ? seleccion : '';
        campo.required = obligatoria && campo.options.length > 1;
        campo.disabled = campo.options.length === 1;
        primera.textContent = dep === '' ? 'Selecciona primero un departamento'
            : campo.disabled ? 'Sin secciones asociadas'
            : 'Selecciona sección';
    }

    sede.addEventListener('change', actualizar);
    departamento.addEventListener('change', actualizar);
    actualizar();
})();
</script>
