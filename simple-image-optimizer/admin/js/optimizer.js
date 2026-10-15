/* global sioConfig, wp */
(() => {
    'use strict';
    const app = document.getElementById('sio-app');
    if (!app || typeof sioConfig === 'undefined') return;
    const { __, _n, sprintf } = wp.i18n;
    const $ = (id) => document.getElementById(`sio-${id}`);
    const form = $('settings-form');
    const startButtons = [...app.querySelectorAll('[data-sio-start]')];
    let snapshot = sioConfig.initial;
    let pumping = false;
    let busy = false;
    let interrupted = false;
    let pendingControl = null;
    const number = new Intl.NumberFormat((document.documentElement.lang || 'en').replace('_', '-'));
    const bytes = (value) => {
        value = Number(value) || 0;
        const units = ['', __('KB', 'simple-image-optimizer'), __('MB', 'simple-image-optimizer'), __('GB', 'simple-image-optimizer'), __('TB', 'simple-image-optimizer')];
        let index = 0;
        while (value >= 1024 && index < units.length - 1) { value /= 1024; index++; }
        if (index === 0) {
            /* translators: %s: formatted byte count. */
            return sprintf(_n('%s byte', '%s bytes', value, 'simple-image-optimizer'), number.format(value));
        }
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
                /* translators: %d: HTTP response status. */
                throw new Error(sprintf(__('Unexpected response (HTTP %d). The server, WAF or WordPress session returned HTML or an incomplete response. Your progress is saved; check the connection, then click Resume.', 'simple-image-optimizer'), response.status));
            }
            if (!response.ok || payload?.success !== true) {
                /* translators: %d: HTTP response status. */
                const failure = new Error(payload?.data?.message || sprintf(__('HTTP error %d. Check the server, then resume.', 'simple-image-optimizer'), response.status));
                failure.status = response.status;
                throw failure;
            }
            return payload.data;
        } catch (error) {
            if (error.name === 'AbortError') throw new Error(__('The server did not respond within 45 seconds. The batch may still finish. Your progress is saved; wait, then click Resume.', 'simple-image-optimizer'));
            if (error instanceof TypeError) throw new Error(__('Connection to the server was lost. Files already processed are saved. Restore the connection, then click Resume.', 'simple-image-optimizer'));
            throw error;
        } finally { window.clearTimeout(timer); }
    }
    function render(data) {
        snapshot = data;
        const job = data.job;
        const stats = data.stats;
        const active = job && ['running', 'paused'].includes(job.status);
        startButtons.forEach((button) => { button.disabled = Boolean(active || busy || pumping || (button.dataset.sioStart === 'optimize' && sioConfig.environment?.can_optimize === false)); });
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
        /* translators: %s: total backup size. */
        $('backup-space').textContent = sprintf(__('Backups kept: %s (excluding encryption overhead). Displayed savings are gross.', 'simple-image-optimizer'), bytes(data.backup_bytes));
        if (job) {
            const labels = {running: __('Running', 'simple-image-optimizer'), paused: __('Paused', 'simple-image-optimizer'), stopped: __('Stopped', 'simple-image-optimizer'), completed: __('Completed', 'simple-image-optimizer')};
            const modes = {analyze: __('Analysis', 'simple-image-optimizer'), simulate: __('Simulation', 'simple-image-optimizer'), optimize: __('Optimization', 'simple-image-optimizer')};
            const scanning = job.phase !== 'process';
            const percent = scanning ? (job.scan_total ? Math.min(99, Math.round(job.scanned / job.scan_total * 100)) : 0) : (Number(stats.total) ? Math.round(stats.processed / stats.total * 100) : (job.status === 'completed' ? 100 : 0));
            $('status').textContent = interrupted ? __('Connection interrupted', 'simple-image-optimizer') : labels[job.status];
            const description = [modes[job.mode], job.settings.scope === 'orphans' ? __('Unreferenced files', 'simple-image-optimizer') : __('Media library', 'simple-image-optimizer')];
            /* translators: %s: maximum height in pixels. */
            description.push(sprintf(__('maximum height %s px', 'simple-image-optimizer'), number.format(job.settings.max_height)));
            /* translators: %s: maximum width in pixels. */
            if (Number(job.settings.max_width)) description.push(sprintf(__('maximum width %s px', 'simple-image-optimizer'), number.format(job.settings.max_width)));
            /* translators: %s: number of files in a batch. */
            description.push(sprintf(_n('batch of %s file', 'batch of %s files', job.settings.batch_size, 'simple-image-optimizer'), number.format(job.settings.batch_size)));
            $('job-description').textContent = description.join(' · ') + '.';
            if (job.phase === 'orphans') {
                $('progress').removeAttribute('value');
                $('percent').textContent = '';
                $('progress-text').textContent = __('Inventorying uploads directories…', 'simple-image-optimizer');
            } else {
                $('progress').value = percent;
                $('percent').textContent = `${percent} %`;
                /* translators: 1: examined attachment count, 2: total attachment count. */
                $('progress-text').textContent = scanning ? sprintf(_n('Indexing: %1$s / %2$s attachment', 'Indexing: %1$s / %2$s attachments', job.scan_total, 'simple-image-optimizer'), number.format(job.scanned), number.format(job.scan_total)) :
                    /* translators: 1: examined file count, 2: total file count. */
                    sprintf(_n('%1$s / %2$s file examined', '%1$s / %2$s files examined', Number(stats.total), 'simple-image-optimizer'), number.format(stats.processed), number.format(stats.total));
            }
            $('current').textContent = job.current_file || (scanning ? __('Reading WordPress references…', 'simple-image-optimizer') : __('No file in progress.', 'simple-image-optimizer'));
            /* translators: %s: optimized file count. */
            const changed = sprintf(_n('%s file optimized', '%s files optimized', Number(stats.changed), 'simple-image-optimizer'), number.format(stats.changed));
            /* translators: %s: queue error count. */
            const errors = sprintf(_n('%s error in the queue', '%s errors in the queue', Number(stats.errors), 'simple-image-optimizer'), number.format(stats.errors));
            /* translators: 1: optimized file summary, 2: saved space, 3: queue error summary. */
            $('live').textContent = sprintf(__('%1$s · %2$s saved · %3$s.', 'simple-image-optimizer'), changed, bytes(stats.saved), errors);
            $('log-download').href = data.download_url;
            $('log-download').classList.remove('hidden');
        }
        const logBody = $('log-body');
        logBody.replaceChildren();
        const logs = data.logs || [];
        if (!logs.length) {
            const row = logBody.insertRow();
            const cell = row.insertCell(); cell.colSpan = 2; cell.textContent = __('No operations logged yet.', 'simple-image-optimizer');
        }
        for (const entry of logs) {
            const row = logBody.insertRow(); row.dataset.level = entry.level;
            row.insertCell().textContent = entry.path || __('Job', 'simple-image-optimizer');
            /* translators: %s: operation log message. */
            row.insertCell().textContent = entry.level === 'error' ? sprintf(__('Error: %s', 'simple-image-optimizer'), entry.message) :
                /* translators: %s: operation log message. */
                entry.level === 'warning' ? sprintf(__('Skipped: %s', 'simple-image-optimizer'), entry.message) : entry.message;
        }
        $('backup-list').replaceChildren();
        for (const backup of data.backups || []) {
            const li = document.createElement('li');
            const a = document.createElement('a'); a.href = backup.url; a.textContent = `${backup.path} (${bytes(backup.bytes)})`;
            li.append(a); $('backup-list').append(li);
        }
        if (!data.backups?.length) { const li = document.createElement('li'); li.textContent = __('No backups.', 'simple-image-optimizer'); $('backup-list').append(li); }
    }
    async function pump() {
        if (pumping) return;
        pumping = true;
        interrupted = false;
        let lockRetries = 0;
        try {
            while (snapshot.job?.status === 'running') {
                if (pendingControl) {
                    const command = pendingControl; pendingControl = null;
                    render(await request(command, {job_id: snapshot.job.id}));
                    break;
                }
                try { render(await request('tick', {job_id: snapshot.job.id})); lockRetries = 0; }
                catch (error) {
                    if (error.status === 409 && ++lockRetries <= 4) {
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
        try { render(await request('settings', {settings: JSON.stringify(settings())})); notice(__('Settings saved.', 'simple-image-optimizer')); }
        catch (error) { notice(error.message, true); }
        finally { busy = false; render(snapshot); }
    });
    render(snapshot);
    if (snapshot.job?.status === 'running') pump();
})();
