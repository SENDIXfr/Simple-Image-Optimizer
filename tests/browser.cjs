const { chromium } = require('C:/Users/wuill/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const base = 'http://127.0.0.1:8097';
let debugPage, debugBrowser;
const out = path.resolve('.impeccable/review');
fs.mkdirSync(out, { recursive: true });
let passed = 0;
function check(value, description) { assert.ok(value, description); passed++; console.log(`PASS: ${description}`); }

(async () => {
    const browser = await chromium.launch({headless: true, executablePath: 'C:/Users/wuill/AppData/Local/ms-playwright/chromium-1234/chrome-win64/chrome.exe'});
    debugBrowser = browser;
    const context = await browser.newContext({viewport: {width: 1440, height: 1000}});
    const page = await context.newPage();
    debugPage = page;
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.goto(`${base}/wp-login.php`);
    await page.locator('#user_login').fill('sio_admin');
    await page.locator('#user_pass').fill('SioLocalOnly-2026-Test!');
    await Promise.all([page.waitForURL(/wp-admin/), page.locator('#wp-submit').click()]);
    await page.goto(`${base}/wp-admin/tools.php?page=simple-image-optimizer`);
    await page.locator('#sio-app').waitFor();
    check(await page.locator('h1').textContent() === 'Simple Image Optimizer', 'Plugin chargé dans l’administration WordPress');
    const ajax = async (command, extra = {}) => page.evaluate(async ({command, extra}) => {
        const response = await fetch(sioConfig.ajaxUrl, {method: 'POST', body: new URLSearchParams({action: 'sio_request', nonce: sioConfig.nonce, command, ...extra})});
        return {status: response.status, body: await response.json()};
    }, {command, extra});
    let response = await ajax('status');
    check(response.status === 200 && response.body.success, 'État AJAX authentifié en JSON valide');
    response = await ajax('status', {nonce: 'invalid'});
    check(response.status === 403 && response.body.success === false, 'Nonce invalide refusé en JSON');
    response = await ajax('settings', {settings: JSON.stringify({max_height: -1})});
    check(response.status >= 400 && !response.body.success, 'Paramètres hors limites refusés');
    const publicResponse = await browser.newContext().then(async c => {const r = await c.request.post(`${base}/wp-admin/admin-ajax.php`, {form: {action: 'sio_request', command: 'status'}}); const status = r.status(); await c.close(); return status;});
    check(publicResponse >= 400, 'Endpoint non disponible aux visiteurs anonymes');

    // No file or metadata writes: run read-only simulation through actual UI.
    await page.locator('#sio-batch').fill('1');
    await page.locator('[data-sio-start="simulate"]').click();
    await page.waitForFunction(() => !document.getElementById('sio-pause').disabled);
    await page.locator('#sio-pause').click();
    await page.waitForFunction(() => document.getElementById('sio-status').textContent === 'En pause');
    const paused = await ajax('status');
    check(paused.body.data.job.status === 'paused', 'Pause enregistrée côté serveur via AJAX');
    const jobId = paused.body.data.job.id;
    await page.reload();
    check(await page.locator('#sio-status').textContent() === 'En pause', 'Pause conservée après actualisation du navigateur');
    await page.locator('#sio-resume').click();
    await page.waitForFunction(() => document.getElementById('sio-status').textContent === 'Terminé');
    const completed = await ajax('status');
    check(completed.body.data.job.id === jobId && completed.body.data.job.status === 'completed', 'Reprise de la même file et fin du traitement');
    const journal = await context.request.get(await page.locator('#sio-log-download').getAttribute('href'));
    const rows = (await journal.text()).trim().split('\n').map(line => JSON.parse(line));
    check(journal.status() === 200 && rows.length > 0 && rows.every(row => typeof row.message === 'string'), 'Téléchargement du journal JSONL complet');
    const backupLink = page.locator('#sio-backup-list a').first();
    const backupResponse = await context.request.get(await backupLink.getAttribute('href'));
    check(backupResponse.status() === 200 && (await backupResponse.body()).subarray(0,2).equals(Buffer.from([0xff,0xd8])), 'Téléchargement administratif d’une sauvegarde JPEG déchiffrée');

    // Emulate a WAF response for a tick, without destroying the persisted job.
    let blocked = false;
    await page.route('**/admin-ajax.php', async route => {
        const params = new URLSearchParams(route.request().postData() || '');
        if (!blocked && params.get('command') === 'tick') { blocked = true; await route.fulfill({status: 403, contentType: 'text/html', body: '<html>Test WAF blocked</html>'}); }
        else await route.continue();
    });
    await page.locator('[data-sio-start="analyze"]').click();
    await page.waitForFunction(() => document.getElementById('sio-notice').textContent.includes('Réponse inattendue'));
    check(await page.locator('#sio-notice').isVisible(), 'Réponse HTML du WAF : diagnostic lisible');
    const interrupted = await ajax('status');
    check(interrupted.body.data.job.status === 'running', 'Erreur réseau simulée : progression serveur conservée');
    await page.unroute('**/admin-ajax.php');
    await page.locator('#sio-resume').click();
    await page.waitForFunction(() => document.getElementById('sio-status').textContent === 'Terminé');
    check(true, 'Reprise après réponse HTML inattendue');
    await page.locator('[data-sio-start="simulate"]').click();
    await page.waitForFunction(() => !document.getElementById('sio-stop').disabled);
    await page.locator('#sio-stop').click();
    await page.waitForFunction(() => document.getElementById('sio-status').textContent === 'Arrêté');
    check(true, 'Arrêt du traitement opérationnel');

    for (const [width, height, name] of [[1440,1000,'desktop'],[390,844,'mobile'],[320,760,'user-320']]) {
        await page.setViewportSize({width,height});
        await page.evaluate(() => window.scrollTo(0,0));
        await page.screenshot({path: path.join(out, `${name}.png`), fullPage: true, animations: 'disabled'});
        check(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), `Aucun débordement horizontal à ${width} px`);
    }
    check(errors.length === 0, `Aucune erreur JavaScript (${errors.join('; ')})`);
    fs.writeFileSync(path.join(out, 'browser-results.json'), JSON.stringify({passed, errors, wp: '7.1.3', viewports: [1440,390,320]}, null, 2));
    await browser.close();
    console.log(`${passed} vérifications navigateur réussies.`);
})().catch(async error => { console.error(error); if (debugPage) { await debugPage.screenshot({path: path.join(out, 'failure.png'), fullPage: true}).catch(()=>{}); console.error(await debugPage.locator('#sio-notice').textContent().catch(()=>'')); } if (debugBrowser) await debugBrowser.close(); process.exit(1); });
