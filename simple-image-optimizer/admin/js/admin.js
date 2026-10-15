/* global sioConfig */
(() => {
    'use strict';
    const app = document.getElementById('sio-app');
    if (!app || typeof sioConfig === 'undefined') return;
    const $ = (id) => document.getElementById(`sio-${id}`);
    const form = $('settings-form');
    const startButtons = [...app.querySelectorAll('[data-sio-start]')];
    let snapshot = sioConfig.initial;
    let pumping = false;
    let busy = false;
    let interrupted = false;
    let pendingControl = null;
    const number = new Intl.NumberFormat(document.documentElement.lang || 'fr');
    const bytes = (value) => {
        value = Number(value) || 0;
        const units = ['octets', 'Ko', 'Mo', 'Go', 'To'];
        let index = 0;
        while (value >= 1024 && index < units.length - 1) { value /= 1024; index++; }
        return `${number.format(Math.round(value * 10) / 10)} ${units[index]}`;
    };
    const delay = (ms) => new Promise((resolve) => window.setTimeout(resolve, ms));
    function notice(message, error = false) {
        $('notice').className = `notice inline ${error ? 'notice-error' : 'notice-success'}`;
        $('notice').querySelector('p').textContent = message;
    }
    function settings() {
        const data = new FormData(form);
        return {
            max_height: data.get('max_height'), max_width: data.get('max_width'),
            quality: data.get('quality'), batch_size: data.get('batch_size'),
            scope: data.get('scope'), thumbnails: data.has('thumbnails'),
            backup: data.has('backup'), auto_upload: data.has('auto_upload'),
        };
    }
    async function request(command, extra = {}) {
        const data = new URLSearchParams({action: 'sio_request', command, nonce: sioConfig.nonce, ...extra});
        const controller = new AbortController();
        const timer = window.setTimeout(() => controller.abort(), 45000);
        try {
            const response = await fetch(sioConfig.ajaxUrl, {method: 'POST', body: data, credentials: 'same-origin', cache: 'no-store', signal: controller.signal});
            const raw = await response.text();
            let payload;
            try { payload = JSON.parse(raw); }
            catch (error) {
                throw new Error(`Réponse inattendue (HTTP ${response.status}). Le serveur, le WAF ou la session WordPress a renvoyé du HTML ou une réponse incomplète. La progression est conservée ; vérifiez la connexion puis cliquez sur Reprendre.`);
            }
            if (!response.ok || payload?.success !== true) {
                const failure = new Error(payload?.data?.message || `Erreur HTTP ${response.status}. Vérifiez le serveur puis reprenez.`);
                failure.status = response.status;
                throw failure;
            }
            return payload.data;
        } catch (error) {
            if (error.name === 'AbortError') throw new Error('Le serveur n’a pas répondu sous 45 secondes. Le lot peut encore se terminer. La progression est conservée ; attendez puis cliquez sur Reprendre.');
            if (error instanceof TypeError) throw new Error('Connexion au serveur perdue. Les fichiers déjà traités sont enregistrés. Rétablissez la connexion puis cliquez sur Reprendre.');
            throw error;
        } finally { window.clearTimeout(timer); }
    }
    function render(data) {
        snapshot = data;
        const job = data.job;
        const stats = data.stats;
        const active = job && ['running', 'paused'].includes(job.status);
        startButtons.forEach((button) => { button.disabled = Boolean(active || busy || pumping); });
        $('save').disabled = busy;
        $('pause').disabled = !active || job.status !== 'running' || interrupted || Boolean(pendingControl);
        $('resume').disabled = !active || (!interrupted && job.status !== 'paused') || busy;
        $('stop').disabled = !active || busy || Boolean(pendingControl);
        for (const key of ['eligible', 'bytes', 'estimate']) {
            const value = !stats ? 0 : key === 'bytes' ? Math.max(0, Number(stats.bytes) - Number(stats.saved)) : stats[key];
            $(key).textContent = stats ? (key === 'eligible' ? number.format(value) : bytes(value)) : '—';
        }
        $('total-saved').textContent = bytes(data.totals?.saved);
        $('total-changed').textContent = number.format(Number(data.totals?.changed) || 0);
        $('total-errors').textContent = number.format(Number(data.totals?.errors) || 0);
        $('backup-space').textContent = `Sauvegardes conservées : ${bytes(data.backup_bytes)} (hors surcoût du chiffrement). Les économies affichées sont brutes.`;
        if (job) {
            const labels = {running: 'En cours', paused: 'En pause', stopped: 'Arrêté', completed: 'Terminé'};
            const modes = {analyze: 'Analyse', simulate: 'Simulation', optimize: 'Optimisation'};
            const scanning = job.phase !== 'process';
            const percent = scanning ? (job.scan_total ? Math.min(99, Math.round(job.scanned / job.scan_total * 100)) : 0) : (Number(stats.total) ? Math.round(stats.processed / stats.total * 100) : (job.status === 'completed' ? 100 : 0));
            $('status').textContent = interrupted ? 'Connexion interrompue' : labels[job.status];
            $('job-description').textContent = `${modes[job.mode]} · ${job.settings.scope === 'orphans' ? 'Fichiers non référencés' : 'Médiathèque'} · hauteur ${job.settings.max_height} px${Number(job.settings.max_width) ? ` · largeur ${job.settings.max_width} px` : ''} · lot de ${job.settings.batch_size}.`;
            if (job.phase === 'orphans') {
                $('progress').removeAttribute('value');
                $('percent').textContent = '';
                $('progress-text').textContent = 'Inventaire des dossiers uploads…';
            } else {
                $('progress').value = percent;
                $('percent').textContent = `${percent} %`;
                $('progress-text').textContent = scanning ? `Indexation : ${number.format(job.scanned)} / ${number.format(job.scan_total)} pièces jointes` : `${number.format(stats.processed)} / ${number.format(stats.total)} fichiers examinés`;
            }
            $('current').textContent = job.current_file || (scanning ? 'Lecture des références WordPress…' : 'Aucun fichier en cours.');
            $('live').textContent = `${number.format(stats.changed)} optimisés · ${bytes(stats.saved)} économisés · ${number.format(stats.errors)} erreurs dans la file.`;
            $('log-download').href = data.download_url;
            $('log-download').classList.remove('hidden');
        }
        const logBody = $('log-body');
        logBody.replaceChildren();
        const logs = data.logs || [];
        if (!logs.length) {
            const row = logBody.insertRow();
            const cell = row.insertCell(); cell.colSpan = 2; cell.textContent = 'Aucune opération enregistrée pour le moment.';
        }
        for (const entry of logs) {
            const row = logBody.insertRow(); row.dataset.level = entry.level;
            row.insertCell().textContent = entry.path || 'Traitement';
            row.insertCell().textContent = `${entry.level === 'error' ? 'Erreur : ' : entry.level === 'warning' ? 'Ignoré : ' : ''}${entry.message}`;
        }
        $('backup-list').replaceChildren();
        for (const backup of data.backups || []) {
            const li = document.createElement('li');
            const a = document.createElement('a'); a.href = backup.url; a.textContent = `${backup.path} (${bytes(backup.bytes)})`;
            li.append(a); $('backup-list').append(li);
        }
        if (!data.backups?.length) { const li = document.createElement('li'); li.textContent = 'Aucune sauvegarde.'; $('backup-list').append(li); }
    }
    async function pump() {
        if (pumping) return;
        pumping = true;
        interrupted = false;
        try {
            while (snapshot.job?.status === 'running') {
                if (pendingControl) {
                    const command = pendingControl; pendingControl = null;
                    render(await request(command, {job_id: snapshot.job.id}));
                    break;
                }
                try { render(await request('tick', {job_id: snapshot.job.id})); }
                catch (error) {
                    if (error.status === 409) {
                        await delay(1500);
                        render(await request('status'));
                        continue;
                    }
                    throw error;
                }
                await delay(180);
            }
        } catch (error) {
            interrupted = true;
            pendingControl = null;
            notice(error.message, true);
        } finally {
            pumping = false;
            pendingControl = null;
            busy = false;
            render(snapshot);
        }
    }
    startButtons.forEach((button) => button.addEventListener('click', async () => {
        if (busy || pumping || !form.reportValidity()) return;
        busy = true; render(snapshot);
        try {
            render(await request('start', {mode: button.dataset.sioStart, settings: JSON.stringify(settings())}));
            $('notice').classList.add('hidden');
            busy = false;
            await pump();
        } catch (error) { busy = false; notice(error.message, true); render(snapshot); }
    }));
    async function control(command) {
        if (!snapshot.job || busy) return;
        if (pumping && command !== 'resume') { pendingControl = command; render(snapshot); return; }
        busy = true; render(snapshot);
        try {
            render(await request('status'));
            if (!snapshot.job || !['running', 'paused'].includes(snapshot.job.status)) return;
            if (command !== 'resume' || snapshot.job.status === 'paused') render(await request(command, {job_id: snapshot.job.id}));
            interrupted = false;
            $('notice').classList.add('hidden');
        } catch (error) { notice(error.message, true); }
        finally { busy = false; render(snapshot); }
        if (command === 'resume' && snapshot.job?.status === 'running') await pump();
    }
    for (const command of ['pause', 'resume', 'stop']) $(command).addEventListener('click', () => control(command));
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (busy || !form.reportValidity()) return;
        busy = true; render(snapshot);
        try { render(await request('settings', {settings: JSON.stringify(settings())})); notice('Paramètres enregistrés.'); }
        catch (error) { notice(error.message, true); }
        finally { busy = false; render(snapshot); }
    });
    render(snapshot);
    if (snapshot.job?.status === 'running') pump();
})();
