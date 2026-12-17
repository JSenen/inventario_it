const { chromium } = require('playwright-core');
const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const path = require('node:path');
const web = path.resolve(__dirname, '..');
(async () => {
    const browser = await chromium.launch({executablePath: process.env.BROWSER_EXECUTABLE || undefined, headless: true, args: ['--no-first-run','--disable-extensions']});
    try {
        const page = await browser.newPage({viewport: {width: 1366, height: 900}});
        const errors = [], posts = [];
        let rol = 'admin';
        page.on('pageerror', e => errors.push(e.message));
        await page.route('http://inventario.test/**', route => {
            const req = route.request(), url = new URL(req.url()), file = url.pathname.slice(1);
            if (req.method() === 'POST') { posts.push(Object.fromEntries(new URLSearchParams(req.postData()))); return route.fulfill({status: 200, body: 'OK FICTICIO'}); }
            if (file.startsWith('assets/') || file.startsWith('vendor/')) return route.fulfill({path: path.join(web,file)});
            if (['averias_list.php','averia_ver.php','averia_cerrar.php','averia_nueva.php','averia_parte.php'].includes(file)) {
                const html = execFileSync(process.env.PHP_EXECUTABLE || 'php',[path.join(web,'tests/fixtures_averias.php'),url.pathname+url.search,rol],{encoding:'utf8'});
                return route.fulfill({contentType:'text/html',body:html});
            }
            return route.fulfill({status:404,body:''});
        });
        await page.goto('http://inventario.test/averias_list.php?equipo_id=42&estado=TODAS&busqueda=GATI-7');
        assert.equal(await page.locator('#estado').inputValue(),'TODAS');
        assert.equal(await page.locator('#busqueda').inputValue(),'GATI-7');
        await page.selectOption('#estado','CERRADA');
        await Promise.all([page.waitForNavigation(),page.getByRole('button',{name:'Aplicar filtros'}).click()]);
        assert.equal(new URL(page.url()).searchParams.get('equipo_id'),'42');
        assert.equal(new URL(page.url()).searchParams.get('busqueda'),'GATI-7');
        assert.match(await page.locator('.av-resumen').textContent(),/Fallo <b>ficticio<\/b>/);
        assert.equal(await page.locator('.av-resumen b').count(),0);
        if (process.env.AVERIAS_SCREENSHOT) await page.screenshot({path:process.env.AVERIAS_SCREENSHOT,fullPage:true});
        await page.getByRole('link',{name:'Seguimiento',exact:true}).click();
        assert.equal(await page.locator('input[name="version"]').inputValue(),'3');
        assert(await page.getByText('Se comprueba la alimentación. <script>window.falloXss=true</script>',{exact:true}).isVisible());
        assert.equal(await page.evaluate(()=>window.falloXss),undefined);
        assert.equal(await page.getByRole('link',{name:'Volver a averías'}).getAttribute('href'),'averias_list.php?equipo_id=42&estado=TODAS');
        await page.locator('#actuacion').fill('Revisión ficticia.');
        await Promise.all([page.waitForNavigation(),page.getByRole('button',{name:'Guardar seguimiento'}).click()]);
        assert.equal(posts[0]._csrf,'TOKEN-FICTICIO');
        assert.equal(posts[0].version,'3');
        assert.equal(posts[0].actuacion,'Revisión ficticia.');
        await page.goto('http://inventario.test/averia_cerrar.php?id=7');
        assert.equal(await page.locator('#estado_final').inputValue(),'');
        await page.getByRole('button',{name:'Guardar solución y cerrar'}).click();
        assert.equal(posts.length,1);
        assert.equal(await page.locator('#solucion_aplicada').evaluate(e=>e.validity.valueMissing),true);
        await page.locator('#solucion_aplicada').fill('Fuente sustituida.');
        await page.selectOption('#estado_final','Almacén');
        await page.getByRole('button',{name:'Guardar solución y cerrar'}).click();
        await page.waitForSelector('#appPopupModal.show');
        // Espera al final de la apertura antes de probar la cancelación del diálogo común.
        await page.locator('#appPopupModal').evaluate(el=>Promise.all(el.getAnimations({subtree:true}).map(a=>a.finished.catch(()=>{}))));
        await page.locator('#appPopupModal [data-role="cancel"]').click();
        await page.waitForSelector('#appPopupModal',{state:'hidden'});
        assert.equal(posts.length,1);
        await page.getByRole('button',{name:'Guardar solución y cerrar'}).click();
        await page.waitForSelector('#appPopupModal.show');
        await Promise.all([page.waitForNavigation(),page.locator('#appPopupModal [data-role="ok"]').click()]);
        assert.equal(posts[1].id_averia,'7'); assert.equal(posts[1].estado_final,'Almacén');
        assert.equal(posts[1]._csrf,'TOKEN-FICTICIO');
        assert.equal(posts[1].equipo_id,undefined);
        await page.goto('http://inventario.test/averia_nueva.php?equipo_id=42');
        assert(await page.getByText('Al abrir la avería pasará a',{exact:false}).isVisible());
        await page.locator('#tipo_averia').fill('No arranca.');
        await page.getByRole('button',{name:'Abrir avería',exact:true}).click();
        await page.waitForSelector('#appPopupModal.show');
        await Promise.all([page.waitForNavigation(),page.locator('#appPopupModal [data-role="ok"]').click()]);
        assert.equal(posts[2].equipo_id,'42'); assert.equal(posts[2]._csrf,'TOKEN-FICTICIO');
        await page.goto('http://inventario.test/averia_parte.php?id=7&fixture_estado=CERRADA');
        assert.match(await page.title(),/GATI-7/);
        assert(await page.getByText('Sustituida la fuente de alimentación.',{exact:true}).isVisible());
        assert.equal(await page.getByRole('link',{name:'Ver equipo',exact:true}).getAttribute('href'),'equipo_ver.php?id=42');
        assert.equal(await page.evaluate(()=>window.falloXss),undefined);
        for (const file of ['averias_list.php','averia_ver.php?id=7','averia_cerrar.php?id=7','averia_nueva.php?equipo_id=42']) {
            for (const width of [1366,390]) {
                await page.setViewportSize({width,height:900}); await page.goto('http://inventario.test/'+file);
                assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+2),false,'Desbordamiento en '+file+' / '+width);
            }
        }
        rol='usuario'; await page.goto('http://inventario.test/averia_ver.php?id=7');
        assert.equal(await page.locator('form[method="post"]').count(),0);
        assert.equal(await page.getByRole('link',{name:'Resolver y cerrar'}).count(),0);
        assert(await page.getByText('TIP-FICTICIA',{exact:true}).first().isVisible());
        await page.goto('http://inventario.test/averias_list.php');
        assert.equal(await page.getByRole('link',{name:'Abrir avería',exact:true}).count(),0);
        assert.deepEqual(errors,[]);
        console.log('OK navegador averías: panel, contexto, ficha, actuaciones, cierre confirmado, estado explícito, POST/CSRF, alta, parte, consulta y móvil; sin conexión al inventario.');
    } finally { await browser.close(); }
})().catch(error=>{console.error(error);process.exitCode=1;});
