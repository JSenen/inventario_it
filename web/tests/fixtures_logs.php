<?php
if (PHP_SAPI!=='cli') { http_response_code(404);exit; }
function prepararLogsTemporales(PDO $pdo): void
{
    $pdo->exec("CREATE TEMPORARY TABLE IF NOT EXISTS actividad_logs (
        id INT AUTO_INCREMENT PRIMARY KEY, usuario_tip VARCHAR(20), accion VARCHAR(255), modulo VARCHAR(80), nivel VARCHAR(20), detalles TEXT,
        ip VARCHAR(45), ruta VARCHAR(255), metodo VARCHAR(10), user_agent VARCHAR(255), creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        usuario_id INT, entidad VARCHAR(60), entidad_id VARCHAR(100), cambios LONGTEXT, solicitud_id CHAR(32), visibilidad VARCHAR(12) DEFAULT 'operacion'
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TEMPORARY TABLE IF NOT EXISTS directorio_tip_auditoria (
        id BIGINT AUTO_INCREMENT PRIMARY KEY, usuario_id INT, accion VARCHAR(20), tip VARCHAR(20), creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        ip VARCHAR(45), ruta VARCHAR(255), metodo VARCHAR(10), solicitud_id CHAR(32)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}
