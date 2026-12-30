document.addEventListener('DOMContentLoaded', () => {
    if (window.__ECHO_CHATBOT_INITIALIZED) return;
    const root = document.getElementById('echoChatbot');

    if (!root) return;
    window.__ECHO_CHATBOT_INITIALIZED = true;

    const win = document.getElementById('chatWindow');
    const open = document.getElementById('chatOpen');
    const close = document.getElementById('chatClose');
    const form = document.getElementById('chatForm');
    const input = document.getElementById('chatInput');
    const messages = document.getElementById('chatMessages');

    const endpoint = 'chatbot/chatbot-response.php';

    window.ECHOChat = {
        open: () => {
            win.classList.add('open');
            win.setAttribute('aria-hidden', 'false');
            input.focus();
        }
    };

    open.onclick = window.ECHOChat.open;

    close.onclick = () => {
        win.classList.remove('open');
        win.setAttribute('aria-hidden', 'true');
    };

    const add = (text, who) => {
        const d = document.createElement('div');
        d.className = 'chat-msg ' + who;
        d.textContent = text;
        messages.appendChild(d);
        messages.scrollTop = messages.scrollHeight;
    };

    const showWelcome = () => {
        messages.replaceChildren();

        add(
            "Hi! I'm ECHO. Ask me about your documents, uploads, search, summaries, or settings.",
            'bot'
        );
    };

    // Load previously saved conversations for the logged-in user.
    const loadHistory = async () => {
        try {
            const response = await fetch(endpoint, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded'
                },
                body: new URLSearchParams({
                    action: 'history',
                    csrf: window.ECHO_CSRF || ''
                })
            });

            if (!response.ok) return;

            const data = await response.json();

            if (!Array.isArray(data.history) || data.history.length === 0) {
                return;
            }

            messages.replaceChildren();

            data.history.forEach(item => {
                add(item.message || '', 'user');
                add(item.response || '', 'bot');
            });

        } catch (error) {
            console.error('ECHO history could not be loaded:', error);
        }
    };

    // Suggested questions.
    document.querySelectorAll('.chat-suggestions button').forEach(button => {
        button.onclick = () => {
            input.value = button.textContent.trim();
            form.requestSubmit();
        };
    });

    // Send a message and display the response.
    form.onsubmit = async event => {
        event.preventDefault();

        const msg = input.value.trim();

        if (!msg) return;

        add(msg, 'user');
        input.value = '';
        input.disabled = true;

        const loading = document.createElement('div');
        loading.className = 'chat-msg bot loading';
        loading.textContent = 'Thinking…';
        messages.appendChild(loading);
        messages.scrollTop = messages.scrollHeight;

        try {
            const response = await fetch(endpoint, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'Accept': 'application/x-ndjson'
                },
                body: new URLSearchParams({
                    message: msg,
                    csrf: window.ECHO_CSRF || ''
                })
            });

            const contentType = response.headers.get('content-type') || '';
            if (contentType.includes('application/x-ndjson') && response.body) {
                const reader = response.body.getReader();
                const decoder = new TextDecoder();
                let buffer = '';
                let answer = '';
                let streamError = '';
                const handleLine = line => {
                    if (!line.trim()) return;
                    try {
                        const event = JSON.parse(line);
                        if (event.token) {
                            answer += event.token;
                            loading.classList.remove('loading');
                            loading.textContent = answer;
                            messages.scrollTop = messages.scrollHeight;
                        }
                        if (event.error) streamError = event.error;
                    } catch (error) {
                        console.error('Invalid ECHO stream event:', error);
                    }
                };

                while (true) {
                    const { value, done } = await reader.read();
                    buffer += decoder.decode(value || new Uint8Array(), { stream: !done });
                    const lines = buffer.split('\n');
                    buffer = lines.pop() || '';
                    lines.forEach(handleLine);
                    if (done) break;
                }
                handleLine(buffer);
                if (!answer && streamError) {
                    loading.remove();
                    add(streamError, 'bot');
                } else if (!answer) {
                    loading.remove();
                    add('The assistant returned an empty response. Please try again.', 'bot');
                }
            } else {
                const data = await response.json();
                loading.remove();
                if (!response.ok) {
                    add(data.response || 'The request could not be completed.', 'bot');
                    return;
                }
                add(data.response || 'I could not answer that right now.', 'bot');
            }

        } catch (error) {
            loading.remove();

            add(
                'The assistant is temporarily unavailable. Please try again.',
                'bot'
            );

            console.error('ECHO request failed:', error);

        } finally {
            input.disabled = false;
            input.focus();
        }
    };

    // Restore history when the page opens.
    showWelcome();
    loadHistory();
});
