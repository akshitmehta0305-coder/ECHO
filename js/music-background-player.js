(() => {
    'use strict';
    const STATE_KEY = 'echo_music_player_state_v1';
    const COMMAND_KEY = 'echo_music_player_command_v1';
    const $ = (id) => document.getElementById(id);
    const channel = 'BroadcastChannel' in window ? new BroadcastChannel('echo-music-player-v1') : null;
    const csrf = window.ECHO_MUSIC_CSRF || '';
    let player = null;
    let ready = false;
    let queue = [];
    let index = 0;
    let lastCommand = '';
    let lastPlayedId = '';
    let timer = 0;
    let last = null;

    function validTrack(value) { return value && typeof value === 'object' && /^[A-Za-z0-9_-]{11}$/.test(String(value.id || '')); }
    function cleanTrack(track) { return { id: String(track.id), title: String(track.title || 'YouTube music video').slice(0, 180), artist: String(track.artist || 'YouTube creator').slice(0, 120), durationSeconds: Math.max(0, Math.min(86400, Number(track.durationSeconds) || 0)) }; }
    function timeLabel(value) { const seconds = Math.max(0, Math.floor(Number(value) || 0)); return `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}`; }
    function publish(playing, status) {
        const track = queue[index];
        if (!track) return;
        const state = { track: cleanTrack(track), playing: Boolean(playing), status: String(status || (playing ? 'Playing' : 'Paused')), currentTime: ready ? Number(player.getCurrentTime()) || 0 : 0, duration: ready ? Number(player.getDuration()) || track.durationSeconds : track.durationSeconds, updatedAt: Date.now() };
        $('player-title').textContent = state.track.title;
        $('player-artist').textContent = state.track.artist;
        $('player-live').textContent = playing ? 'PLAYING' : (status === 'Buffering…' ? 'LOADING' : 'PAUSED');
        $('player-toggle').textContent = playing ? '❚❚' : '▶';
        $('player-current').textContent = timeLabel(state.currentTime);
        $('player-total').textContent = timeLabel(state.duration);
        if (state.duration > 0) { $('player-seek').disabled = false; $('player-seek').value = String(Math.min(1000, Math.round(state.currentTime / state.duration * 1000))); }
        try { localStorage.setItem(STATE_KEY, JSON.stringify(state)); } catch {}
        if (channel) channel.postMessage({ type: 'state', state });
        window.dispatchEvent(new CustomEvent('echo-music-state', { detail: state }));
        last = state;
    }
    function clearState() {
        try { localStorage.removeItem(STATE_KEY); localStorage.removeItem(COMMAND_KEY); } catch {}
        if (channel) channel.postMessage({ type: 'stopped' });
    }
    function startTrack(track, items, selectedIndex) {
        if (!validTrack(track)) return;
        const safeQueue = (Array.isArray(items) ? items : [track]).filter(validTrack).slice(0, 30).map(cleanTrack);
        queue = safeQueue.length ? safeQueue : [cleanTrack(track)];
        index = Math.max(0, Math.min(queue.length - 1, Number(selectedIndex) || 0));
        if (!queue.some((item) => item.id === track.id)) { queue = [cleanTrack(track)]; index = 0; }
        if (!ready) { publish(false, 'Loading YouTube player…'); return; }
        $('player-title').textContent = queue[index].title;
        $('player-artist').textContent = queue[index].artist;
        $('player-live').textContent = 'LOADING';
        try { player.loadVideoById(queue[index].id); } catch { publish(false, 'Could not start this video'); }
    }
    function runCommand(command) {
        if (!command || typeof command !== 'object' || !command.id || command.id === lastCommand) return;
        lastCommand = String(command.id);
        switch (command.action) {
            case 'start': startTrack(command.track, command.queue, command.index); break;
            case 'toggle': if (ready && player) { if (player.getPlayerState() === window.YT.PlayerState.PLAYING) player.pauseVideo(); else if (queue[index]) player.playVideo(); } break;
            case 'next': if (queue.length) { index = (index + 1) % queue.length; startTrack(queue[index], queue, index); } break;
            case 'previous': if (queue.length) { index = (index + queue.length - 1) % queue.length; startTrack(queue[index], queue, index); } break;
            case 'seek': if (ready && Number.isFinite(Number(command.seconds))) player.seekTo(Math.max(0, Number(command.seconds)), true); break;
            case 'volume': if (ready && Number.isFinite(Number(command.value))) player.setVolume(Math.max(0, Math.min(100, Number(command.value)))); break;
            case 'stop':
                if (ready && player) { try { player.stopVideo(); player.destroy(); } catch {} }
                clearState();
                window.setTimeout(() => window.close(), 100);
                break;
        }
        try {
            const stored = JSON.parse(localStorage.getItem(COMMAND_KEY) || 'null');
            if (stored && stored.id === lastCommand) localStorage.removeItem(COMMAND_KEY);
        } catch {}
    }
    function receiveStoredCommand() {
        try { const command = JSON.parse(localStorage.getItem(COMMAND_KEY) || 'null'); if (command) runCommand(command); } catch {}
    }
    window.onYouTubeIframeAPIReady = () => {
        player = new window.YT.Player('youtube-background-player', {
            width: '200', height: '200', playerVars: { playsinline: 1, rel: 0, autoplay: 1, origin: window.location.origin },
            events: {
                onReady: (event) => { ready = true; event.target.setVolume(70); if (queue[index]) startTrack(queue[index], queue, index); else receiveStoredCommand(); },
                onStateChange: (event) => {
                    const state = event.data;
                    if (state === window.YT.PlayerState.PLAYING) {
                        publish(true, 'Playing across ECHO');
                        const track = queue[index];
                        if (track && track.id !== lastPlayedId) {
                            lastPlayedId = track.id;
                            fetch('api/music.php?action=played', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf, Accept: 'application/json' }, body: JSON.stringify({ videoId: track.id }) }).catch(() => {});
                        }
                    } else if (state === window.YT.PlayerState.BUFFERING) publish(false, 'Buffering…');
                    else if (state === window.YT.PlayerState.PAUSED) publish(false, 'Paused');
                    else if (state === window.YT.PlayerState.ENDED) { if (queue.length > 1) { index = (index + 1) % queue.length; startTrack(queue[index], queue, index); } else publish(false, 'Track finished'); }
                },
                onError: (event) => publish(false, event.data === 101 || event.data === 150 ? 'Video cannot be embedded' : 'YouTube could not play this video')
            }
        });
        timer = window.setInterval(() => {
            if (!ready || !player || !queue[index]) return;
            const state = player.getPlayerState();
            publish(state === window.YT.PlayerState.PLAYING, state === window.YT.PlayerState.PLAYING ? 'Playing across ECHO' : state === window.YT.PlayerState.BUFFERING ? 'Buffering…' : 'Paused');
        }, 1200);
    };
    if (channel) channel.addEventListener('message', (event) => { if (event.data && event.data.type === 'command') runCommand(event.data.command); });
    window.addEventListener('storage', (event) => { if (event.key === COMMAND_KEY && event.newValue) { try { runCommand(JSON.parse(event.newValue)); } catch {} } });
    $('player-toggle').addEventListener('click', () => { if (player && ready) { if (player.getPlayerState() === window.YT.PlayerState.PLAYING) player.pauseVideo(); else player.playVideo(); } });
    $('player-stop').addEventListener('click', () => runCommand({ id: `${Date.now()}-stop`, action: 'stop' }));
    $('player-seek').addEventListener('change', (event) => { if (ready && player) player.seekTo((Number(event.target.value) / 1000) * player.getDuration(), true); });
    window.addEventListener('beforeunload', () => { window.clearInterval(timer); clearState(); });
    receiveStoredCommand();
    const youtubeApi = document.createElement('script');
    youtubeApi.src = 'https://www.youtube.com/iframe_api';
    youtubeApi.async = true;
    document.head.append(youtubeApi);
})();
