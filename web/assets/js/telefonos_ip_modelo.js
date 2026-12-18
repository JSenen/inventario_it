(() => {
    'use strict';
    const selector = document.getElementById('tip-modelo');
    const imagen = document.getElementById('tip-modelo-imagen');
    const vacio = document.getElementById('tip-modelo-sin-imagen');
    if (!selector || !imagen || !vacio) return;
    function actualizar() {
        const opcion = selector.selectedOptions[0];
        const ruta = opcion?.dataset.imagen || '';
        imagen.hidden = !ruta;
        vacio.hidden = !!ruta;
        if (ruta) { imagen.src = ruta; imagen.alt = opcion.textContent.trim(); }
        else { imagen.removeAttribute('src'); imagen.alt = ''; }
    }
    selector.addEventListener('change', actualizar);
    actualizar();
})();
