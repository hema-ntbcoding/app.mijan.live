const MODEL_STORAGE_KEY = 'mijan:ai:model';
const PROMPT_POSITION_KEY = 'mijan:ai:prompt-position';
const MASCOT_POSITION_KEY = 'mijan:ai:mascot-position';
const MOBILE_BREAKPOINT = 640;
const MAX_TEXTAREA_HEIGHT = 118;
const MODEL_NAMES = {
    auto: 'Auto',
    deepseek: 'DeepSeek',
    gemini: 'Gemini',
    chatgpt: 'ChatGPT',
    claude: 'Claude',
};

/**
 * Mijan AI — floating mascot + Magic Prompt Box shell.
 *
 * Step 1 owns the complete UI/UX (open/close, drag, model picker, context chips, suggestions,
 * composer, mascot expressions + cursor tracking). The model gateway hook can later replace
 * `requestReply()` without touching the visual layer.
 */
export class MagicPromptBox {
    constructor(workspace) {
        this.workspace = workspace;
        this.root = workspace?.root;
        this.layer = this.root?.querySelector('[data-ai-layer]');
        this.mascot = this.layer?.querySelector('[data-ai-mascot]');
        this.mascotFace = this.layer?.querySelector('.ai-mascot__face');
        this.panel = this.layer?.querySelector('[data-ai-prompt]');
        this.header = this.layer?.querySelector('[data-ai-drag]');
        this.avatar = this.layer?.querySelector('[data-ai-avatar]');
        this.statusEl = this.layer?.querySelector('[data-ai-status]');
        this.messagesEl = this.layer?.querySelector('[data-ai-messages]');
        this.welcomeEl = this.layer?.querySelector('[data-ai-welcome]');
        this.input = this.layer?.querySelector('[data-ai-input]');
        this.form = this.layer?.querySelector('[data-ai-form]');
        this.sendBtn = this.layer?.querySelector('[data-ai-send]');
        this.stopBtn = this.layer?.querySelector('[data-ai-stop]');
        this.closeBtn = this.layer?.querySelector('[data-ai-close]');
        this.resetBtn = this.layer?.querySelector('[data-ai-reset]');
        this.modelWrap = this.layer?.querySelector('[data-ai-model]');
        this.modelTrigger = this.layer?.querySelector('[data-ai-model-trigger]');
        this.modelLabel = this.layer?.querySelector('[data-ai-model-label]');
        this.modelMenu = this.layer?.querySelector('[data-ai-model-menu]');
        this.modelOptions = [...(this.layer?.querySelectorAll('[data-ai-model-option]') || [])];
        this.symbolLabelEl = this.layer?.querySelector('[data-ai-context-symbol-label]');
        this.timeframeLabelEl = this.layer?.querySelector('[data-ai-context-timeframe-label]');

        this.isOpen = false;
        this.thinking = false;
        this.typingTimer = null;
        this.stateResetTimer = null;
        this.typingEl = null;
        this.model = 'auto';
        this.lookFrame = null;
        this.pendingLook = null;
        this.mascotDrag = null;
        this.panelDrag = null;
        this.suppressMascotClick = false;
        this.resizeFrame = null;
        this.reactTimer = null;
        this.lastPointer = null;
        this.hoveringMascot = false;

        if (!this.layer || !this.mascot || !this.panel) {
            return;
        }

        this.loadModel();
        this.bind();
        this.syncModelUI();
        this.syncContext();
        this.syncComposer();
    }

    // ---------------------------------------------------------------- storage helpers

    readStore(key) {
        try {
            const raw = JSON.parse(window.localStorage.getItem(key) || 'null');

            return raw && typeof raw === 'object' ? raw : null;
        } catch (error) {
            return null;
        }
    }

    writeStore(key, value) {
        try {
            window.localStorage.setItem(key, JSON.stringify(value));
        } catch (error) {
            // Storage unavailable — UI still works for this session.
        }
    }

    loadModel() {
        try {
            const saved = window.localStorage.getItem(MODEL_STORAGE_KEY);

            if (saved && MODEL_NAMES[saved]) {
                this.model = saved;
            }
        } catch (error) {
            // Keep Auto.
        }
    }

    // ---------------------------------------------------------------- events

    bind() {
        this.onMascotClick = (event) => {
            if (this.suppressMascotClick) {
                event.preventDefault();

                return;
            }

            this.toggle();
        };
        this.mascot.addEventListener('click', this.onMascotClick);
        this.mascot.addEventListener('pointerdown', (event) => this.startMascotDrag(event));

        this.header?.addEventListener('pointerdown', (event) => this.startPanelDrag(event));
        this.closeBtn?.addEventListener('click', () => this.close({ focusMascot: true }));
        this.resetBtn?.addEventListener('click', () => this.resetConversation());

        this.modelTrigger?.addEventListener('click', () => this.toggleModelMenu());
        this.modelOptions.forEach((option) => {
            option.addEventListener('click', () => this.selectModel(option.dataset.aiModelOption));
        });
        this.onDocPointerDown = (event) => {
            if (!this.modelMenu || this.modelMenu.hidden) {
                return;
            }

            if (this.modelWrap?.contains(event.target)) {
                return;
            }

            this.closeModelMenu();
        };
        document.addEventListener('pointerdown', this.onDocPointerDown, true);

        this.form?.addEventListener('submit', (event) => this.handleSubmit(event));
        this.input?.addEventListener('input', () => {
            this.resizeInput();
            this.syncComposer();
        });
        this.input?.addEventListener('keydown', (event) => this.handleInputKeydown(event));
        this.input?.addEventListener('focus', () => {
            if (!this.thinking) {
                this.setMascotState('listening');
                this.setStatus('Listening…');
            }
        });
        this.input?.addEventListener('blur', () => {
            if (!this.thinking && !this.isReactiveState(this.mascot?.dataset.state)) {
                this.setMascotState('idle');
                this.setStatus('Chart copilot · built-in tools');
            }
        });
        this.stopBtn?.addEventListener('click', () => this.stopThinking());
        this.messagesEl?.addEventListener('click', (event) => {
            const suggestion = event.target.closest?.('[data-ai-suggestion]');

            if (!suggestion || !this.isOpen) {
                return;
            }

            this.input.value = suggestion.dataset.aiSuggestion || '';
            this.resizeInput();
            this.syncComposer();
            this.input.focus({ preventScroll: true });
            this.setMascotState('listening');
        });

        this.onKeydown = (event) => this.handleGlobalKeydown(event);
        document.addEventListener('keydown', this.onKeydown, true);

        this.onPointerMove = (event) => this.scheduleEyeLook(event.clientX, event.clientY);
        window.addEventListener('pointermove', this.onPointerMove, { passive: true });

        this.onMascotEnter = () => {
            this.hoveringMascot = true;

            if (this.isLockedState()) {
                return;
            }

            this.setMascotState('happy');
            this.setStatus('Hi! Need a hand?');
            this.clearReactTimer();
        };
        this.onMascotLeave = () => {
            this.hoveringMascot = false;

            if (this.isLockedState()) {
                return;
            }

            this.scheduleReactiveIdle(280);
        };
        this.mascot.addEventListener('pointerenter', this.onMascotEnter);
        this.mascot.addEventListener('pointerleave', this.onMascotLeave);

        this.onResize = () => {
            if (this.resizeFrame !== null) {
                return;
            }

            this.resizeFrame = window.requestAnimationFrame(() => {
                this.resizeFrame = null;
                this.handleResize();
            });
        };
        window.addEventListener('resize', this.onResize);

        this.resizeObserver = new ResizeObserver(() => this.clampInlinePositions());
        this.resizeObserver.observe(this.layer);
    }

    handleGlobalKeydown(event) {
        if (event.key === 'Escape') {
            if (this.modelMenu && !this.modelMenu.hidden) {
                event.preventDefault();
                event.stopPropagation();
                this.closeModelMenu();
                this.modelTrigger?.focus({ preventScroll: true });

                return;
            }

            if (this.isOpen) {
                event.preventDefault();
                event.stopPropagation();
                this.close({ focusMascot: true });

                return;
            }
        }

        if (event.altKey && !event.ctrlKey && !event.metaKey && String(event.key).toLowerCase() === 'a') {
            const target = event.target;
            const editable = target instanceof HTMLElement && target.matches('input, textarea, select, [contenteditable="true"]');

            if (editable) {
                return;
            }

            event.preventDefault();
            this.toggle();

            if (this.isOpen) {
                window.requestAnimationFrame(() => this.input?.focus({ preventScroll: true }));
            }
        }
    }

    handleInputKeydown(event) {
        if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
            event.preventDefault();
            this.form?.requestSubmit();
        }
    }

    // ---------------------------------------------------------------- open / close

    toggle() {
        if (this.isOpen) {
            this.close({ focusMascot: true });
        } else {
            this.open();
        }
    }

    open() {
        if (!this.panel) {
            return;
        }

        this.panel.hidden = false;
        this.isOpen = true;
        this.mascot.setAttribute('aria-expanded', 'true');
        this.layer.classList.add('is-prompt-open');
        this.syncContext();
        this.applyPromptPosition();
        this.setMascotState('listening');
        this.setStatus('Chart copilot · ready');

        if (!this.isMobile()) {
            window.requestAnimationFrame(() => this.input?.focus({ preventScroll: true }));
        }
    }

    close({ focusMascot = false } = {}) {
        if (!this.panel) {
            return;
        }

        this.stopThinking({ silent: true });
        this.closeModelMenu();
        this.panel.hidden = true;
        this.isOpen = false;
        this.mascot.setAttribute('aria-expanded', 'false');
        this.layer.classList.remove('is-prompt-open');
        this.setMascotState('idle');
        this.setStatus('Chart copilot · built-in tools');

        if (focusMascot) {
            this.mascot.focus({ preventScroll: true });
        }
    }

    // ---------------------------------------------------------------- model picker

    toggleModelMenu() {
        if (!this.modelMenu) {
            return;
        }

        if (this.modelMenu.hidden) {
            this.openModelMenu();
        } else {
            this.closeModelMenu();
        }
    }

    openModelMenu() {
        if (!this.modelMenu) {
            return;
        }

        this.modelMenu.hidden = false;
        this.modelTrigger?.setAttribute('aria-expanded', 'true');
        this.modelWrap?.classList.add('is-open');
    }

    closeModelMenu() {
        if (!this.modelMenu) {
            return;
        }

        this.modelMenu.hidden = true;
        this.modelTrigger?.setAttribute('aria-expanded', 'false');
        this.modelWrap?.classList.remove('is-open');
    }

    selectModel(id) {
        if (!MODEL_NAMES[id]) {
            return;
        }

        this.model = id;

        try {
            window.localStorage.setItem(MODEL_STORAGE_KEY, id);
        } catch (error) {
            // Keep for this session.
        }

        this.syncModelUI();
        this.closeModelMenu();
        this.modelTrigger?.focus({ preventScroll: true });
    }

    syncModelUI() {
        const name = MODEL_NAMES[this.model] || 'Auto';

        if (this.modelLabel) {
            this.modelLabel.textContent = name;
        }

        this.modelTrigger?.setAttribute('aria-label', `AI model: ${name}`);
        this.modelOptions.forEach((option) => {
            option.setAttribute('aria-selected', option.dataset.aiModelOption === this.model ? 'true' : 'false');
        });
    }

    // ---------------------------------------------------------------- context + mascot state

    syncContext() {
        if (!this.workspace || !this.symbolLabelEl) {
            return;
        }

        const entries = [...(this.workspace.config?.symbols || []), ...(this.workspace.config?.datasets || [])];
        const meta = this.workspace.instrumentMeta?.key === this.workspace.instrument
            ? this.workspace.instrumentMeta
            : entries.find((entry) => entry.key === this.workspace.instrument);
        let symbol = meta?.code || '';

        if (!symbol && this.workspace.instrument) {
            symbol = String(this.workspace.instrument).replace(/^(symbol|dataset):/, '#');
        }

        this.symbolLabelEl.textContent = symbol || '—';
        this.timeframeLabelEl && (this.timeframeLabelEl.textContent = this.workspace.timeframe || '—');
    }

    setMascotState(state) {
        this.mascot.dataset.state = state;

        if (this.avatar) {
            this.avatar.dataset.state = state;
        }

        if (!this.isReactiveState(state)) {
            this.clearReactTimer();
        }
    }

    isReactiveState(state) {
        return ['curious', 'focused', 'happy', 'excited'].includes(state);
    }

    isLockedState() {
        return ['thinking', 'error'].includes(this.mascot?.dataset.state);
    }

    restoreBaseState() {
        if (this.isLockedState()) {
            return;
        }

        if (this.hoveringMascot) {
            this.setMascotState('happy');
            this.setStatus('Hi! Need a hand?');

            return;
        }

        const listening = this.isOpen && document.activeElement === this.input;
        this.setMascotState(listening ? 'listening' : 'idle');
        this.setStatus(listening ? 'Listening…' : 'Chart copilot · built-in tools');
    }

    clearReactTimer() {
        if (this.reactTimer) {
            clearTimeout(this.reactTimer);
            this.reactTimer = null;
        }
    }

    scheduleReactiveIdle(delay = 1400) {
        this.clearReactTimer();
        this.reactTimer = window.setTimeout(() => {
            this.reactTimer = null;

            if (this.isLockedState() || this.hoveringMascot) {
                return;
            }

            this.restoreBaseState();
        }, delay);
    }

    setStatus(text) {
        if (this.statusEl) {
            this.statusEl.textContent = text;
        }
    }

    // ---------------------------------------------------------------- eye tracking + cursor expressions

    scheduleEyeLook(clientX, clientY) {
        if (!this.mascotFace) {
            return;
        }

        this.pendingLook = { x: clientX, y: clientY };

        if (this.lookFrame !== null) {
            return;
        }

        this.lookFrame = window.requestAnimationFrame(() => {
            this.lookFrame = null;

            if (!this.pendingLook) {
                return;
            }

            const { x, y } = this.pendingLook;
            this.pendingLook = null;
            this.applyEyeLook(x, y);
        });
    }

    applyEyeLook(clientX, clientY) {
        const rect = this.mascot.getBoundingClientRect();

        if (!rect.width || !rect.height) {
            return;
        }

        const now = performance.now();
        let speed = 0;

        if (this.lastPointer) {
            const dt = now - this.lastPointer.t;

            if (dt > 0) {
                speed = Math.hypot(clientX - this.lastPointer.x, clientY - this.lastPointer.y) / dt;
            }
        }

        this.lastPointer = { x: clientX, y: clientY, t: now };

        const cx = rect.left + rect.width / 2;
        const cy = rect.top + rect.height * 0.48;
        const dx = clientX - cx;
        const dy = clientY - cy;
        const distance = Math.hypot(dx, dy);
        const nx = distance > 0 ? dx / distance : 0;
        const ny = distance > 0 ? dy / distance : 0;
        const strength = Math.min(1, distance / 110);
        const maxShift = 2.1;
        const px = nx * maxShift * strength;
        const py = ny * maxShift * strength;

        this.mascotFace.style.setProperty('--ai-look-x', `${px.toFixed(2)}px`);
        this.mascotFace.style.setProperty('--ai-look-y', `${py.toFixed(2)}px`);
        this.mascotFace.style.setProperty('--ai-tilt', `${(nx * 4.2).toFixed(2)}deg`);
        this.mascotFace.style.setProperty('--ai-face-x', `${(nx * 0.9 * strength).toFixed(2)}px`);
        this.mascotFace.style.setProperty('--ai-face-y', `${(ny * 0.7 * strength).toFixed(2)}px`);

        this.reactToPointer({ nx, ny, distance, speed, rect });
    }

    reactToPointer({ nx, ny, distance, speed, rect }) {
        if (this.isLockedState()) {
            return;
        }

        if (this.hoveringMascot) {
            this.setMascotState('happy');
            this.setStatus('Hi! Need a hand?');
            this.clearReactTimer();

            return;
        }

        let next = 'curious';
        const overMascot = distance <= Math.max(38, rect.width * 0.95);
        const nearMascot = distance <= Math.max(105, rect.width * 2.35);

        if (overMascot) {
            next = 'happy';
        } else if (speed >= 0.85) {
            next = 'excited';
        } else if (nearMascot) {
            next = 'happy';
        } else if (ny > 0.38) {
            next = 'focused';
        } else if (ny < -0.24 || Math.abs(nx) > 0.35) {
            next = 'curious';
        }

        if (this.mascot.dataset.state !== next) {
            this.setMascotState(next);

            const statuses = {
                curious: 'Curious…',
                focused: 'Focused',
                happy: 'Hi! Need a hand?',
                excited: 'Ooh, let’s mark it!',
            };
            this.setStatus(statuses[next] || 'Chart copilot · built-in tools');
        }

        this.scheduleReactiveIdle(1400);
    }

    // ---------------------------------------------------------------- composer + mock conversation

    syncComposer() {
        if (!this.input) {
            return;
        }

        const hasText = this.input.value.trim().length > 0;
        const showStop = this.thinking;

        if (this.sendBtn) {
            this.sendBtn.disabled = !hasText || this.thinking;
            this.sendBtn.hidden = showStop;
            this.sendBtn.classList.toggle('is-ready', hasText && !this.thinking);
        }

        if (this.stopBtn) {
            this.stopBtn.hidden = !showStop;
        }
    }

    resizeInput() {
        if (!this.input) {
            return;
        }

        this.input.style.height = 'auto';
        this.input.style.height = `${Math.min(this.input.scrollHeight, MAX_TEXTAREA_HEIGHT)}px`;
        this.input.style.overflowY = this.input.scrollHeight > MAX_TEXTAREA_HEIGHT ? 'auto' : 'hidden';
    }

    handleSubmit(event) {
        event.preventDefault();

        if (this.thinking || !this.input) {
            return;
        }

        const prompt = this.input.value.trim();

        if (!prompt) {
            return;
        }

        this.input.value = '';
        this.resizeInput();
        this.hideWelcome();
        this.appendMessage('user', prompt);
        this.beginThinking();
        this.syncComposer();
        this.requestReply(prompt);
    }

    /**
     * Placeholder responder for the UI shell. Step 2 will replace this with the model gateway
     * (streaming response + tool/action routing).
     */
    requestReply(prompt) {
        const delay = 760 + Math.min(900, prompt.length * 12);

        this.typingTimer = window.setTimeout(() => {
            this.typingTimer = null;
            this.finishReply();
        }, delay);
    }

    finishReply() {
        this.thinking = false;
        this.typingEl?.remove();
        this.typingEl = null;
        this.appendMessage(
            'assistant',
            'Magic Prompt Box is ready ✨ AI gateway next step me connect hoga — phir main FVG zones, candle patterns aur chart markings aapke built-in tools se directly place kar paunga.'
        );
        this.setMascotState('success');
        this.setStatus('Ready for the next command');
        this.syncComposer();
        clearTimeout(this.stateResetTimer);
        this.stateResetTimer = window.setTimeout(() => {
            this.stateResetTimer = null;

            if (!this.thinking) {
                this.restoreBaseState();
            }
        }, 1800);
    }

    beginThinking() {
        clearTimeout(this.typingTimer);
        clearTimeout(this.stateResetTimer);
        this.stopThinking({ silent: true });
        this.thinking = true;
        this.setMascotState('thinking');
        this.setStatus('Thinking…');
        this.typingEl = document.createElement('div');
        this.typingEl.className = 'ai-msg ai-msg--assistant ai-msg--typing';
        this.typingEl.innerHTML = '<span class="ai-msg__avatar" aria-hidden="true">✦</span><span class="ai-msg__bubble"><span class="ai-typing-dots"><i></i><i></i><i></i></span></span>';
        this.messagesEl?.append(this.typingEl);
        this.scrollMessagesToBottom();
    }

    stopThinking({ silent = false } = {}) {
        if (this.typingTimer) {
            clearTimeout(this.typingTimer);
            this.typingTimer = null;
        }

        this.typingEl?.remove();
        this.typingEl = null;
        const wasThinking = this.thinking;
        this.thinking = false;

        if (!silent && wasThinking) {
            this.appendMessage('assistant', 'Stopped.');
            this.setMascotState(this.isOpen ? 'listening' : 'idle');
            this.setStatus('Chart copilot · ready');
        }

        this.syncComposer();
    }

    hideWelcome() {
        if (this.welcomeEl) {
            this.welcomeEl.hidden = true;
        }
    }

    appendMessage(role, text) {
        if (!this.messagesEl) {
            return;
        }

        const row = document.createElement('div');
        row.className = `ai-msg ai-msg--${role}`;

        if (role === 'assistant') {
            const avatar = document.createElement('span');
            avatar.className = 'ai-msg__avatar';
            avatar.setAttribute('aria-hidden', 'true');
            avatar.textContent = '✦';
            row.append(avatar);
        }

        const bubble = document.createElement('span');
        bubble.className = 'ai-msg__bubble';
        bubble.textContent = text;
        row.append(bubble);
        this.messagesEl.append(row);
        this.scrollMessagesToBottom();
    }

    scrollMessagesToBottom() {
        if (!this.messagesEl) {
            return;
        }

        window.requestAnimationFrame(() => {
            if (this.messagesEl) {
                this.messagesEl.scrollTop = this.messagesEl.scrollHeight;
            }
        });
    }

    resetConversation() {
        this.stopThinking({ silent: true });
        clearTimeout(this.stateResetTimer);
        this.stateResetTimer = null;
        this.messagesEl?.querySelectorAll('.ai-msg').forEach((el) => el.remove());

        if (this.welcomeEl) {
            this.welcomeEl.hidden = false;
        }

        if (this.input) {
            this.input.value = '';
            this.resizeInput();
        }

        this.syncComposer();
        this.setMascotState(this.isOpen ? 'listening' : 'idle');
        this.setStatus('Chart copilot · built-in tools');

        if (this.messagesEl) {
            this.messagesEl.scrollTop = 0;
        }

        if (this.isOpen && !this.isMobile()) {
            this.input?.focus({ preventScroll: true });
        }
    }

    // ---------------------------------------------------------------- positioning / drag

    isMobile() {
        return window.innerWidth < MOBILE_BREAKPOINT;
    }

    clamp(value, min, max) {
        return Math.min(Math.max(value, min), max);
    }

    clearPanelInlinePosition() {
        if (!this.panel) {
            return;
        }

        this.panel.style.left = '';
        this.panel.style.top = '';
        this.panel.style.right = '';
        this.panel.style.bottom = '';
    }

    positionPrompt(left, top) {
        if (!this.panel) {
            return null;
        }

        const maxLeft = Math.max(0, this.layer.clientWidth - this.panel.offsetWidth);
        const maxTop = Math.max(0, this.layer.clientHeight - this.panel.offsetHeight);
        const x = this.clamp(left, 0, maxLeft);
        const y = this.clamp(top, 0, maxTop);

        this.panel.style.left = `${x}px`;
        this.panel.style.top = `${y}px`;
        this.panel.style.right = 'auto';
        this.panel.style.bottom = 'auto';

        return { left: x, top: y };
    }

    applyPromptPosition() {
        if (!this.panel) {
            return;
        }

        if (this.isMobile()) {
            this.clearPanelInlinePosition();

            return;
        }

        const saved = this.readStore(PROMPT_POSITION_KEY);

        if (saved && Number.isFinite(saved.left) && Number.isFinite(saved.top)) {
            this.positionPrompt(saved.left, saved.top);
        } else {
            this.clearPanelInlinePosition();
        }
    }

    positionMascot(left, top) {
        if (!this.mascot) {
            return null;
        }

        const maxLeft = Math.max(0, this.layer.clientWidth - this.mascot.offsetWidth);
        const maxTop = Math.max(0, this.layer.clientHeight - this.mascot.offsetHeight);
        const x = this.clamp(left, 0, maxLeft);
        const y = this.clamp(top, 0, maxTop);

        this.mascot.style.left = `${x}px`;
        this.mascot.style.top = `${y}px`;
        this.mascot.style.right = 'auto';
        this.mascot.style.bottom = 'auto';

        return { left: x, top: y };
    }

    applyMascotPosition() {
        const saved = this.readStore(MASCOT_POSITION_KEY);

        if (saved && Number.isFinite(saved.left) && Number.isFinite(saved.top)) {
            this.positionMascot(saved.left, saved.top);
        } else {
            this.mascot.style.left = '';
            this.mascot.style.top = '';
            this.mascot.style.right = '';
            this.mascot.style.bottom = '';
        }
    }

    clampInlinePositions() {
        if (!this.layer) {
            return;
        }

        if (this.panel && this.isOpen && !this.isMobile()) {
            const left = Number.parseFloat(this.panel.style.left);
            const top = Number.parseFloat(this.panel.style.top);

            if (Number.isFinite(left) && Number.isFinite(top)) {
                const pos = this.positionPrompt(left, top);
                const saved = this.readStore(PROMPT_POSITION_KEY);

                if (saved && pos) {
                    this.writeStore(PROMPT_POSITION_KEY, pos);
                }
            }
        }

        if (this.mascot) {
            const left = Number.parseFloat(this.mascot.style.left);
            const top = Number.parseFloat(this.mascot.style.top);

            if (Number.isFinite(left) && Number.isFinite(top)) {
                const pos = this.positionMascot(left, top);
                const saved = this.readStore(MASCOT_POSITION_KEY);

                if (saved && pos) {
                    this.writeStore(MASCOT_POSITION_KEY, pos);
                }
            }
        }
    }

    handleResize() {
        if (!this.layer) {
            return;
        }

        if (this.isMobile()) {
            this.clearPanelInlinePosition();
        } else if (this.isOpen) {
            this.applyPromptPosition();
        }

        this.applyMascotPosition();
    }

    startPanelDrag(event) {
        if (this.isMobile() || !this.panel || (event.pointerType === 'mouse' && event.button !== 0)) {
            return;
        }

        if (event.target.closest?.('button, [data-ai-model-menu]')) {
            return;
        }

        const panelRect = this.panel.getBoundingClientRect();
        const layerRect = this.layer.getBoundingClientRect();

        this.panelDrag = {
            pointerId: event.pointerId,
            startX: event.clientX,
            startY: event.clientY,
            left: panelRect.left - layerRect.left,
            top: panelRect.top - layerRect.top,
            last: null,
        };

        this.panel.style.left = `${this.panelDrag.left}px`;
        this.panel.style.top = `${this.panelDrag.top}px`;
        this.panel.style.right = 'auto';
        this.panel.style.bottom = 'auto';
        this.panel.classList.add('is-dragging');
        this.layer.classList.add('is-dragging');

        const onMove = (moveEvent) => {
            if (!this.panelDrag || moveEvent.pointerId !== this.panelDrag.pointerId) {
                return;
            }

            const dx = moveEvent.clientX - this.panelDrag.startX;
            const dy = moveEvent.clientY - this.panelDrag.startY;
            this.panelDrag.last = this.positionPrompt(this.panelDrag.left + dx, this.panelDrag.top + dy);
            moveEvent.preventDefault();
        };

        const onEnd = (endEvent) => {
            if (this.panelDrag && endEvent.pointerId !== this.panelDrag.pointerId) {
                return;
            }

            window.removeEventListener('pointermove', onMove, true);
            window.removeEventListener('pointerup', onEnd, true);
            window.removeEventListener('pointercancel', onEnd, true);
            this.panel?.classList.remove('is-dragging');
            this.layer?.classList.remove('is-dragging');

            if (this.panelDrag?.last) {
                this.writeStore(PROMPT_POSITION_KEY, this.panelDrag.last);
            }

            this.panelDrag = null;
        };

        window.addEventListener('pointermove', onMove, true);
        window.addEventListener('pointerup', onEnd, true);
        window.addEventListener('pointercancel', onEnd, true);
    }

    startMascotDrag(event) {
        if (!this.mascot || (event.pointerType === 'mouse' && event.button !== 0)) {
            return;
        }

        const mascotRect = this.mascot.getBoundingClientRect();
        const layerRect = this.layer.getBoundingClientRect();

        this.mascotDrag = {
            pointerId: event.pointerId,
            startX: event.clientX,
            startY: event.clientY,
            left: mascotRect.left - layerRect.left,
            top: mascotRect.top - layerRect.top,
            moved: false,
            last: null,
        };

        const onMove = (moveEvent) => {
            if (!this.mascotDrag || moveEvent.pointerId !== this.mascotDrag.pointerId) {
                return;
            }

            const dx = moveEvent.clientX - this.mascotDrag.startX;
            const dy = moveEvent.clientY - this.mascotDrag.startY;

            if (!this.mascotDrag.moved && Math.hypot(dx, dy) < 5) {
                return;
            }

            this.mascotDrag.moved = true;
            this.suppressMascotClick = true;
            this.mascot.classList.add('is-dragging');
            this.layer.classList.add('is-dragging');
            this.mascotDrag.last = this.positionMascot(this.mascotDrag.left + dx, this.mascotDrag.top + dy);
            moveEvent.preventDefault();
        };

        const onEnd = (endEvent) => {
            if (this.mascotDrag && endEvent.pointerId !== this.mascotDrag.pointerId) {
                return;
            }

            window.removeEventListener('pointermove', onMove, true);
            window.removeEventListener('pointerup', onEnd, true);
            window.removeEventListener('pointercancel', onEnd, true);
            this.mascot?.classList.remove('is-dragging');
            this.layer?.classList.remove('is-dragging');

            const moved = !!this.mascotDrag?.moved;

            if (moved && this.mascotDrag?.last) {
                this.writeStore(MASCOT_POSITION_KEY, this.mascotDrag.last);
                window.setTimeout(() => {
                    this.suppressMascotClick = false;
                }, 80);
            }

            this.mascotDrag = null;
        };

        window.addEventListener('pointermove', onMove, true);
        window.addEventListener('pointerup', onEnd, true);
        window.addEventListener('pointercancel', onEnd, true);
    }

    destroy() {
        clearTimeout(this.typingTimer);
        clearTimeout(this.stateResetTimer);
        this.clearReactTimer();
        this.typingTimer = null;
        this.stateResetTimer = null;

        if (this.lookFrame !== null) {
            window.cancelAnimationFrame(this.lookFrame);
            this.lookFrame = null;
        }

        if (this.resizeFrame !== null) {
            window.cancelAnimationFrame(this.resizeFrame);
            this.resizeFrame = null;
        }

        this.mascot?.removeEventListener('click', this.onMascotClick);
        this.mascot?.removeEventListener('pointerenter', this.onMascotEnter);
        this.mascot?.removeEventListener('pointerleave', this.onMascotLeave);
        document.removeEventListener('pointerdown', this.onDocPointerDown, true);
        document.removeEventListener('keydown', this.onKeydown, true);
        window.removeEventListener('pointermove', this.onPointerMove, { passive: true });
        window.removeEventListener('resize', this.onResize);
        this.resizeObserver?.disconnect();
        this.resizeObserver = null;
    }
}
