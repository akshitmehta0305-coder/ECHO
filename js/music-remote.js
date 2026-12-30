(() => {
    'use strict';
    const STATE_KEY = 'echo_music_player_state_v1';
    const COMMAND_KEY = 'echo_music_player_command_v1';
    const WINDOW_NAME = 'ECHO_MUSIC_PLAYER';
    const channel = 'BroadcastChannel' in window ? new BroadcastChannel('echo-music-player-v1') : null;
    const dock = document.getElementById('echo-music-dock');
    const $ = (id) => document.getElementById(id);

    function validTrack(track) {
        return track && typeof track === 'object' && /^[A-Za-z0-9_-]{11}$/.test(String(track.id || ''));
    }
    function sanitizeTrack(track) {
        return {
            id: String(track.id),
            title: String(track.title || 'YouTube music video').slice(0, 180),
            artist: String(track.artist || 'YouTube creator').slice(0, 120),
            durationSeconds: Math.max(0, Math.min(86400, Number(track.durationSeconds) || 0))
        };
    }
    function readState() {
        try {
            const state = JSON.parse(localStorage.getItem(STATE_KEY) || 'null');
            if (!state || typeof state !== 'object' || Date.now() - Number(state.updatedAt || 0) > 7000) return null;
            return state;
        } catch { return null; }
    }
    function showState(state) {
        if (!dock || !state || !state.track) return;
        dock.hidden = false;
        $('echo-music-dock-title').textContent = state.track.title || 'Music';
        $('echo-music-dock-status').textContent = state.playing ? 'Playing in ECHO player' : (state.status || 'Paused');
        $('echo-music-dock-toggle').textContent = state.playing ? '❚❚' : '▶';
        $('echo-music-dock-toggle').setAttribute('aria-label', state.playing ? 'Pause music' : 'Resume music');
        if (window.dispatchEvent) window.dispatchEvent(new CustomEvent('echo-music-state', { detail: state }));
    }
    function send(command) {
        const message = { ...command, id: `${Date.now()}-${Math.random().toString(36).slice(2)}` };
        try { localStorage.setItem(COMMAND_KEY, JSON.stringify(message)); } catch {}
        if (channel) channel.postMessage({ type: 'command', command: message });
    }
    function launch(track, queue, index) {
        if (!validTrack(track)) return false;
        const safeQueue = (Array.isArray(queue) ? queue : [track]).filter(validTrack).slice(0, 30).map(sanitizeTrack);
        const selected = sanitizeTrack(track);
        const selectedIndex = Math.max(0, safeQueue.findIndex((item) => item.id === selected.id));
        const command = { action: 'start', track: selected, queue: safeQueue.length ? safeQueue : [selected], index: selectedIndex };
        send(command);
        const url = new URL('music-background-player.php', document.baseURI);
        let popup = null;
        try {
            popup = window.open('', WINDOW_NAME, 'popup=yes,width=460,height=500,resizable=yes');
            if (popup && (!popup.location.href || popup.location.href === 'about:blank')) popup.location.href = url.href;
        } catch {}
        if (!popup) {
            if (dock) {
                dock.hidden = false;
                $('echo-music-dock-title').textContent = selected.title;
                $('echo-music-dock-status').textContent = 'Allow pop-ups, then choose Play again';
            }
            return false;
        }
        try { popup.focus(); } catch {}
        return true;
    }
    function command(action, extra = {}) { send({ action, ...extra }); }
    function stop() {
        command('stop');
        if (dock) dock.hidden = true;
        try { localStorage.removeItem(STATE_KEY); } catch {}
    }

    if (channel) channel.addEventListener('message', (event) => {
        if (event.data && event.data.type === 'state') showState(event.data.state);
        if (event.data && event.data.type === 'stopped') { if (dock) dock.hidden = true; window.dispatchEvent(new CustomEvent('echo-music-stopped')); }
    });
    window.addEventListener('storage', (event) => {
        if (event.key === STATE_KEY) {
            const state = readState();
            if (state) showState(state);
            else { if (dock) dock.hidden = true; window.dispatchEvent(new CustomEvent('echo-music-stopped')); }
        }
    });
    if (dock) {
        const state = readState();
        if (state) showState(state);
        $('echo-music-dock-toggle').addEventListener('click', () => command('toggle'));
        $('echo-music-dock-stop').addEventListener('click', stop);
    }
    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (form instanceof HTMLFormElement && /(?:^|\/)logout\.php(?:\?|$)/i.test(form.action)) stop();
    }, true);
    window.EchoMusicRemote = Object.freeze({ start: launch, command, stop, isActive: () => Boolean(readState()) });
})();
