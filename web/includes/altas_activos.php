<?php

/** Estado de un alta cuando el formulario no envía una elección. */
function altaEstadoInicial(array $entrada): string
{
    $estado = $entrada['estado'] ?? '';
    if (!is_string($estado)) {
        throw new InvalidArgumentException('Selecciona un estado válido.');
    }
    return trim($estado) === '' ? 'Almacén' : trim($estado);
}

function altaRequiereUsuario(string $estado): bool
{
    return in_array($estado, ['Activo', 'Prestado'], true);
}
