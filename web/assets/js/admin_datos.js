(() => {
    'use strict';

    const exportButton = document.getElementById('datos-export-sql');
    if (exportButton) {
        exportButton.addEventListener('click', () => {
            const rows = document.querySelectorAll('#datos-resultados tr');
            const csv = Array.from(rows, row => Array.from(row.cells, cell => {
                let value = cell.textContent;
                if (/^[\s\x00-\x1f]*[=+\-@]|^[\t\r\n]/.test(value)) value = "'" + value;
                return '"' + value.replaceAll('"', '""') + '"';
            }).join(';')).join('\r\n');
            const url = URL.createObjectURL(new Blob(['\uFEFF', csv], { type: 'text/csv;charset=utf-8' }));
            const link = document.createElement('a');
            link.href = url;
            link.download = 'consulta-inventario.csv';
            link.click();
            setTimeout(() => URL.revokeObjectURL(url), 1000);
        });
    }

    const form = document.getElementById('datos-editar');
    if (!form) return;

    const table = document.getElementById('datos-tabla');
    const status = document.getElementById('datos-estado');
    const columnSelect = document.getElementById('datos-columna');
    const valueInput = document.getElementById('datos-valor');
    const nullInput = document.getElementById('datos-null');
    const allInput = document.getElementById('datos-todos');
    const fields = new Set(Array.from(columnSelect.options, option => option.value));
    const visible = new Map(Array.from(table.tBodies[0].rows, row => [
        row.dataset.id,
        new Map(Array.from(row.querySelectorAll('[data-campo]'), input => [
            input.dataset.campo,
            { input, original: input.dataset.null === '1' ? null : input.value },
        ])),
    ]));
    const changes = new Map();

    function setCell(id, column, value) {
        const cell = visible.get(id)?.get(column);
        const row = changes.get(id) || new Map();
        if (cell && value === cell.original) row.delete(column);
        else row.set(column, value);
        if (row.size) changes.set(id, row);
        else changes.delete(id);

        if (cell) {
            if (cell.input.value !== (value ?? '')) cell.input.value = value ?? '';
            cell.input.placeholder = value === null ? 'NULL' : '';
            cell.input.classList.toggle('border-primary', row.has(column));
        }
    }

    function show(message) {
        status.textContent = message || (changes.size
            ? changes.size + ' filas con cambios pendientes de revisión.'
            : 'También puedes editar cada celda marcada en la tabla.');
    }

    const pending = JSON.parse(document.getElementById('datos-pendientes').textContent);
    Object.entries(pending).forEach(([id, row]) => {
        if (!/^[1-9]\d{0,14}$/.test(id) || !row || Array.isArray(row) || typeof row !== 'object') return;
        Object.entries(row).forEach(([column, value]) => {
            if (fields.has(column) && (value === null || typeof value === 'string')) setCell(id, column, value);
        });
    });
    if (changes.size) show();

    function readTsv(text) {
        const rows = [];
        let row = [];
        let field = '';
        let quoted = false;
        let closed = false;
        for (let i = 0; i < text.length; i++) {
            const char = text[i];
            if (quoted) {
                if (char === '"' && text[i + 1] === '"') {
                    field += '"';
                    i++;
                } else if (char === '"') {
                    quoted = false;
                    closed = true;
                } else {
                    field += char;
                }
            } else if (char === '\t' || char === '\r' || char === '\n') {
                row.push(field);
                field = '';
                closed = false;
                if (char !== '\t') {
                    if (char === '\r' && text[i + 1] === '\n') i++;
                    rows.push(row);
                    row = [];
                }
            } else if (char === '"' && field === '' && !closed) {
                quoted = true;
            } else {
                if (closed) throw new Error('El rango contiene una celda entrecomillada mal formada.');
                field += char;
            }
        }
        if (quoted) throw new Error('Hay una celda entrecomillada sin cerrar.');
        if (row.length || field || closed) rows.push([...row, field]);
        return rows.filter(values => values.length > 1 || values[0] !== '');
    }

    table.addEventListener('input', event => {
        if (!event.target.matches('[data-campo]')) return;
        const input = event.target;
        setCell(input.closest('tr').dataset.id, input.dataset.campo, input.value);
        show();
    });

    allInput.addEventListener('change', () => {
        allInput.indeterminate = false;
        table.querySelectorAll('.datos-seleccion').forEach(input => { input.checked = allInput.checked; });
    });
    table.addEventListener('change', event => {
        if (!event.target.matches('.datos-seleccion')) return;
        const selection = table.querySelectorAll('.datos-seleccion:checked').length;
        allInput.checked = selection === visible.size;
        allInput.indeterminate = selection > 0 && selection < visible.size;
    });
    nullInput.addEventListener('change', () => { valueInput.disabled = nullInput.checked; });

    document.getElementById('datos-aplicar').addEventListener('click', () => {
        const selection = table.querySelectorAll('.datos-seleccion:checked');
        if (!selection.length) {
            show('Selecciona al menos una fila.');
            return;
        }
        selection.forEach(input => setCell(
            input.closest('tr').dataset.id,
            columnSelect.value,
            nullInput.checked ? null : valueInput.value
        ));
        show();
    });

    document.getElementById('datos-importar').addEventListener('click', () => {
        const text = document.getElementById('datos-pegar').value;
        try {
            if (text.length > 400000) throw new Error('El rango pegado es demasiado grande.');
            const [header, ...rows] = readTsv(text);
            if (!header || !rows.length || rows.length > 200) throw new Error('Pega una cabecera y entre 1 y 200 filas.');
            const columns = header.map(name => name.trim());
            const idPosition = columns.indexOf('id');
            if (idPosition < 0 || columns.length < 2 || new Set(columns).size !== columns.length
                || columns.some(name => name !== 'id' && !fields.has(name))) {
                throw new Error('La cabecera debe incluir id y columnas editables sin repetir.');
            }
            const ids = new Set();
            for (const row of rows) {
                const id = row[idPosition]?.trim();
                if (row.length !== columns.length || !/^[1-9]\d{0,14}$/.test(id || '') || ids.has(id)) {
                    throw new Error('Comprueba los ID, las filas repetidas y el número de celdas por fila.');
                }
                ids.add(id);
            }
            rows.forEach(row => columns.forEach((column, i) => {
                if (i !== idPosition) setCell(row[idPosition].trim(), column, row[i]);
            }));
            show();
        } catch (error) {
            show(error.message);
        }
    });

    let submitting = false;
    window.addEventListener('beforeunload', event => {
        if (changes.size && !submitting) {
            event.preventDefault();
            event.returnValue = '';
        }
    });
    form.addEventListener('submit', event => {
        const payload = JSON.stringify(Object.fromEntries(Array.from(changes, ([id, row]) => [id, Object.fromEntries(row)])));
        const cellCount = Array.from(changes.values()).reduce((sum, row) => sum + row.size, 0);
        if (!changes.size || changes.size > 200 || cellCount > 2000 || new Blob([payload]).size > 400000) {
            event.preventDefault();
            show('Prepara entre 1 y 200 filas y un máximo de 2000 celdas por lote.');
            return;
        }
        document.getElementById('datos-cambios').value = payload;
        submitting = true;
    });
})();
