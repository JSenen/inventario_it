const { chromium } = require('playwright-core');
const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const path = require('node:path');
const web = path.resolve(__dirname, '..');
// Renderiza la plantilla real con datos ficticios. Omite autenticación, configuración y
// cabecera/pie: no abre sesiones ni conexiones a la base de datos de la aplicación.
function render(rol) {
    const php = String.raw`
    $_SESSION=['rol'=>$argv[2]];
    $pdo = new class {
        function query($sql) {
            $rows = str_contains($sql, 'FROM redes')
                ? [['id'=>1,'nombre'=>'Oficina','direccion_red'=>'10.0.0.0','mascara'=>'29'],['id'=>2,'nombre'=>'Taller','direccion_red'=>'192.168.1.0','mascara'=>'30']]
                : [
                    ['id'=>11,'red_id'=>1,'ip'=>'10.0.0.2','mac'=>'AA:BB:CC:DD:EE:FF','estado'=>'USADA','equipo_id'=>7,'equipo_hostname'=>'PC-PRUEBA','equipo_usuario'=>'TIP-FICTICIA','equipo_tipo'=>'PC','equipo_departamento'=>'Oficina'],
                    ['id'=>12,'red_id'=>1,'ip'=>'10.0.0.3','mac'=>null,'estado'=>'RESERVADA','equipo_id'=>null,'equipo_hostname'=>null,'equipo_usuario'=>null,'equipo_tipo'=>null,'equipo_departamento'=>null],
                    ['id'=>13,'red_id'=>2,'ip'=>'192.168.1.1','mac'=>'11:22:33:44:55:66','estado'=>'USADA','equipo_id'=>8,'equipo_hostname'=>'PC-TALLER','equipo_usuario'=>'TIP-OTRA','equipo_tipo'=>'PC','equipo_departamento'=>'Taller']
                  ];
            return new class($rows) {
                function __construct(private array $rows) {}
                function fetchAll($mode) { return $this->rows; }
                function fetch($mode) { return array_shift($this->rows) ?? false; }
            };
        }
    };
    $codigo=file_get_contents($argv[1]);
    foreach(['auth.php','config.php','includes/header.php','includes/footer.php'] as $archivo) {
        $codigo=str_replace("require_once __DIR__ . '/".$archivo."';", '', $codigo);
    }
    eval('?>'.$codigo);
    `;
    const body = execFileSync(process.env.PHP_EXECUTABLE || 'php', ['-r', php, path.join(web, 'redes.php'), rol], {encoding: 'utf8'});
    return `<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="inventario-user" content="FICTICIO"><meta name="inventario-csrf" content="TOKEN-FICTICIO"><link rel="stylesheet" href="vendor/bootstrap/css/bootstrap.min.css"><script src="vendor/bootstrap/js/bootstrap.bundle.min.js"></script><script src="assets/js/seguridad.js"></script></head><body>${body}<script src="assets/js/app_popups.js"></script></body></html>`;
}
(async () => {
    const browser = await chromium.launch({executablePath: process.env.BROWSER_EXECUTABLE || undefined, headless: true, args: ['--no-first-run','--disable-extensions']});
    try {
        const page = await browser.newPage({viewport: {width: 1366, height: 900}});
        const errors = [], posts = [];
        page.on('pageerror', e => errors.push(e.message));
        let rol = 'admin', respuesta = 'OK', codigo = 200;
        await page.route('http://inventario.test/**', async route => {
            const url = new URL(route.request().url());
            const file = url.pathname.slice(1);
            if (file === 'redes.php') return route.fulfill({contentType: 'text/html', body: render(rol)});
            if (file === 'get_ips_libres.php') return route.fulfill({json: Array.from({length: 150}, (_, i) => '10.0.1.' + (i + 1))});
            if (file === 'ip_reservar.php' || file === 'ip_liberar.php') {
                posts.push({file, body: Object.fromEntries(new URLSearchParams(route.request().postData())), csrf: route.request().headers()['x-inventario-csrf']});
                return route.fulfill({status: codigo, contentType: 'text/plain', body: respuesta});
            }
            if (file.startsWith('assets/') || file.startsWith('vendor/')) return route.fulfill({path: path.join(web, file)});
            return route.fulfill({status: 404, body: ''});
        });
        await page.goto('http://inventario.test/redes.php');
        await page.waitForFunction(() => document.getElementById('redes-resultados').textContent.includes('2 redes'));
        await page.locator('#buscarIp').fill('TIP-FICTICIA');
        await page.waitForSelector('#collapse-1.show');
        assert.equal(await page.locator('.red-panel:visible').count(), 1);
        assert.equal(await page.locator('.ip-registro:visible').count(), 1);
        assert.equal(await page.getByRole('link', {name: 'PC-PRUEBA', exact: true}).getAttribute('href'), 'equipo_ver.php?id=7');
        assert.equal(await page.getByRole('link', {name: 'Cambiar IP', exact: true}).first().getAttribute('href'), 'equipo_editar.php?id=7#activo-red');
        await page.reload();
        assert.equal(await page.locator('#buscarIp').inputValue(), 'TIP-FICTICIA');
        await page.getByRole('button', {name: 'Limpiar filtros'}).click();
        await page.selectOption('#filtroEstadoIp', 'RESERVADA');
        assert.equal(await page.locator('.ip-registro:visible').count(), 1);
        assert.match(await page.locator('.ip-registro:visible').textContent(), /10\.0\.0\.3/);
        await page.getByRole('button', {name: 'Limpiar filtros'}).click();
        await page.selectOption('#filtroRed', '2');
        assert.equal(await page.locator('.red-panel:visible').count(), 1);
        await page.locator('#buscarIp').fill('NO-EXISTE');
        assert(await page.locator('#redes-sin-resultados').isVisible());
        await page.getByRole('button', {name: 'Limpiar filtros'}).click();
        await page.selectOption('#filtroRed', '1');
        await page.waitForSelector('#collapse-1.show');
        const liberar = page.getByRole('button', {name: 'Liberar IP', exact: true}).first();
        await liberar.click();
        await page.waitForSelector('#appPopupModal.show');
        assert.match(await page.locator('#appPopupModalMessage').textContent(), /PC-PRUEBA/);
        await page.locator('#appPopupModal [data-role="cancel"]').click();
        await page.waitForFunction(() => !document.querySelector('.liberar-ip').disabled);
        assert.equal(posts.length, 0);
        codigo = 409; respuesta = 'La asignación ha cambiado. Revisa la ficha.';
        await liberar.click();
        await page.waitForSelector('#appPopupModal.show');
        await page.locator('#appPopupModal [data-role="ok"]').click();
        await page.waitForFunction(() => !document.getElementById('redes-aviso').hidden);
        assert.match(await page.locator('#redes-aviso').textContent(), /La asignación ha cambiado/);
        assert.equal(posts[0].csrf, 'TOKEN-FICTICIO');
        assert.equal(posts[0].body.id_ip, '11');
        assert(await liberar.isEnabled());
        await page.getByRole('button', {name: 'Ver IPs libres', exact: true}).first().click();
        await page.waitForSelector('#modalIpsLibres.show');
        await page.waitForFunction(() => document.querySelectorAll('#tablaIpsLibres tbody tr').length === 100);
        await page.getByRole('button', {name: 'Mostrar más'}).click();
        assert.equal(await page.locator('#tablaIpsLibres tbody tr').count(), 150);
        await page.locator('#buscadorIpLibre').fill('10.0.1.150');
        assert.equal(await page.locator('#tablaIpsLibres tbody tr').count(), 1);
        await page.getByRole('button', {name: 'Reservar 10.0.1.150', exact: true}).click();
        await page.waitForSelector('#appPopupModal.show');
        assert.equal(await page.locator('.modal.show').count(), 1);
        await page.locator('#appPopupModal [data-role="cancel"]').click();
        await page.waitForSelector('#modalIpsLibres.show');
        assert.equal(posts.length, 1);
        codigo = 200; respuesta = 'OK';
        await page.getByRole('button', {name: 'Reservar 10.0.1.150', exact: true}).click();
        await page.waitForSelector('#appPopupModal.show');
        await Promise.all([page.waitForNavigation(), page.locator('#appPopupModal [data-role="ok"]').click()]);
        await page.waitForFunction(() => !document.getElementById('redes-aviso').hidden);
        assert.match(await page.locator('#redes-aviso').textContent(), /10\.0\.1\.150 reservada correctamente/);
        assert.equal(await page.locator('#filtroRed').inputValue(), '1');
        assert.deepEqual(posts[1].body, {red_id: '1', ip: '10.0.1.150'});
        for (const width of [1366, 390]) {
            await page.setViewportSize({width, height: 900});
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth + 2), false);
        }
        rol = 'consulta';
        await page.goto('http://inventario.test/redes.php?red=1');
        assert.equal(await page.locator('.reservar-ip, .liberar-ip, a[href^="equipo_editar.php"]').count(), 0);
        await page.getByRole('button', {name: 'Ver IPs libres', exact: true}).first().click();
        await page.waitForFunction(() => document.querySelectorAll('#tablaIpsLibres tbody tr').length === 100);
        assert.equal(await page.locator('#tablaIpsLibres button').count(), 0);
        assert.deepEqual(errors, []);
        console.log('OK redes: filtros, enlaces, contexto, confirmaciones, cancelación, errores, POST/CSRF, reservas, consulta y móvil con datos ficticios.');
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
