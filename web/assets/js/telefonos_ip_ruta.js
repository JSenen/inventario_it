(() => {
    const campo = document.getElementById('tip-fisica');
    const ruta = document.getElementById('tip-ruta');
    if (!campo || !ruta) return;

    function mostrarRuta() {
        const opcion = campo.selectedOptions[0];
        ruta.hidden = !opcion || !opcion.value || opcion.value === 'sin';
        ruta.textContent = ruta.hidden ? '' : opcion.textContent;
    }

    campo.addEventListener('change', mostrarRuta);
    campo.form?.addEventListener('reset', () => setTimeout(mostrarRuta, 0));
    window.addEventListener('pageshow', mostrarRuta);
    mostrarRuta();
})();
