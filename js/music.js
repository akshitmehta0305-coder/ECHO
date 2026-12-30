(() => {
    'use strict';
    const root = document.getElementById('echo-music');
    if (!root) return;
    const api = 'api/music.php';
    const csrf = root.dataset.csrf || '';
    const $ = (id) => document.getElementById(id);
    const form = $('music-search-form');
    const queryInput = $('music-query');
    const resultsBox = $('music-results');
    const statusBox = $('music-status');
    const playerStatus = $('music-player-status');
    const favorites = new Set();
    let resultTracks = [];
    let queue = [];
    let currentIndex = -1;
    let player = null;
    let playerReady = false;
    let playerTimer = null;
    let searchTimer = null;
    let seeking = false;
    let remoteVisualId = '';
    let remoteVisualState = null;

    async function request(action, params = {}, method = 'GET', body = null) {
        const url = new URL(api, window.location.href);
        url.searchParams.set('action', action);
        Object.entries(params).forEach(([key, value]) => url.searchParams.set(key, value));
        const headers = { Accept: 'application/json', 'X-CSRF-Token': csrf };
        const options = { method, headers, credentials: 'same-origin' };
        if (method === 'POST') {
            headers['Content-Type'] = 'application/json';
            headers['X-CSRF-Token'] = csrf;
            options.body = JSON.stringify(body || {});
        }
        const response = await fetch(url, options);
        let data;
        try { data = await response.json(); } catch { throw new Error('The music service returned an unreadable response.'); }
        if (!response.ok || data.ok === false) throw new Error(data.message || 'Music request failed.');
        return data;
    }

    function setStatus(message, error = false) {
        statusBox.textContent = message;
        statusBox.classList.toggle('is-error', error);
    }
    function escapeText(value) { return String(value || ''); }
    function timeLabel(seconds) {
        const n = Math.max(0, Math.floor(Number(seconds) || 0));
        return `${Math.floor(n / 60)}:${String(n % 60).padStart(2, '0')}`;
    }

    function trackCard(track, compact = false) {
        const article = document.createElement(compact ? 'button' : 'article');
        if (compact) {
            article.type = 'button';
            article.className = 'music-compact-item';
            article.innerHTML = `<span aria-hidden="true">▶</span><span></span>`;
            article.lastElementChild.textContent = escapeText(track.title || track.id);
            article.addEventListener('click', () => playTrack(track, [track]));
            return article;
        }
        article.className = 'music-track';
        const img = document.createElement('img');
        img.src = track.thumbnail;
        img.alt = '';
        img.loading = 'lazy';
        img.referrerPolicy = 'strict-origin-when-cross-origin';
        const copy = document.createElement('div');
        copy.className = 'music-track-copy';
        const title = document.createElement('strong');
        title.textContent = escapeText(track.title);
        const artist = document.createElement('span');
        artist.textContent = `${escapeText(track.artist)}${track.durationSeconds ? ` · ${timeLabel(track.durationSeconds)}` : ''} · YouTube playback`;
        copy.append(title, artist);
        const actions = document.createElement('div');
        actions.className = 'music-track-actions';
        const play = document.createElement('button');
        play.type = 'button'; play.textContent = 'Play'; play.setAttribute('aria-label', `Play ${track.title}`);
        play.addEventListener('click', () => playTrack(track, resultTracks));
        const favorite = document.createElement('button');
        favorite.type = 'button';
        favorite.textContent = favorites.has(track.id) ? '♥ Saved' : '♡ Favorite';
        favorite.classList.toggle('is-favorite', favorites.has(track.id));
        favorite.setAttribute('aria-pressed', favorites.has(track.id) ? 'true' : 'false');
        favorite.addEventListener('click', () => toggleFavorite(track, favorite));
        const open = document.createElement('a');
        open.href = track.watchUrl;
        open.target = '_blank';
        open.rel = 'noopener noreferrer';
        open.textContent = 'YouTube';
        open.setAttribute('aria-label', `Open ${track.title} on YouTube`);
        actions.append(play, favorite, open);
        article.append(img, copy, actions);
        return article;
    }

    function renderTracks(tracks, target = resultsBox) {
        target.replaceChildren();
        if (!tracks.length) {
            const p = document.createElement('p');
            p.className = 'music-muted';
            p.textContent = 'No playable results are available here right now.';
            target.append(p);
            return;
        }
        tracks.forEach((track) => target.append(trackCard(track)));
    }

    function renderCompact(tracks, targetId) {
        const target = $(targetId);
        target.replaceChildren();
        if (!tracks.length) {
            const p = document.createElement('p'); p.className = 'music-muted'; p.textContent = 'Nothing here yet.'; target.append(p); return;
        }
        tracks.forEach((track) => target.append(trackCard(track, true)));
    }

    async function loadCollection(action, targetId) {
        try {
            const data = await request(action);
            const tracks = Array.isArray(data.items) ? data.items : [];
            if (data.configured === false) {
                const message = 'Music search needs a YouTube Data API key configured on the server.';
                if (action === 'popular') setStatus(message);
                if (action === 'popular') {
                    resultsBox.replaceChildren(); const p = document.createElement('p'); p.className = 'music-muted'; p.textContent = message; resultsBox.append(p);
                } else if (action === 'favorites' || action === 'recent') {
                    const target = $(targetId); target.replaceChildren(); const p = document.createElement('p'); p.className = 'music-muted'; p.textContent = `Saved video IDs remain private, but YouTube details cannot load until the API key is configured.`; target.append(p);
                }
                return;
            }
            if (action === 'favorites') tracks.forEach((track) => favorites.add(track.id));
            if (action === 'popular' || action === 'search') {
                resultTracks = tracks;
                $('music-result-count').textContent = tracks.length ? `${tracks.length} videos` : '';
                renderTracks(tracks);
            } else renderCompact(tracks, targetId);
        } catch (error) {
            if (action === 'popular') {
                setStatus(error.message, true);
                resultsBox.innerHTML = '';
                const p = document.createElement('p'); p.className = 'music-muted'; p.textContent = error.message; resultsBox.append(p);
            } else renderCompact([], targetId);
        }
    }

    async function loadSearchHistory() {
        try {
            const data = await request('history');
            const target = $('music-history'); target.replaceChildren();
            if (!data.items.length) { const p = document.createElement('p'); p.className = 'music-muted'; p.textContent = 'Your searches from the last 30 days will appear here.'; target.append(p); return; }
            data.items.forEach((query) => {
                const button = document.createElement('button'); button.type = 'button'; button.className = 'music-compact-item';
                const icon = document.createElement('span'); icon.textContent = '⌕'; icon.setAttribute('aria-hidden', 'true');
                const label = document.createElement('span'); label.textContent = query;
                button.append(icon, label); button.addEventListener('click', () => search(query)); target.append(button);
            });
        } catch { renderCompact([], 'music-history'); }
    }

    async function search(value) {
        const q = value.trim();
        if (!q) { setStatus('Enter a song, artist, or album to search.'); queryInput.focus(); return; }
        if (q.length < 2) { setStatus('Enter at least two characters.'); return; }
        setStatus('Searching YouTube music videos…');
        resultsBox.innerHTML = '<p class="music-muted">Searching…</p>';
        $('music-results-title').textContent = `Results for “${q}”`;
        try {
            const data = await request('search', { q });
            resultTracks = data.items || [];
            $('music-result-count').textContent = `${resultTracks.length} videos`;
            renderTracks(resultTracks);
            setStatus(resultTracks.length ? 'Choose a result to play it in the embedded YouTube player.' : 'No embeddable music videos matched that search.');
            loadSearchHistory();
        } catch (error) {
            resultsBox.replaceChildren(); const p = document.createElement('p'); p.className = 'music-muted'; p.textContent = error.message; resultsBox.append(p);
            setStatus(error.message, true);
        }
    }

    function updatePlayer(track) {
        $('music-now-title').textContent = track.title || 'YouTube music video';
        $('music-now-artist').textContent = `${track.artist || 'YouTube creator'} · Playback is hosted by YouTube.`;
        $('music-mini-player').hidden = false;
        $('music-mini-title').textContent = track.title || 'YouTube music video';
        $('music-mini-artist').textContent = track.artist || 'YouTube creator';
        $('music-mini-art').src = track.thumbnail || '';
        $('music-mini-art').alt = '';
        playerStatus.textContent = 'Loading the embedded video…';
        $('music-seek').disabled = true;
        $('music-mini-seek').disabled = true;
        $('music-elapsed').textContent = '0:00';
        $('music-duration').textContent = timeLabel(track.durationSeconds);
        $('music-mini-elapsed').textContent = '0:00';
        $('music-mini-duration').textContent = timeLabel(track.durationSeconds);
    }

    function playTrack(track, tracks) {
        queue = tracks.length ? tracks : [track];
        currentIndex = Math.max(0, queue.findIndex((item) => item.id === track.id));
        updatePlayer(track);
        if (window.EchoMusicRemote && window.EchoMusicRemote.isActive()) {
            if (window.EchoMusicRemote.start(track, queue, currentIndex)) playerStatus.textContent = 'Switching the active ECHO player to this video…';
            else playerStatus.textContent = 'The current ECHO player is active. Use its controls or allow its window to open.';
            return;
        }
        if (!playerReady) {
            window.pendingMusicVideo = track.id;
            playerStatus.textContent = 'The embedded player is loading. Press Play again in a moment.';
            if (window.YT && window.YT.Player) initPlayer();
            return;
        }
        try { player.loadVideoById(track.id); playerStatus.textContent = 'Starting YouTube playback…'; }
        catch { playerStatus.textContent = 'This video could not be loaded. Choose another result or open it on YouTube.'; }
    }

    $('music-continue-across').addEventListener('click', () => {
        const track = queue[currentIndex];
        if (!track) { playerStatus.textContent = 'Choose and play a track first.'; return; }
        if (!window.EchoMusicRemote || !window.EchoMusicRemote.start(track, queue, currentIndex)) {
            playerStatus.textContent = 'Allow pop-ups for ECHO, then choose Continue across ECHO again.';
            return;
        }
        if (playerReady && player.getPlayerState() === window.YT.PlayerState.PLAYING) player.pauseVideo();
        window.setTimeout(() => { playerStatus.textContent = 'Continue listening in the ECHO player window as you browse other sections.'; }, 300);
    });

    function playIndex(nextIndex) {
        if (!queue.length) return;
        const count = queue.length;
        currentIndex = (nextIndex + count) % count;
        playTrack(queue[currentIndex], queue);
    }

    async function toggleFavorite(track, button) {
        const enabled = !favorites.has(track.id);
        button.disabled = true;
        try {
            await request('favorite', {}, 'POST', { videoId: track.id, enabled });
            if (enabled) favorites.add(track.id); else favorites.delete(track.id);
            button.textContent = enabled ? '♥ Saved' : '♡ Favorite';
            button.classList.toggle('is-favorite', enabled); button.setAttribute('aria-pressed', String(enabled));
            loadCollection('favorites', 'music-favorites');
        } catch (error) { setStatus(error.message, true); }
        finally { button.disabled = false; }
    }

    function onYouTubeIframeAPIReady() { initPlayer(); }
    function initPlayer() {
        if (player || !window.YT || !window.YT.Player) return;
        player = new window.YT.Player('youtube-player', {
            width: '480', height: '270',
            playerVars: { playsinline: 1, rel: 0, origin: window.location.origin },
            events: {
                onReady: (event) => {
                    playerReady = true;
                    event.target.setVolume(Number($('music-volume').value));
                    playerStatus.textContent = 'Player ready. Choose a result to listen.';
                    if (remoteVisualState && window.EchoMusicRemote && window.EchoMusicRemote.isActive()) syncRemoteVisual(remoteVisualState);
                    else if (window.pendingMusicVideo) { const id = window.pendingMusicVideo; window.pendingMusicVideo = ''; player.cueVideoById(id); }
                },
                onStateChange: (event) => {
                    if (window.EchoMusicRemote && window.EchoMusicRemote.isActive()) return;
                    const state = event.data;
                    $('music-play-pause').textContent = state === window.YT.PlayerState.PLAYING ? '❚❚' : '▶';
                    $('music-play-pause').setAttribute('aria-label', state === window.YT.PlayerState.PLAYING ? 'Pause' : 'Play');
                    $('music-mini-toggle').textContent = state === window.YT.PlayerState.PLAYING ? '❚❚' : '▶';
                    $('music-mini-toggle').setAttribute('aria-label', state === window.YT.PlayerState.PLAYING ? 'Pause' : 'Play');
                    if (state === window.YT.PlayerState.PLAYING) {
                        playerStatus.textContent = 'Playing through YouTube.';
                        const track = queue[currentIndex];
                        if (track) request('played', {}, 'POST', { videoId: track.id }).then(() => loadCollection('recent', 'music-recent')).catch(() => {});
                    } else if (state === window.YT.PlayerState.BUFFERING) playerStatus.textContent = 'Buffering…';
                    else if (state === window.YT.PlayerState.PAUSED) playerStatus.textContent = 'Paused.';
                    else if (state === window.YT.PlayerState.ENDED) { playerStatus.textContent = 'Track finished.'; if (queue.length > 1) playIndex(currentIndex + 1); }
                },
                onError: (event) => { playerStatus.textContent = event.data === 101 || event.data === 150 ? 'The owner does not allow this video to be embedded. Try another result or open it on YouTube.' : 'YouTube could not play this video here. Try another result.'; }
            }
        });
        window.echoMusicPlayer = player;
    }

    function loadYouTubeAPI() {
        if (window.YT && window.YT.Player) { initPlayer(); return; }
        window.onYouTubeIframeAPIReady = onYouTubeIframeAPIReady;
        const script = document.createElement('script');
        script.src = 'https://www.youtube.com/iframe_api'; script.async = true;
        script.onerror = () => { playerStatus.textContent = 'YouTube’s player API could not be loaded. Check your connection.'; };
        document.head.append(script);
    }

    form.addEventListener('submit', (event) => { event.preventDefault(); search(queryInput.value); });
    queryInput.addEventListener('input', () => { clearTimeout(searchTimer); const value = queryInput.value; if (value.trim().length >= 2) searchTimer = setTimeout(() => search(value), 700); });
    $('music-clear').addEventListener('click', () => { queryInput.value = ''; $('music-results-title').textContent = 'Popular music videos'; setStatus('Search cleared.'); loadCollection('popular'); queryInput.focus(); });
    function togglePlayback() { if (window.EchoMusicRemote && window.EchoMusicRemote.isActive()) { window.EchoMusicRemote.command('toggle'); return; } if (!playerReady) { playerStatus.textContent = 'Choose a track first.'; return; } const state = player.getPlayerState(); if (state === window.YT.PlayerState.PLAYING) player.pauseVideo(); else if (state === window.YT.PlayerState.CUED || state === window.YT.PlayerState.PAUSED) player.playVideo(); else if (queue.length) player.loadVideoById(queue[currentIndex].id); }
    function previousTrack() { if (window.EchoMusicRemote && window.EchoMusicRemote.isActive()) window.EchoMusicRemote.command('previous'); else playIndex(currentIndex > 0 ? currentIndex - 1 : queue.length - 1); }
    function nextTrack() { if (window.EchoMusicRemote && window.EchoMusicRemote.isActive()) window.EchoMusicRemote.command('next'); else playIndex(currentIndex + 1); }
    $('music-play-pause').addEventListener('click', togglePlayback);
    $('music-mini-toggle').addEventListener('click', togglePlayback);
    $('music-previous').addEventListener('click', previousTrack);
    $('music-mini-previous').addEventListener('click', previousTrack);
    $('music-next').addEventListener('click', nextTrack);
    $('music-mini-next').addEventListener('click', nextTrack);
    $('music-volume').addEventListener('input', (event) => { if (window.EchoMusicRemote && window.EchoMusicRemote.isActive()) window.EchoMusicRemote.command('volume', { value: Number(event.target.value) }); else if (playerReady) player.setVolume(Number(event.target.value)); });
    $('music-seek').addEventListener('input', () => { seeking = true; });
    $('music-seek').addEventListener('change', (event) => { if (window.EchoMusicRemote && window.EchoMusicRemote.isActive()) window.EchoMusicRemote.command('seek', { seconds: (Number(event.target.value) / 1000) * Number($('music-duration').dataset.seconds || 0) }); else if (playerReady) player.seekTo((Number(event.target.value) / 1000) * player.getDuration(), true); seeking = false; });
    $('music-mini-seek').addEventListener('input', () => { seeking = true; });
    $('music-mini-seek').addEventListener('change', (event) => { if (window.EchoMusicRemote && window.EchoMusicRemote.isActive()) window.EchoMusicRemote.command('seek', { seconds: (Number(event.target.value) / 1000) * Number($('music-duration').dataset.seconds || 0) }); else if (playerReady) player.seekTo((Number(event.target.value) / 1000) * player.getDuration(), true); seeking = false; });
    playerTimer = window.setInterval(() => {
        if (!playerReady || seeking || (window.EchoMusicRemote && window.EchoMusicRemote.isActive())) return;
        const duration = Number(player.getDuration()) || 0; const current = Number(player.getCurrentTime()) || 0;
        const progress = duration > 0 ? String(Math.round((current / duration) * 1000)) : '0';
        $('music-elapsed').textContent = timeLabel(current);
        $('music-mini-elapsed').textContent = timeLabel(current);
        if (duration > 0) {
            $('music-seek').disabled = false; $('music-seek').value = progress; $('music-duration').textContent = timeLabel(duration);
            $('music-mini-seek').disabled = false; $('music-mini-seek').value = progress; $('music-mini-duration').textContent = timeLabel(duration);
        }
    }, 500);
    window.addEventListener('echo-music-state', (event) => {
        const state = event.detail;
        if (!state || !state.track) return;
        remoteVisualState = state;
        syncRemoteVisual(state);
        $('music-now-title').textContent = state.track.title || 'YouTube music video';
        $('music-now-artist').textContent = `${state.track.artist || 'YouTube creator'} · Playing in the ECHO player window.`;
        $('music-play-pause').textContent = state.playing ? '❚❚' : '▶';
        $('music-mini-toggle').textContent = state.playing ? '❚❚' : '▶';
        $('music-play-pause').setAttribute('aria-label', state.playing ? 'Pause' : 'Play');
        $('music-mini-toggle').setAttribute('aria-label', state.playing ? 'Pause' : 'Play');
        $('music-player-status').textContent = state.playing ? 'Video synced here; audio plays once in the ECHO player window.' : (state.status || 'Paused.');
        $('music-duration').dataset.seconds = String(Number(state.duration) || 0);
        $('music-elapsed').textContent = timeLabel(state.currentTime); $('music-mini-elapsed').textContent = timeLabel(state.currentTime);
        $('music-duration').textContent = timeLabel(state.duration); $('music-mini-duration').textContent = timeLabel(state.duration);
        const progress = state.duration > 0 ? String(Math.round((state.currentTime / state.duration) * 1000)) : '0';
        $('music-seek').value = progress; $('music-mini-seek').value = progress;
        $('music-seek').disabled = state.duration <= 0; $('music-mini-seek').disabled = state.duration <= 0;
    });
    function syncRemoteVisual(state) {
        if (!state || !state.track || !/^[A-Za-z0-9_-]{11}$/.test(String(state.track.id || ''))) return;
        if (!playerReady || !player || !window.EchoMusicRemote || !window.EchoMusicRemote.isActive()) return;
        player.mute();
        player.setVolume(0);
        const videoId = String(state.track.id);
        const startSeconds = Math.max(0, Number(state.currentTime) || 0);
        if (remoteVisualId !== videoId) {
            remoteVisualId = videoId;
            if (state.playing) player.loadVideoById({ videoId, startSeconds });
            else player.cueVideoById({ videoId, startSeconds });
            return;
        }
        const localTime = Number(player.getCurrentTime()) || 0;
        if (Math.abs(localTime - startSeconds) > 3) player.seekTo(startSeconds, true);
        if (state.playing) player.playVideo();
        else player.pauseVideo();
    }
    window.addEventListener('echo-music-stopped', () => {
        remoteVisualId = '';
        remoteVisualState = null;
        if (playerReady && player) {
            player.pauseVideo();
            player.unMute();
            player.setVolume(Number($('music-volume').value));
        }
    });
    window.addEventListener('pagehide', () => window.clearInterval(playerTimer), { once: true });
    loadYouTubeAPI();
    loadCollection('popular');
    loadCollection('favorites', 'music-favorites');
    loadCollection('recent', 'music-recent');
    loadSearchHistory();
})();
