document.addEventListener('DOMContentLoaded', () => {
    const file = document.getElementById('documentFile');
    const zone = document.getElementById('dropzone');
    const name = document.getElementById('fileName');
    if (file && zone) {
        file.onchange = () => { name.textContent = file.files[0] ? file.files[0].name : ''; };
        ['dragover', 'dragenter'].forEach(eventName => zone.addEventListener(eventName, event => {
            event.preventDefault(); zone.classList.add('drag');
        }));
        ['dragleave', 'drop'].forEach(eventName => zone.addEventListener(eventName, event => {
            event.preventDefault(); zone.classList.remove('drag');
        }));
        zone.addEventListener('drop', event => {
            if (event.dataTransfer.files.length) {
                file.files = event.dataTransfer.files;
                file.dispatchEvent(new Event('change'));
            }
        });
    }

    const consent = document.getElementById('hostedAIConsent');
    const summaryConsent = document.getElementById('summaryAIConsent');
    const summaryProvider = document.getElementById('summaryProvider');
    const summaryConsentText = document.getElementById('summaryConsentText');
    const summaryProviderNotice = document.getElementById('summaryProviderNotice');
    const updateSummaryProviderCopy = () => {
        const provider = summaryProvider ? summaryProvider.value : 'extractive';
        const extractive = provider === 'extractive';
        const localAI = provider === 'ollama';
        if (summaryConsentText) {
            summaryConsentText.textContent = extractive
                ? 'I understand this summary uses local extractive processing and sends no document text to an AI provider.'
                : localAI
                ? 'I understand this document will be processed by the local Ollama service on this ECHO server.'
                : 'I understand and allow this document text to be sent to Groq for this request.';
        }
        if (summaryProviderNotice) {
            summaryProviderNotice.textContent = extractive
                ? 'Local extractive processing ranks and selects sentences on this ECHO server. No AI model or external API is used.'
                : localAI
                ? 'Ollama processes extracted document text locally on this ECHO server. It is not sent to a hosted AI provider.'
                : 'Groq sends extracted document text to an external hosted AI provider.';
        }
        const language = document.getElementById('summaryLanguage');
        if (language) language.disabled = extractive;
    };
    if (summaryProvider) {
        summaryProvider.addEventListener('change', updateSummaryProviderCopy);
        updateSummaryProviderCopy();
        summaryProvider.addEventListener('change', () => {
            const button = document.getElementById('generateSummary');
            const key = `echo-local-summary:${button ? button.dataset.id : ''}`;
            if (button && summaryProvider.value === 'ollama' && localStorage.getItem(key)) {
                button.textContent = 'Resume local summary';
            } else if (button) {
                button.textContent = '✨ Generate Summary';
            }
        });
    }
    const summaryButton = document.getElementById('generateSummary');
    if (summaryButton) summaryButton.addEventListener('click', async () => {
        const status = document.getElementById('summaryStatus');
        if (!summaryConsent.checked) { status.textContent = 'Please confirm the selected summary provider before continuing.'; summaryConsent.focus(); return; }
        const provider = summaryProvider ? summaryProvider.value : 'extractive';
        const ollamaProvider = provider === 'ollama';
        const extractiveProvider = provider === 'extractive';
        const jobStorageKey = `echo-local-summary:${summaryButton.dataset.id}`;
        status.textContent = ollamaProvider
            ? 'Extracting text if needed, then summarizing locally with Ollama…'
            : extractiveProvider
                ? 'Extracting text if needed, then building a local summary without AI…'
                : 'Extracting text if needed, then requesting a hosted summary…';
        summaryButton.disabled = true;
        const summaryBox = document.getElementById('summaryContent');
        const conclusionBox = document.getElementById('conclusionContent');
        const showSavedProgress = data => {
            if (data && data.done) {
                summaryBox.textContent = data.summary || 'No step summaries were returned.';
                conclusionBox.textContent = data.conclusion || 'No final conclusion was returned.';
                summaryBox.classList.remove('summary-progress');
                conclusionBox.classList.remove('summary-progress');
            } else if (data && data.partial_summary) {
                summaryBox.textContent = data.partial_summary;
                summaryBox.classList.add('summary-progress');
                conclusionBox.textContent = 'The final conclusion will appear after all sections are processed.';
                conclusionBox.classList.add('summary-progress');
            } else if (data && data.progress) {
                const { phase, chunks_completed: completed = 0, chunks_total: total = 0 } = data.progress;
                const label = phase === 'chunks' ? `Summarizing section ${Math.min(completed + 1, total)} of ${total}`
                    : phase === 'combine' ? 'Combining saved section notes'
                        : phase === 'final' ? 'Preparing the final summary'
                            : phase === 'persist' ? 'Saving the completed summary' : 'Processing local summary';
                summaryBox.textContent = `${label}… Progress is saved between steps.`;
                summaryBox.classList.add('summary-progress');
                conclusionBox.textContent = 'The final conclusion will appear after all sections are processed.';
                conclusionBox.classList.add('summary-progress');
            }
            summaryBox.style.whiteSpace = 'pre-wrap';
            conclusionBox.style.whiteSpace = 'pre-wrap';
        };
        const makeSummaryRequest = async (action, jobId = '', requestId = '') => {
            const form = new FormData();
            form.append('id', summaryButton.dataset.id);
            form.append('csrf', window.ECHO_CSRF || '');
            form.append('hosted_consent', '1');
            form.append('provider', provider);
            form.append('length', document.getElementById('summaryLength').value);
            form.append('language', document.getElementById('summaryLanguage').value);
            if (ollamaProvider) form.append('action', action);
            if (jobId) form.append('job_id', jobId);
            if (requestId) form.append('request_id', requestId);
            const response = await fetch('ai/summarize.php', { method: 'POST', body: form });
            const contentType = (response.headers.get('content-type') || '').toLowerCase();
            let redirectedToLogin = false;
            if (response.redirected) {
                try {
                    redirectedToLogin = new URL(response.url, window.location.href).pathname.toLowerCase().endsWith('/login.php');
                } catch (error) {
                    redirectedToLogin = false;
                }
            }
            if (response.status === 401 || redirectedToLogin) {
                const error = new Error('Your sign-in session has expired. Please sign in again. Saved summary progress has not been cleared; return to this document and resume if it is still available.');
                error.status = 401;
                throw error;
            }
            if (!contentType.includes('application/json')) {
                const error = new Error('The server returned an unexpected response. Saved summary progress has not been cleared. Please check your sign-in session and try again.');
                error.status = response.status;
                throw error;
            }
            const data = await response.json();
            if (!response.ok || !data.ok) {
                const error = new Error(data.message || `Summary unavailable (HTTP ${response.status}).`);
                error.status = response.status;
                throw error;
            }
            return data;
        };
        try {
            let data;
            if (ollamaProvider) {
                let jobId = localStorage.getItem(jobStorageKey) || '';
                if (jobId) {
                    try {
                        data = await makeSummaryRequest('status', jobId);
                        showSavedProgress(data);
                        if (data.done) {
                            localStorage.removeItem(jobStorageKey);
                            status.textContent = 'Summary generated.';
                            return;
                        }
                        if (data.progress && data.progress.state === 'failed') {
                            data = await makeSummaryRequest('retry', jobId);
                        }
                    } catch (error) {
                        if (error.status === 410) {
                            localStorage.removeItem(jobStorageKey);
                            throw error;
                        }
                        if (error.status !== 404) throw error;
                        localStorage.removeItem(jobStorageKey);
                        throw new Error('Saved local summary progress is no longer available. Click Generate Summary to start again.');
                    }
                }
                if (!jobId) {
                    data = await makeSummaryRequest('start');
                    jobId = data.job_id;
                    if (!jobId) throw new Error('The local summary job could not be started.');
                    localStorage.setItem(jobStorageKey, jobId);
                }
                while (true) {
                    showSavedProgress(data);
                    const progress = data.progress || {};
                    const stage = progress.phase === 'chunks'
                        ? `Summarizing document section ${progress.chunks_completed + 1} of ${progress.chunks_total}`
                        : progress.phase === 'combine' ? 'Combining section summaries'
                            : progress.phase === 'final' ? 'Preparing the final summary'
                                : progress.phase === 'persist' ? 'Saving the completed summary'
                                    : 'Processing local summary';
                    status.textContent = `${stage}. Progress is saved between steps.`;
                    if (data.done) break;
                    const requestId = Array.from(crypto.getRandomValues(new Uint8Array(16)), value => value.toString(16).padStart(2, '0')).join('');
                    data = await makeSummaryRequest('advance', jobId, requestId);
                    if (data.message === 'A local summary step is still processing. Please wait.') {
                        await new Promise(resolve => setTimeout(resolve, 2000));
                    }
                    showSavedProgress(data);
                    if (data.done) break;
                }
                localStorage.removeItem(jobStorageKey);
            } else {
                if (extractiveProvider) {
                    summaryBox.textContent = 'Building a local extractive summary…';
                    summaryBox.classList.add('summary-progress');
                    summaryBox.style.whiteSpace = 'pre-wrap';
                }
                data = await makeSummaryRequest('');
            }
            summaryBox.textContent = data.summary || 'No step summaries were returned.';
            conclusionBox.textContent = data.conclusion || 'No final conclusion was returned.';
            summaryBox.classList.remove('summary-progress');
            conclusionBox.classList.remove('summary-progress');
            summaryBox.style.whiteSpace = 'pre-wrap';
            conclusionBox.style.whiteSpace = 'pre-wrap';
            status.textContent = 'Summary generated.';
        } catch (error) {
            status.textContent = error.message || 'Summary request failed.';
        } finally {
            if (ollamaProvider && localStorage.getItem(jobStorageKey)) summaryButton.textContent = 'Resume local summary';
            else summaryButton.textContent = '✨ Generate Summary';
            summaryButton.disabled = false;
        }
    });

    const askButton = document.getElementById('askDocumentButton');
    if (askButton) askButton.addEventListener('click', async () => {
        const status = document.getElementById('askDocumentStatus');
        const question = document.getElementById('documentQuestion').value.trim();
        if (!consent.checked) { status.textContent = 'Please confirm hosted processing before continuing.'; consent.focus(); return; }
        if (!question) { status.textContent = 'Enter a question about this document.'; return; }
        status.textContent = 'Finding relevant passages and preparing an answer…';
        askButton.disabled = true;
        document.getElementById('documentAnswer').textContent = '';
        const sources = document.getElementById('documentSources');
        sources.replaceChildren();
        try {
            const form = new FormData();
            form.append('id', askButton.dataset.id);
            form.append('question', question);
            form.append('csrf', window.ECHO_CSRF || '');
            form.append('hosted_consent', '1');
            const response = await fetch('ai/ask-document.php', { method: 'POST', body: form });
            const data = await response.json();
            if (!response.ok || !data.ok) throw new Error(data.message || `Question request unavailable (HTTP ${response.status}).`);
            document.getElementById('documentAnswer').textContent = data.answer;
            (data.sources || []).forEach(source => {
                const block = document.createElement('blockquote');
                const label = document.createElement('strong');
                label.textContent = source.source;
                const excerpt = document.createElement('p');
                excerpt.textContent = source.text;
                block.append(label, excerpt);
                sources.append(block);
            });
            status.textContent = 'Answer based on the excerpts shown below.';
        } catch (error) {
            status.textContent = error.message || 'Question request failed.';
        } finally { askButton.disabled = false; }
    });
});
