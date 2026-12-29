import { streamChat } from './api';
import { renderAiMarkdown } from './ai-markdown';
import { BLOCK_BY_TYPE, DEFAULT_BLOCK_SETTINGS, computeBlockZones } from './indicators/block-zones';
import { DEFAULT_FVG_SETTINGS, FVG_BY_TYPE, computeFvgZones } from './indicators/fvg-zones';
import { DEFAULT_SWING_LEVEL_SETTINGS, SWING_LEVEL_BY_TYPE, computeSwingLevels } from './indicators/swing-levels';

const PROMPT_POSITION_KEY = 'mijan:ai:prompt-position';
const PROMPT_SIZE_KEY = 'mijan:ai:prompt-size';
const MASCOT_POSITION_KEY = 'mijan:ai:mascot-position';
const GEOMETRY_STORAGE_VERSION = 2;
const MOBILE_BREAKPOINT = 640;
const BASE_PROMPT_WIDTH = 384;
const BASE_PROMPT_HEIGHT = 640;
const PROMPT_PORTRAIT_RATIO = 9 / 16;
const MIN_PROMPT_SIZE_RATIO = 0.5;
const MIN_FONT_SCALE = 0.5;
const MAX_FONT_SCALE = 1.26;
const MAX_TEXTAREA_HEIGHT = 118;
const MAX_ATTACHMENTS = 4;
const MAX_IMAGE_BYTES = 5 * 1024 * 1024;
const ALLOWED_IMAGE_TYPES = ['image/png', 'image/jpeg', 'image/webp', 'image/gif', 'image/avif'];
const MAX_IMAGE_DIMENSION = 1280;
const MAX_IMAGE_DATA_URL_CHARS = 1200000;
const AI_CONTEXT_CANDLES = 140;
const AI_SCAN_CANDLES = 300;
const MAX_TOOL_ROUNDS = 4;

/**
 * Mijan AI — floating mascot + Magic Prompt Box.
 *
 * Owns the complete UI/UX (open/close, drag, resize, maximize, context chips, suggestions,
 * composer, attachments, mascot expressions) and streams real replies from the server-side
 * Mijan AI gateway (`POST /ai/chat`). Provider/model routing stays admin controlled so the
 * chart only ever feels like the Mijan AI bot.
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
        this.fullPlaceholder = this.input?.getAttribute('placeholder') || '';
        this.form = this.layer?.querySelector('[data-ai-form]');
        this.sendBtn = this.layer?.querySelector('[data-ai-send]');
        this.stopBtn = this.layer?.querySelector('[data-ai-stop]');
        this.closeBtn = this.layer?.querySelector('[data-ai-close]');
        this.resetBtn = this.layer?.querySelector('[data-ai-reset]');
        this.maximizeBtn = this.layer?.querySelector('[data-ai-maximize]');
        this.maximizeExpandIcon = this.layer?.querySelector('[data-ai-maximize-expand]');
        this.maximizeRestoreIcon = this.layer?.querySelector('[data-ai-maximize-restore]');
        this.attachmentsEl = this.layer?.querySelector('[data-ai-attachments]');
        this.attachBtn = this.layer?.querySelector('[data-ai-attach]');
        this.fileInput = this.layer?.querySelector('[data-ai-file-input]');
        this.attachErrorEl = this.layer?.querySelector('[data-ai-attach-error]');
        this.resizeHandles = [...(this.layer?.querySelectorAll('[data-ai-resize]') || [])];
        this.symbolLabelEl = this.layer?.querySelector('[data-ai-context-symbol-label]');
        this.timeframeLabelEl = this.layer?.querySelector('[data-ai-context-timeframe-label]');
        this.welcomeTitleEl = this.layer?.querySelector('[data-ai-welcome-title]');
        this.suggestionButtons = [...(this.layer?.querySelectorAll('[data-ai-suggestion]') || [])];
        this.userName = (this.layer?.dataset.aiUserName || '').trim();

        this.isOpen = false;
        this.isMaximized = false;
        this.thinking = false;
        this.typingTimer = null;
        this.stateResetTimer = null;
        this.typingEl = null;
        this.lookFrame = null;
        this.pendingLook = null;
        this.mascotDrag = null;
        this.panelDrag = null;
        this.panelResize = null;
        this.fontScale = 1;
        this.suppressMascotClick = false;
        this.resizeFrame = null;
        this.reactTimer = null;
        this.lastPointer = null;
        this.hoveringMascot = false;
        this.spaceHeld = false;
        this.attachments = [];
        this.objectUrls = new Set();
        this.attachErrorTimer = null;
        this.conversationId = null;
        this.abortController = null;
        this.streamingReply = null;
        this.streamRenderFrame = null;
        this.pendingToolCalls = null;

        if (!this.layer || !this.mascot || !this.panel) {
            return;
        }

        this.bind();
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
        this.onPanelResizeStart = (event) => this.startPanelResize(event, event.currentTarget?.dataset.aiResize || 'br');
        this.resizeHandles.forEach((handle) => handle.addEventListener('pointerdown', this.onPanelResizeStart));
        this.closeBtn?.addEventListener('click', () => this.close({ focusMascot: true }));
        this.onMaximizeClick = () => this.toggleMaximize();
        this.maximizeBtn?.addEventListener('click', this.onMaximizeClick);
        this.resetBtn?.addEventListener('click', () => this.resetConversation());

        this.form?.addEventListener('submit', (event) => this.handleSubmit(event));
        this.onAttachClick = () => this.fileInput?.click();
        this.attachBtn?.addEventListener('click', this.onAttachClick);
        this.onFileInputChange = () => {
            this.addFiles(this.fileInput?.files);

            if (this.fileInput) {
                this.fileInput.value = '';
            }
        };
        this.fileInput?.addEventListener('change', this.onFileInputChange);
        this.onAttachmentsClick = (event) => {
            const remove = event.target.closest?.('[data-ai-attachment-remove]');

            if (!remove) {
                return;
            }

            const item = remove.closest('.ai-attachment');

            if (item?.dataset.aiAttachmentId) {
                this.removeAttachment(item.dataset.aiAttachmentId);
            }
        };
        this.attachmentsEl?.addEventListener('click', this.onAttachmentsClick);
        this.onPaste = (event) => this.handlePaste(event);
        this.input?.addEventListener('paste', this.onPaste);

        this.onPanelDragOver = (event) => {
            if (!this.hasFileTransfer(event)) {
                return;
            }

            event.preventDefault();

            if (event.dataTransfer) {
                event.dataTransfer.dropEffect = 'copy';
            }

            this.panel?.classList.add('is-file-over');
        };
        this.onPanelDragLeave = (event) => {
            if (event.relatedTarget && this.panel?.contains(event.relatedTarget)) {
                return;
            }

            this.panel?.classList.remove('is-file-over');
        };
        this.onPanelDrop = (event) => {
            if (!this.hasFileTransfer(event)) {
                return;
            }

            event.preventDefault();
            this.panel?.classList.remove('is-file-over');
            const files = event.dataTransfer?.files;

            if (files?.length) {
                this.addFiles(files);
                this.input?.focus({ preventScroll: true });
            }
        };
        this.panel?.addEventListener('dragenter', this.onPanelDragOver);
        this.panel?.addEventListener('dragover', this.onPanelDragOver);
        this.panel?.addEventListener('dragleave', this.onPanelDragLeave);
        this.panel?.addEventListener('drop', this.onPanelDrop);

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
                this.setStatus('Built-in tools');
            }
        });
        this.stopBtn?.addEventListener('click', () => this.stopThinking());
        this.messagesEl?.addEventListener('click', (event) => {
            const suggestion = event.target.closest?.('[data-ai-suggestion]');

            if (!suggestion || !this.isOpen || !this.input) {
                return;
            }

            const value = suggestion.dataset.aiSuggestion || '';
            suggestion.classList.add('is-picked');
            this.suggestionButtons.forEach((button) => {
                if (button !== suggestion) {
                    button.classList.remove('is-picked');
                }
            });
            this.input.value = value;
            this.resizeInput();
            this.syncComposer();

            // Keep this synchronous inside the click gesture so mobile browsers open the keyboard immediately.
            try {
                this.input.focus({ preventScroll: false });
            } catch (error) {
                this.input.focus();
            }

            try {
                const end = value.length;
                this.input.setSelectionRange(end, end);
            } catch (error) {
                // Some mobile browsers restrict selection APIs; focus still places the caret.
            }

            this.input.scrollIntoView?.({ block: 'nearest', inline: 'nearest' });
            this.setMascotState('listening');
        });

        this.onKeydown = (event) => this.handleGlobalKeydown(event);
        document.addEventListener('keydown', this.onKeydown, true);
        this.onShortcutKeyUp = (event) => {
            if (event.code === 'Space' || event.key === ' ') {
                this.spaceHeld = false;
            }
        };
        this.onShortcutBlur = () => {
            this.spaceHeld = false;
        };
        window.addEventListener('keyup', this.onShortcutKeyUp);
        window.addEventListener('blur', this.onShortcutBlur);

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
        const target = event.target;
        const editable = target instanceof HTMLElement && target.matches('input, textarea, select, [contenteditable="true"]');

        if (event.code === 'Space' || event.key === ' ') {
            this.spaceHeld = !editable;

            return;
        }

        if (this.spaceHeld && !editable && !event.ctrlKey && !event.metaKey && !event.altKey && String(event.key).toLowerCase() === 'm') {
            event.preventDefault();
            event.stopPropagation();

            if (!event.repeat) {
                this.open();
                this.input?.focus({ preventScroll: true });
            }

            return;
        }

        if (event.key === 'Escape') {
            if (this.isOpen) {
                event.preventDefault();
                event.stopPropagation();
                this.close({ focusMascot: true });

                return;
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

        if (this.isMaximized) {
            this.clearMaximized();
        }

        this.panel.hidden = false;
        this.isOpen = true;
        this.mascot.setAttribute('aria-expanded', 'true');
        this.layer.classList.add('is-prompt-open');
        this.syncContext();
        this.applyPromptLayout();
        this.setMascotState('listening');
        this.setStatus('Ready');

        if (!this.isMobile()) {
            window.requestAnimationFrame(() => this.input?.focus({ preventScroll: true }));
        }
    }

    close({ focusMascot = false } = {}) {
        if (!this.panel) {
            return;
        }

        // A streaming reply keeps running while the panel is minimized so the answer is ready on reopen.
        if (this.isMaximized) {
            this.clearMaximized();
        }
        this.panel.classList.remove('is-file-over');
        this.hideAttachError();
        this.panel.hidden = true;
        this.isOpen = false;
        this.mascot.setAttribute('aria-expanded', 'false');
        this.layer.classList.remove('is-prompt-open');
        this.setMascotState('idle');
        this.setStatus('Built-in tools');

        if (focusMascot) {
            this.mascot.focus({ preventScroll: true });
        }
    }

    // ---------------------------------------------------------------- maximize to full screen

    syncMaximizeUI() {
        const on = this.isMaximized;

        if (this.maximizeBtn) {
            this.maximizeBtn.setAttribute('aria-pressed', on ? 'true' : 'false');
            this.maximizeBtn.setAttribute('aria-label', on ? 'Restore Mijan AI panel size' : 'Expand Mijan AI panel to full screen');
            this.maximizeBtn.setAttribute('title', on ? 'Restore panel size' : 'Expand to full screen');
        }

        this.maximizeExpandIcon?.classList.toggle('hidden', on);
        this.maximizeRestoreIcon?.classList.toggle('hidden', !on);
    }

    clearMaximized() {
        if (!this.isMaximized) {
            return;
        }

        this.isMaximized = false;
        this.layer.classList.remove('is-prompt-maximized');
        this.panel?.classList.remove('is-maximized');
        this.syncMaximizeUI();
    }

    toggleMaximize() {
        this.setMaximized(!this.isMaximized);
    }

    setMaximized(on) {
        if (!this.panel || !this.isOpen || on === this.isMaximized) {
            return;
        }

        if (on) {
            this.isMaximized = true;
            this.layer.classList.add('is-prompt-maximized');
            this.panel.classList.add('is-maximized');
            this.syncMaximizeUI();

            this.updateFontScale();
            this.scrollMessagesToBottom();

            return;
        }

        this.clearMaximized();
        this.applyPromptLayout();
    }

    // ---------------------------------------------------------------- context + mascot state

    syncContext() {
        if (!this.workspace) {
            this.syncWelcome('', '');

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

        const timeframe = String(this.workspace.timeframe || '').trim();

        if (this.symbolLabelEl) {
            this.symbolLabelEl.textContent = symbol || '—';
        }

        if (this.timeframeLabelEl) {
            this.timeframeLabelEl.textContent = timeframe || '—';
        }

        this.syncWelcome(symbol, timeframe);
    }

    syncWelcome(symbol = '', timeframe = '') {
        if (!this.layer) {
            return;
        }

        if (this.welcomeTitleEl) {
            this.welcomeTitleEl.textContent = this.userName ? `Hello, ${this.userName}` : 'Hello';
        }

        const cleanSymbol = String(symbol || '').trim();
        const cleanTimeframe = String(timeframe || '').trim();
        const focus = cleanSymbol
            ? `${cleanSymbol}${cleanTimeframe ? ` · ${cleanTimeframe}` : ''}`
            : (cleanTimeframe ? `chart · ${cleanTimeframe}` : 'your chart');
        const chartLabel = cleanSymbol ? `${cleanSymbol} chart` : 'chart';

        this.suggestionButtons.forEach((button) => {
            const template = button.dataset.aiSuggestionTemplate;
            const sub = button.querySelector('[data-ai-suggestion-sub]');
            const resolve = (value) => value
                .replaceAll('{chart}', chartLabel)
                .replaceAll('{focus}', focus)
                .replaceAll('{symbol}', cleanSymbol || 'this');

            if (template) {
                button.dataset.aiSuggestion = resolve(template);
            }

            if (sub?.dataset.aiSuggestionSub) {
                sub.textContent = resolve(sub.dataset.aiSuggestionSub);
            }
        });

        if (this.input) {
            this.input.placeholder = this.userName
                ? `Ask Trader Bot, ${this.userName}…`
                : 'Ask Trader Bot…';
        }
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
        this.setStatus(listening ? 'Listening…' : 'Built-in tools');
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
            this.setStatus(statuses[next] || 'Built-in tools');
        }

        this.scheduleReactiveIdle(1400);
    }

    // ---------------------------------------------------------------- reference images

    hasFileTransfer(event) {
        const dt = event.dataTransfer;

        if (!dt) {
            return false;
        }

        return Array.from(dt.types || []).includes('Files') || (dt.files?.length ?? 0) > 0;
    }

    formatBytes(bytes) {
        if (!Number.isFinite(bytes)) {
            return '';
        }

        if (bytes < 1024) {
            return `${bytes} B`;
        }

        if (bytes < 1024 * 1024) {
            return `${Math.round(bytes / 1024)} KB`;
        }

        return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
    }

    isAllowedImage(file) {
        if (!file) {
            return false;
        }

        if (ALLOWED_IMAGE_TYPES.includes(file.type)) {
            return true;
        }

        return !file.type && /\.(png|jpe?g|webp|gif|avif)$/i.test(file.name || '');
    }

    addFiles(fileList) {
        const files = Array.from(fileList || []);

        if (files.length === 0) {
            return;
        }

        let added = 0;
        let error = '';

        for (const file of files) {
            if (this.attachments.length >= MAX_ATTACHMENTS) {
                error = `You can attach up to ${MAX_ATTACHMENTS} images.`;
                break;
            }

            if (!this.isAllowedImage(file)) {
                error = 'Only PNG, JPG, WEBP, GIF or AVIF images are supported.';
                continue;
            }

            if (file.size > MAX_IMAGE_BYTES) {
                error = `"${file.name || 'Image'}" is too large — max 5 MB per image.`;
                continue;
            }

            const duplicate = this.attachments.some(
                (att) => att.name === file.name && att.size === file.size && att.lastModified === (file.lastModified || 0)
            );

            if (duplicate) {
                continue;
            }

            const url = URL.createObjectURL(file);
            this.objectUrls.add(url);
            this.attachments.push({
                id: `${Date.now()}-${Math.random().toString(36).slice(2, 8)}`,
                file,
                url,
                name: file.name || 'image',
                size: file.size,
                lastModified: file.lastModified || 0,
            });
            added++;
        }

        if (added > 0) {
            this.hideAttachError();
            this.renderAttachments();
            this.syncComposer();
            this.resizeInput();
        }

        if (error) {
            this.showAttachError(error);
        }
    }

    handlePaste(event) {
        const items = Array.from(event.clipboardData?.items || []);
        const files = [];

        for (const item of items) {
            if (item.kind !== 'file') {
                continue;
            }

            const file = item.getAsFile();

            if (file && file.type.startsWith('image/')) {
                files.push(file);
            }
        }

        if (files.length === 0) {
            return;
        }

        event.preventDefault();
        this.addFiles(files);
    }

    removeAttachment(id) {
        const index = this.attachments.findIndex((att) => att.id === id);

        if (index === -1) {
            return;
        }

        const [removed] = this.attachments.splice(index, 1);
        this.revokeUrl(removed.url);
        this.hideAttachError();
        this.renderAttachments();
        this.syncComposer();
    }

    revokeUrl(url) {
        if (!url) {
            return;
        }

        try {
            URL.revokeObjectURL(url);
        } catch (error) {
            // Ignore invalid URL revoke.
        }

        this.objectUrls.delete(url);
    }

    revokeAllObjectUrls() {
        this.objectUrls.forEach((url) => {
            try {
                URL.revokeObjectURL(url);
            } catch (error) {
                // Ignore invalid URL revoke.
            }
        });
        this.objectUrls.clear();
    }

    clearAttachments({ revoke = true } = {}) {
        if (revoke) {
            this.attachments.forEach((att) => this.revokeUrl(att.url));
        }

        this.attachments = [];
        this.renderAttachments();
        this.syncComposer();
    }

    renderAttachments() {
        if (!this.attachmentsEl) {
            return;
        }

        this.attachmentsEl.replaceChildren();
        const hasFiles = this.attachments.length > 0;
        this.attachmentsEl.hidden = !hasFiles;
        this.attachBtn?.classList.toggle('has-files', hasFiles);

        if (!hasFiles) {
            return;
        }

        this.attachments.forEach((att) => {
            const item = document.createElement('div');
            item.className = 'ai-attachment';
            item.dataset.aiAttachmentId = att.id;

            const img = document.createElement('img');
            img.className = 'ai-attachment__thumb';
            img.src = att.url;
            img.alt = att.name;
            img.loading = 'lazy';
            img.draggable = false;
            img.title = `${att.name} · ${this.formatBytes(att.size)}`;

            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'ai-attachment__remove';
            remove.dataset.aiAttachmentRemove = '1';
            remove.setAttribute('aria-label', `Remove ${att.name}`);
            remove.title = 'Remove image';
            remove.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" /></svg>';

            item.append(img, remove);
            this.attachmentsEl.append(item);
        });
    }

    showAttachError(message) {
        if (!this.attachErrorEl) {
            return;
        }

        this.attachErrorEl.textContent = message;
        this.attachErrorEl.hidden = false;
        clearTimeout(this.attachErrorTimer);
        this.attachErrorTimer = window.setTimeout(() => this.hideAttachError(), 4200);
    }

    hideAttachError() {
        clearTimeout(this.attachErrorTimer);
        this.attachErrorTimer = null;

        if (this.attachErrorEl) {
            this.attachErrorEl.hidden = true;
            this.attachErrorEl.textContent = '';
        }
    }

    // ---------------------------------------------------------------- composer + mock conversation

    syncComposer() {
        if (!this.input) {
            return;
        }

        const hasContent = this.input.value.trim().length > 0 || this.attachments.length > 0;
        const showStop = this.thinking;

        if (this.sendBtn) {
            this.sendBtn.disabled = !hasContent || this.thinking;
            this.sendBtn.hidden = showStop;
            this.sendBtn.classList.toggle('is-ready', hasContent && !this.thinking);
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
        const attachments = this.attachments.slice();

        if (!prompt && attachments.length === 0) {
            return;
        }

        this.input.value = '';
        this.resizeInput();
        this.clearAttachments({ revoke: false });
        this.hideWelcome();
        this.appendMessage('user', prompt, attachments);
        this.beginThinking();
        this.syncComposer();
        this.requestReply(prompt, attachments);
    }

    /**
     * Convert attached reference images to size-bounded JPEG data URLs for the vision model.
     */
    async prepareImages(attachments) {
        const prepared = [];

        for (const attachment of attachments) {
            if (!attachment?.file) {
                continue;
            }

            try {
                prepared.push(await this.imageToDataUrl(attachment.file));
            } catch (error) {
                throw new Error(`"${attachment.name || 'image'}" ko prepare nahi kar paye. Dusri image try karo.`);
            }
        }

        return prepared;
    }

    async imageToDataUrl(file) {
        const objectUrl = URL.createObjectURL(file);

        try {
            const image = await new Promise((resolve, reject) => {
                const element = new Image();
                element.onload = () => resolve(element);
                element.onerror = () => reject(new Error('Image decode failed.'));
                element.src = objectUrl;
            });

            const naturalWidth = image.naturalWidth || 1;
            const naturalHeight = image.naturalHeight || 1;
            const scale = Math.min(1, MAX_IMAGE_DIMENSION / Math.max(naturalWidth, naturalHeight));
            const width = Math.max(1, Math.round(naturalWidth * scale));
            const height = Math.max(1, Math.round(naturalHeight * scale));
            const canvas = document.createElement('canvas');
            canvas.width = width;
            canvas.height = height;
            const context = canvas.getContext('2d');

            if (!context) {
                throw new Error('Canvas unavailable.');
            }

            context.fillStyle = '#ffffff';
            context.fillRect(0, 0, width, height);
            context.drawImage(image, 0, 0, width, height);

            let quality = 0.86;
            let dataUrl = canvas.toDataURL('image/jpeg', quality);

            while (dataUrl.length > MAX_IMAGE_DATA_URL_CHARS && quality > 0.5) {
                quality -= 0.08;
                dataUrl = canvas.toDataURL('image/jpeg', quality);
            }

            return dataUrl;
        } finally {
            URL.revokeObjectURL(objectUrl);
        }
    }

    /**
     * Send the prompt + chart snapshot + reference images to the server-side Mijan AI gateway
     * and consume the SSE stream.
     */
    requestReply(prompt, attachments = []) {
        const controller = new AbortController();
        this.abortController = controller;
        this.pendingToolCalls = null;

        const run = async () => {
            try {
                const images = attachments.length > 0 ? await this.prepareImages(attachments) : [];

                if (controller.signal.aborted) {
                    return;
                }

                const chatUrl = this.workspace?.aiChatUrl || '/ai/chat';
                const turnCandles = this.collectAiCandles();
                let payload = {
                    message: prompt,
                    conversation_id: this.conversationId || undefined,
                    images,
                    context: this.collectAiContext(),
                    candles: turnCandles,
                };

                for (let round = 0; round <= MAX_TOOL_ROUNDS; round += 1) {
                    this.pendingToolCalls = null;

                    await streamChat(chatUrl, payload, {
                        signal: controller.signal,
                        onEvent: (event, data) => this.handleStreamEvent(event, data),
                    });

                    if (controller.signal.aborted || !this.thinking) {
                        return;
                    }

                    const calls = Array.isArray(this.pendingToolCalls) ? this.pendingToolCalls : [];

                    if (calls.length === 0) {
                        if (!this.streamingReply?.finished) {
                            this.finishReply();
                        }

                        return;
                    }

                    this.prepareToolRound();

                    const results = await this.executeToolCalls(calls);

                    if (controller.signal.aborted || !this.thinking) {
                        return;
                    }

                    if (round === MAX_TOOL_ROUNDS) {
                        // Persist the final tool results so the saved conversation stays valid, then stop.
                        await this.recordToolResultsForHistory(results, controller, turnCandles);
                        this.failReply('Chart update ko chhote steps me dobara try karo.');
                        return;
                    }

                    payload = {
                        conversation_id: this.conversationId,
                        tool_results: results,
                        context: this.collectAiContext(),
                        candles: turnCandles,
                    };

                    this.setStatus(this.userName ? `Updating chart for ${this.userName}...` : 'Updating chart...');
                }
            } catch (error) {
                if (error?.name === 'AbortError' || controller.signal.aborted) {
                    return;
                }

                this.failReply(error?.message || 'Mijan AI se connect nahi ho paya. Thodi der baad try karo.');
            } finally {
                if (this.abortController === controller) {
                    this.abortController = null;
                }
            }
        };

        run();
    }

    collectAiContext() {
        return this.workspace?.getChartContext ? this.workspace.getChartContext({ includeDrawings: true }) : {};
    }

    collectAiCandles() {
        return this.workspace?.getCandlesForAi ? this.workspace.getCandlesForAi(AI_CONTEXT_CANDLES) : [];
    }

    collectCurrentScanCandles() {
        const raw = Array.isArray(this.workspace?.candles) && this.workspace.candles.length > 0
            ? this.workspace.candles
            : this.collectAiCandles();

        return raw
            .map((candle) => ({
                time: Number(candle.time),
                open: Number(candle.open),
                high: Number(candle.high),
                low: Number(candle.low),
                close: Number(candle.close),
                volume: Number(candle.volume) || 0,
            }))
            .filter((candle) => Number.isFinite(candle.time) && Number.isFinite(candle.open))
            .sort((a, b) => a.time - b.time);
    }

    async collectCandlesForScan(args = {}) {
        const raw = typeof args.source_timeframe === 'string' ? args.source_timeframe.trim() : '';
        const current = String(this.workspace?.timeframeToken || this.workspace?.timeframe || '');

        if (!raw) {
            return { candles: this.collectCurrentScanCandles(), sourceTimeframe: current, crossTimeframe: false };
        }

        const canonical = this.workspace?.resolveTimeframeTokenForAi
            ? this.workspace.resolveTimeframeTokenForAi(raw)
            : raw;

        if (canonical === current) {
            return { candles: this.collectCurrentScanCandles(), sourceTimeframe: current, crossTimeframe: false };
        }

        const payload = await this.workspace.fetchCandlesForAiTimeframe(canonical, { limit: AI_SCAN_CANDLES });
        const candles = Array.isArray(payload?.candles) ? payload.candles : [];

        if (candles.length === 0) {
            throw new Error(`No candles available for ${canonical} timeframe.`);
        }

        return { candles, sourceTimeframe: String(payload.timeframe || canonical), crossTimeframe: true };
    }

    requireFeatureAccess(feature, label) {
        if (this.workspace?.isFeatureAllowed && !this.workspace.isFeatureAllowed(feature)) {
            throw new Error(`${label} feature is not enabled for this account. Permission required — ${label} scanning/marking is not allowed.`);
        }
    }

    createTypingRow() {
        const row = document.createElement('div');
        row.className = 'ai-msg ai-msg--assistant ai-msg--typing';

        const avatar = document.createElement('span');
        avatar.className = 'ai-msg__avatar';
        avatar.setAttribute('aria-hidden', 'true');
        avatar.textContent = '\u2726';

        const bubble = document.createElement('span');
        bubble.className = 'ai-msg__bubble';

        const dots = document.createElement('span');
        dots.className = 'ai-typing-dots';
        dots.innerHTML = '<i></i><i></i><i></i>';

        bubble.append(dots);
        row.append(avatar, bubble);

        return row;
    }

    prepareToolRound() {
        this.cancelStreamRender();
        const reply = this.streamingReply;

        if (reply) {
            const raw = reply.rawText.trim();

            if (raw !== '') {
                if (reply.textEl) {
                    reply.textEl.innerHTML = renderAiMarkdown(raw);
                }

                reply.row?.classList.remove('ai-msg--typing');
            } else {
                reply.row?.remove();
            }
        } else {
            this.typingEl?.remove();
        }

        this.typingEl = this.createTypingRow();
        this.messagesEl?.append(this.typingEl);
        this.streamingReply = null;
        this.scrollMessagesToBottom();
        this.setMascotState('thinking');
        this.setStatus(this.userName ? `Updating chart for ${this.userName}...` : 'Updating chart...');
    }

    async executeToolCalls(toolCalls) {
        const results = [];

        for (const call of toolCalls) {
            const id = String(call?.id || '');
            const name = String(call?.function?.name || '');

            if (!id) {
                continue;
            }

            let args = {};

            try {
                const rawArgs = call?.function?.arguments;

                if (typeof rawArgs === 'string' && rawArgs.trim() !== '') {
                    args = JSON.parse(rawArgs);
                } else if (rawArgs && typeof rawArgs === 'object' && !Array.isArray(rawArgs)) {
                    args = rawArgs;
                }

                if (!args || typeof args !== 'object' || Array.isArray(args)) {
                    args = {};
                }
            } catch (error) {
                results.push({
                    tool_call_id: id,
                    name,
                    result: { ok: false, error: 'Invalid JSON arguments.' },
                    is_error: true,
                });
                continue;
            }

            try {
                const data = await this.executeToolCall(name, args);
                results.push({
                    tool_call_id: id,
                    name,
                    result: { ok: true, ...(data && typeof data === 'object' ? data : { value: data }) },
                });
            } catch (error) {
                results.push({
                    tool_call_id: id,
                    name,
                    result: { ok: false, error: String(error?.message || 'Chart action failed.').slice(0, 400) },
                    is_error: true,
                });
            }
        }

        return results;
    }

    async recordToolResultsForHistory(results, controller, candles = null) {
        try {
            const chatUrl = this.workspace?.aiChatUrl || '/ai/chat';

            await streamChat(chatUrl, {
                conversation_id: this.conversationId,
                tool_results: results,
                context: this.collectAiContext(),
                candles: candles || this.collectAiCandles(),
            }, {
                signal: controller.signal,
                onEvent: () => {},
            });
        } catch (error) {
            // Best-effort cleanup of a too-long tool loop; the chat UI already shows the fallback message.
        }
    }

    compactAiLabel(value, maxLength = 24) {
        const text = typeof value === 'string' ? value.trim().replace(/\s+/g, ' ') : '';

        if (!text) {
            return '';
        }

        return text.length > maxLength ? `${text.slice(0, maxLength - 1).trim()}…` : text;
    }

    clipAiText(value, maxLength = 120) {
        const text = typeof value === 'string' ? value.trim().replace(/\s+/g, ' ') : '';

        if (!text) {
            return '';
        }

        return text.length > maxLength ? text.slice(0, maxLength).trimEnd() : text;
    }

    indicatorCustomizationForAi(indicator) {
        try {
            const entry = this.workspace?.getIndicatorStateForAi?.(indicator);
            return entry && entry.settings && typeof entry.settings === 'object' ? entry.settings : {};
        } catch (error) {
            return {};
        }
    }

    compactDrawingForTool(drawing) {
        if (!drawing || typeof drawing !== 'object') {
            return drawing;
        }

        return {
            id: drawing.id,
            tool: drawing.tool,
            source: drawing.source,
            label: drawing.label ?? null,
            points: Array.isArray(drawing.points) ? drawing.points : [],
            settings: drawing.settings && typeof drawing.settings === 'object' ? drawing.settings : {},
            timeframe: drawing.timeframe ?? null,
            group_id: drawing.group_id ?? null,
        };
    }

    compactChartActionResult(context) {
        if (!context || typeof context !== 'object') {
            return {};
        }

        const meta = context.instrumentMeta && typeof context.instrumentMeta === 'object' ? context.instrumentMeta : {};
        const latest = context.latestCandle && typeof context.latestCandle === 'object' ? context.latestCandle : null;

        return {
            instrument: context.instrument ?? null,
            instrument_code: meta.code ?? null,
            instrument_name: meta.name ?? null,
            instrument_source: meta.source ?? null,
            instrument_market_type: meta.market_type ?? null,
            timeframe: context.timeframe ?? null,
            timeframe_label: context.candleTypeLabel ?? null,
            candle_type: context.candleType ?? 'time',
            candle_size: context.candleSize ?? null,
            candle_count: Number(context.candleCount ?? 0),
            latest_candle_time: latest ? Number(latest.time) : null,
            latest_candle_time_utc: latest ? this.formatAiUtcTime(Number(latest.time)) : null,
            latest_close: latest ? Number(latest.close) : null,
            custom_timeframes_saved: Array.isArray(context.customTimeframes?.saved) ? context.customTimeframes.saved : [],
        };
    }

    async executeToolCall(name, args = {}) {
        const workspace = this.workspace;

        if (!workspace) {
            throw new Error('Chart workspace is not ready.');
        }

        switch (name) {
            case 'get_chart_state': {
                const state = workspace.getChartStateForAi
                    ? workspace.getChartStateForAi()
                    : workspace.getChartContext({ includeDrawings: false });

                return { state };
            }

            case 'set_timeframe': {
                const timeframe = String(args.timeframe || args.token || '').trim();

                if (!timeframe) {
                    throw new Error('timeframe token required hai (jaise 5m, 15m, 1h, 1D, 7m).');
                }

                const response = await workspace.runAiAction({ type: 'set_timeframe', timeframe });

                return this.compactChartActionResult(response?.context);
            }

            case 'set_custom_timeframe': {
                const amount = args.amount;
                const unit = args.unit;
                const token = typeof args.token === 'string' ? args.token.trim() : '';
                const removeSaved = args.remove_saved === true || args.remove_saved === 'true';

                if (!removeSaved && (amount === undefined || amount === null || amount === '') && !token) {
                    throw new Error('amount + unit ya token required hai (jaise amount 7 unit m, ya token "7m").');
                }

                if (removeSaved && !token) {
                    throw new Error('remove_saved ke liye token required hai (jaise token "7m").');
                }

                const response = await workspace.runAiAction({ type: 'set_custom_timeframe', amount, unit, token, remove_saved: removeSaved });

                return {
                    ...this.compactChartActionResult(response?.context),
                    removed: removeSaved,
                    saved_custom_timeframes: Array.isArray(response?.saved_custom_timeframes) ? response.saved_custom_timeframes : [],
                };
            }

            case 'set_candle_type': {
                const response = await workspace.runAiAction({
                    ...args,
                    candle_type: args.type ?? args.candle_type,
                    type: 'set_candle_type',
                });
                const candleType = response?.candle_type ?? null;

                return {
                    ...this.compactChartActionResult(response?.context),
                    candle_type: candleType,
                };
            }

            case 'set_instrument': {
                const instrument = String(args.instrument || args.key || args.symbol || '').trim();

                if (!instrument) {
                    throw new Error('instrument key ya code required hai (jaise XAUUSD, BTCUSDT, symbol:123).');
                }

                const response = await workspace.runAiAction({
                    type: 'set_instrument',
                    instrument,
                    source: args.source,
                    market_type: args.type ?? args.market_type,
                });

                return this.compactChartActionResult(response?.context);
            }

            case 'configure_canvas': {
                const response = await workspace.runAiAction({ type: 'configure_canvas', patch: args });

                return { canvas: response?.canvas ?? null };
            }

            case 'configure_indicator': {
                const indicator = String(args.indicator || '').trim();

                if (!indicator) {
                    throw new Error('indicator required hai: levels, fvg ya blocks.');
                }

                const response = await workspace.runAiAction({ type: 'configure_indicator', indicator, patch: args });

                return { indicator: response?.indicator ?? null };
            }

            case 'control_replay': {
                const response = await workspace.runAiAction({ type: 'control_replay', ...args });

                return { replay: response?.replay ?? null };
            }

            case 'set_chart_view': {
                const response = await workspace.runAiAction({ type: 'set_chart_view', options: args });

                return { view: response?.view ?? null };
            }

            case 'drawing_history': {
                const action = String(args.action || '').trim().toLowerCase();
                const response = await workspace.runAiAction({ type: 'drawing_history', action });

                return response && typeof response === 'object' ? response : {};
            }

            case 'focus_drawing': {
                let id = Number(args.id);
                const allDrawings = workspace.listDrawingsForAi
                    ? workspace.listDrawingsForAi({ latestFirst: true })
                    : [];
                let existing = null;

                if (!Number.isInteger(id) || id <= 0) {
                    const target = args.target === 'latest_ai' ? 'latest_ai' : 'latest';
                    existing = target === 'latest_ai'
                        ? allDrawings.find((drawing) => drawing.source === 'ai')
                        : allDrawings[0];

                    if (!existing) {
                        throw new Error('Koi drawing nahi mili jo focus ho sake.');
                    }

                    id = Number(existing.id);
                }

                if (!existing) {
                    existing = allDrawings.find((drawing) => Number(drawing.id) === id) || null;
                }

                if (!existing) {
                    throw new Error(`Drawing ${id} nahi mili. Pehle get_drawings call karo.`);
                }

                const response = await workspace.runAiAction({ type: 'focus_drawing', id });

                return { drawing: this.compactDrawingForTool(response?.drawing || existing) };
            }

            case 'get_drawings': {
                const limit = Math.min(80, Math.max(1, Math.floor(Number(args.limit) || 50)));
                const drawings = workspace.listDrawingsForAi
                    ? workspace.listDrawingsForAi({ latestFirst: true }).slice(0, limit)
                    : [];

                return { drawings: drawings.map((drawing) => this.compactDrawingForTool(drawing)) };
            }

            case 'create_drawings': {
                const rawItems = Array.isArray(args.drawings) ? args.drawings : [];

                if (rawItems.length === 0) {
                    throw new Error('drawings array required hai.');
                }

                if (rawItems.length > 20) {
                    throw new Error('Ek call me maximum 20 drawings create ho sakti hain.');
                }

                const items = rawItems.map((item, index) => {
                    if (!item || typeof item !== 'object') {
                        throw new Error(`Drawing #${index + 1} invalid hai.`);
                    }

                    const tool = String(item.tool || '').trim();

                    if (!tool) {
                        throw new Error(`Drawing #${index + 1} ka tool required hai.`);
                    }

                    const points = Array.isArray(item.points)
                        ? item.points.map((point) => ({
                            time: Math.round(Number(point?.time)),
                            price: Number(point?.price),
                        }))
                        : [];

                    if (points.length === 0 || points.some((point) => !Number.isFinite(point.time) || !Number.isFinite(point.price))) {
                        throw new Error(`Drawing #${index + 1} ke points invalid hain.`);
                    }

                    const prepared = { tool, points };

                    if (typeof item.label === 'string' && item.label.trim() !== '') {
                        prepared.label = this.clipAiText(item.label, 120);
                    }

                    const rawSettings = item.settings && typeof item.settings === 'object' && !Array.isArray(item.settings)
                        ? { ...item.settings }
                        : {};

                    if (['horizontal_line', 'rectangle', 'fvg_zone'].includes(tool) && rawSettings.extendRight === undefined) {
                        rawSettings.extendRight = true;
                    }

                    if (['horizontal_line', 'vertical_line', 'pin_point', 'text'].includes(tool) && typeof rawSettings.text === 'string') {
                        rawSettings.text = this.clipAiText(rawSettings.text, tool === 'text' ? 200 : 120);
                    }

                    if (['fvg_zone', 'candle_marker', 'price_range'].includes(tool) && typeof rawSettings.label === 'string') {
                        rawSettings.label = this.clipAiText(rawSettings.label, tool === 'price_range' ? 80 : 80);
                    }

                    if (['fvg_zone', 'candle_marker'].includes(tool) && typeof rawSettings.pattern === 'string') {
                        rawSettings.pattern = this.clipAiText(rawSettings.pattern, 60);
                    }

                    if (Object.keys(rawSettings).length > 0) {
                        prepared.settings = rawSettings;
                    }

                    const timeframe = item.timeframe ?? args.timeframe;

                    if (typeof timeframe === 'string' && timeframe.trim() !== '') {
                        prepared.timeframe = timeframe.trim();
                    }

                    return prepared;
                });

                const options = {};

                if (typeof args.timeframe === 'string' && args.timeframe.trim() !== '') {
                    options.timeframe = args.timeframe.trim();
                }

                const response = await workspace.runAiAction({ type: 'create_drawings', drawings: items, options });
                const created = Array.isArray(response?.created) ? response.created : [];

                return {
                    created_count: created.length,
                    drawings: created.map((drawing) => this.compactDrawingForTool(drawing)),
                };
            }

            case 'update_drawing': {
                const patch = args.patch && typeof args.patch === 'object' && !Array.isArray(args.patch) ? args.patch : {};
                let id = Number(args.id);
                let existing = null;
                const allDrawings = workspace.listDrawingsForAi
                    ? workspace.listDrawingsForAi({ latestFirst: true })
                    : [];

                if (!Number.isInteger(id) || id <= 0) {
                    const target = args.target === 'latest_ai' ? 'latest_ai' : 'latest';
                    existing = target === 'latest_ai'
                        ? allDrawings.find((drawing) => drawing.source === 'ai')
                        : allDrawings[0];

                    if (!existing) {
                        throw new Error('Koi drawing nahi mili jo update ho sake.');
                    }

                    id = Number(existing.id);
                }

                if (!existing) {
                    existing = allDrawings.find((drawing) => Number(drawing.id) === id) || null;
                }

                if (!existing) {
                    throw new Error(`Drawing ${id} nahi mili. Pehle get_drawings call karo.`);
                }

                const cleanPatch = {};

                if (Array.isArray(patch.points)) {
                    if (patch.points.length === 0) {
                        throw new Error('patch.points khali nahi ho sakta.');
                    }

                    cleanPatch.points = patch.points.map((point) => ({
                        time: Math.round(Number(point?.time)),
                        price: Number(point?.price),
                    }));

                    if (cleanPatch.points.some((point) => !Number.isFinite(point.time) || !Number.isFinite(point.price))) {
                        throw new Error('patch.points invalid hain.');
                    }
                }

                if (patch.settings && typeof patch.settings === 'object' && !Array.isArray(patch.settings)) {
                    cleanPatch.settings = { ...patch.settings };
                    const tool = String(existing.tool || '');

                    if (typeof cleanPatch.settings.text === 'string') {
                        cleanPatch.settings.text = this.clipAiText(cleanPatch.settings.text, tool === 'text' ? 200 : 120);
                    }

                    if (typeof cleanPatch.settings.label === 'string') {
                        cleanPatch.settings.label = this.clipAiText(cleanPatch.settings.label, 80);
                    }

                    if (typeof cleanPatch.settings.pattern === 'string') {
                        cleanPatch.settings.pattern = this.clipAiText(cleanPatch.settings.pattern, 60);
                    }
                }

                if (typeof patch.label === 'string') {
                    cleanPatch.label = this.clipAiText(patch.label, 120);
                }

                if (typeof patch.timeframe === 'string') {
                    const timeframe = patch.timeframe.trim().toLowerCase();
                    cleanPatch.timeframe = (timeframe === '' || timeframe === 'all' || timeframe === 'none') ? null : patch.timeframe.trim();
                }

                if (Object.keys(cleanPatch).length === 0) {
                    throw new Error('patch me koi change nahi diya.');
                }

                const response = await workspace.runAiAction({ type: 'update_drawing', id, patch: cleanPatch });

                return { drawing: this.compactDrawingForTool(response?.drawing || null) };
            }

            case 'delete_drawings': {
                let ids = Array.isArray(args.ids)
                    ? args.ids.map((value) => Number(value)).filter((value) => Number.isInteger(value) && value > 0)
                    : [];

                if (ids.length === 0) {
                    const scope = args.scope === 'ai' || args.scope === 'all' ? args.scope : 'latest';
                    const drawings = workspace.listDrawingsForAi
                        ? workspace.listDrawingsForAi({ latestFirst: true })
                        : [];

                    if (scope === 'all') {
                        ids = drawings.map((drawing) => Number(drawing.id));
                    } else if (scope === 'ai') {
                        ids = drawings.filter((drawing) => drawing.source === 'ai').map((drawing) => Number(drawing.id));
                    } else if (drawings.length > 0) {
                        ids = [Number(drawings[0].id)];
                    }
                }

                ids = [...new Set(ids.filter((value) => Number.isInteger(value) && value > 0))];

                if (ids.length === 0) {
                    return { deleted: 0, deleted_ids: [] };
                }

                const response = await workspace.runAiAction({ type: 'delete_drawings', ids });

                return {
                    deleted: Number(response?.deleted ?? ids.length),
                    deleted_ids: ids,
                };
            }

            case 'scan_fvgs': {
                this.requireFeatureAccess('fvg', 'FVG');
                const { candles, sourceTimeframe, crossTimeframe } = await this.collectCandlesForScan(args);

                if (candles.length < 5) {
                    throw new Error('FVG scan ke liye candles available nahi hain.');
                }

                const direction = ['bullish', 'bearish'].includes(args.direction) ? args.direction : 'any';
                const count = Math.min(50, Math.max(1, Math.floor(Number(args.count) || 1)));
                const unusedOnly = args.unused_only === true;
                const drawingTimeframe = typeof args.drawing_timeframe === 'string' ? args.drawing_timeframe.trim() : '';
                const validTypes = Object.keys(FVG_BY_TYPE);
                const rawTypes = Array.isArray(args.types)
                    ? args.types.map((type) => String(type || '').trim().toUpperCase()).filter((type) => validTypes.includes(type))
                    : [];
                const customization = this.indicatorCustomizationForAi('fvg');
                const customTypes = customization.types && typeof customization.types === 'object'
                    ? customization.types
                    : DEFAULT_FVG_SETTINGS.types;
                const visibleTypes = validTypes.filter((key) => {
                    const item = customTypes?.[key];
                    if (item && typeof item === 'object' && typeof item.visible === 'boolean') {
                        return item.visible;
                    }
                    if (typeof item === 'boolean') {
                        return item;
                    }
                    return DEFAULT_FVG_SETTINGS.types[key]?.visible !== false;
                });
                const types = rawTypes.length > 0
                    ? Array.from(new Set(rawTypes))
                    : visibleTypes;
                const showUsed = customization.showUsed !== false;
                const greyUsed = customization.greyUsed !== false;
                const usedColor = /^#[0-9a-fA-F]{6}$/.test(customization.usedColor || '') ? customization.usedColor : DEFAULT_FVG_SETTINGS.usedColor;
                const usedLabel = typeof customization.usedLabel === 'string' ? customization.usedLabel.trim() : DEFAULT_FVG_SETTINGS.usedLabel;
                const forceUnused = args.unused_only === true || customization.unmitigatedOnly === true;
                const drawMidline = customization.midline === true;
                const rawFillOpacity = Number(customization.fillOpacity);
                const fillOpacity = Number.isFinite(rawFillOpacity) ? Math.min(60, Math.max(4, rawFillOpacity)) : DEFAULT_FVG_SETTINGS.fillOpacity;
                const fvgDirections = {
                    FVG_BULL: 'bullish',
                    IFVG_BULL: 'bullish',
                    FVG_BEAR: 'bearish',
                    IFVG_BEAR: 'bearish',
                    VOL_IMB: 'neutral',
                };
                const fvgCodes = {
                    FVG_BULL: 'FVG+',
                    FVG_BEAR: 'FVG-',
                    IFVG_BULL: 'IF+',
                    IFVG_BEAR: 'IF-',
                    VOL_IMB: 'VI',
                };
                const existingBoxes = this.aiFvgBoxes();
                const latestTime = Math.round(Number(candles[candles.length - 1].time));
                const zones = computeFvgZones(candles, 1000);
                const candidates = [];

                for (const zone of zones) {
                    const type = String(zone?.type || '').toUpperCase();

                    if (!types.includes(type)) {
                        continue;
                    }

                    const zoneDirection = fvgDirections[type] || 'neutral';

                    if (direction !== 'any' && zoneDirection !== direction) {
                        continue;
                    }

                    const start = Math.round(Number(zone.timeStart ?? zone.time_start ?? zone.time));
                    const rawMitigation = Math.round(Number(zone.mitigationTime ?? zone.mitigation_time ?? latestTime));
                    const end = Number.isFinite(rawMitigation) && rawMitigation > start ? rawMitigation : latestTime;
                    const top = Number(zone.top);
                    const bottom = Number(zone.bottom);

                    if (![start, end, top, bottom].every(Number.isFinite) || top <= bottom) {
                        continue;
                    }

                    const meta = FVG_BY_TYPE[type] || {};
                    const typeCustomization = customTypes?.[type] && typeof customTypes[type] === 'object' ? customTypes[type] : {};
                    const mitigated = zone.mitigated === true;
                    const isInversion = type === 'IFVG_BULL' || type === 'IFVG_BEAR';
                    const isUsed = mitigated && !isInversion;
                    const alreadyMarked = existingBoxes.some((box) => (
                        box.minTime <= end
                        && box.maxTime >= start
                        && box.minPrice <= top
                        && box.maxPrice >= bottom
                    ));

                    if (isUsed && !showUsed) {
                        continue;
                    }

                    if (forceUnused && (mitigated || alreadyMarked)) {
                        continue;
                    }

                    const compactSuffix = crossTimeframe ? ` ${sourceTimeframe}` : '';
                    const typeColor = /^#[0-9a-fA-F]{6}$/.test(typeCustomization.color || '') ? typeCustomization.color : (meta.accent || '#089981');
                    const typeLabel = typeof typeCustomization.label === 'string' && typeCustomization.label.trim() !== ''
                        ? typeCustomization.label.trim()
                        : (fvgCodes[type] || type);
                    const usedSuffix = isUsed && usedLabel !== '' ? ` · ${usedLabel}` : '';
                    const label = this.clipAiText(`${typeLabel}${compactSuffix} ${this.formatAiPrice(top)}-${this.formatAiPrice(bottom)}${usedSuffix}`, 80);
                    const color = isUsed && greyUsed ? usedColor : typeColor;
                    const drawing = {
                        tool: 'fvg_zone',
                        points: [
                            { time: start, price: top },
                            { time: end, price: bottom },
                        ],
                        settings: {
                            color,
                            width: 1,
                            fill: true,
                            fillOpacity,
                            midline: drawMidline,
                            direction: zoneDirection === 'neutral' ? 'bullish' : zoneDirection,
                            extendRight: true,
                            label,
                        },
                    };

                    if (drawingTimeframe) {
                        drawing.timeframe = drawingTimeframe;
                    }

                    candidates.push({
                        type,
                        type_label: meta.name || type,
                        tag: meta.tag || type,
                        direction: zoneDirection,
                        top,
                        bottom,
                        mid: Number(((top + bottom) / 2).toFixed(Math.max(6, this.getAiDigits()))),
                        start_time: start,
                        end_time: end,
                        start_time_utc: this.formatAiUtcTime(start),
                        end_time_utc: this.formatAiUtcTime(end),
                        mitigated,
                        used: isUsed,
                        inversion: isInversion,
                        already_marked: alreadyMarked,
                        label,
                        points: drawing.points,
                        drawing,
                    });
                }

                const selected = candidates.sort((a, b) => b.start_time - a.start_time || b.end_time - a.end_time).slice(0, count);
                const zonesOut = selected.map((item) => ({
                    type: item.type,
                    type_label: item.type_label,
                    tag: item.tag,
                    direction: item.direction,
                    top: item.top,
                    bottom: item.bottom,
                    mid: item.mid,
                    height: Number((item.top - item.bottom).toFixed(Math.max(6, this.getAiDigits()))),
                    start_time: item.start_time,
                    end_time: item.end_time,
                    start_time_utc: item.start_time_utc,
                    end_time_utc: item.end_time_utc,
                    points: item.points,
                    label: item.label,
                    mitigated: item.mitigated,
                    used: item.used,
                    inversion: item.inversion,
                    already_marked: item.already_marked,
                }));
                const plotted = args.plot === true
                    ? await this.createDrawingsFromScanner(selected.map((item) => item.drawing), drawingTimeframe)
                    : { created_count: 0, drawings: [] };

                return {
                    algorithm: 'chart-fvg',
                    found: zonesOut.length,
                    available_matching: candidates.length,
                    direction,
                    types,
                    unused_only: unusedOnly,
                    source_timeframe: sourceTimeframe,
                    chart_timeframe: String(this.workspace?.timeframeToken || this.workspace?.timeframe || '') || null,
                    scanned_candles: candles.length,
                    zones: zonesOut,
                    ...plotted,
                    ...(zonesOut.length === 0 ? { note: `No qualifying FVG found in ${candles.length} ${sourceTimeframe || 'loaded'} candles with these filters (chart FVG algorithm).` } : {}),
                };
            }

            case 'scan_blocks': {
                this.requireFeatureAccess('blocks', 'Blocks');
                const { candles, sourceTimeframe, crossTimeframe } = await this.collectCandlesForScan(args);

                if (candles.length < 14) {
                    throw new Error('Block scan ke liye candles available nahi hain.');
                }

                const validTypes = Object.keys(BLOCK_BY_TYPE);
                const rawTypes = Array.isArray(args.types)
                    ? args.types.map((type) => String(type || '').trim().toUpperCase()).filter((type) => validTypes.includes(type))
                    : [];
                const customization = this.indicatorCustomizationForAi('blocks');
                const customTypes = customization.types && typeof customization.types === 'object'
                    ? customization.types
                    : DEFAULT_BLOCK_SETTINGS.types;
                const visibleTypes = validTypes.filter((key) => {
                    const item = customTypes?.[key];
                    if (item && typeof item === 'object' && typeof item.visible === 'boolean') {
                        return item.visible;
                    }
                    if (typeof item === 'boolean') {
                        return item;
                    }
                    return DEFAULT_BLOCK_SETTINGS.types[key]?.visible !== false;
                });
                const types = rawTypes.length > 0
                    ? Array.from(new Set(rawTypes))
                    : visibleTypes;
                const showUsed = customization.showUsed !== false;
                const greyUsed = customization.greyUsed !== false;
                const usedColor = /^#[0-9a-fA-F]{6}$/.test(customization.usedColor || '') ? customization.usedColor : DEFAULT_BLOCK_SETTINGS.usedColor;
                const usedLabel = typeof customization.usedLabel === 'string' ? customization.usedLabel.trim() : DEFAULT_BLOCK_SETTINGS.usedLabel;
                const forceUnused = args.unused_only === true || customization.unmitigatedOnly === true;
                const drawMidline = customization.midline === true;
                const rawFillOpacity = Number(customization.fillOpacity);
                const fillOpacity = Number.isFinite(rawFillOpacity) ? Math.min(60, Math.max(4, rawFillOpacity)) : DEFAULT_BLOCK_SETTINGS.fillOpacity;
                const direction = ['any', 'bullish', 'bearish'].includes(args.direction) ? args.direction : 'any';
                const count = Math.min(50, Math.max(1, Math.floor(Number(args.count) || 1)));
                const unusedOnly = args.unused_only === true;
                const drawingTimeframe = typeof args.drawing_timeframe === 'string' ? args.drawing_timeframe.trim() : '';
                const existingBoxes = this.aiFvgBoxes();
                const latestTime = Math.round(Number(candles[candles.length - 1].time));
                const blocks = computeBlockZones(candles, 1000);
                const codes = {
                    OB_BULL: 'OB+',
                    OB_BEAR: 'OB-',
                    BREAKER_BULL: 'BRK+',
                    BREAKER_BEAR: 'BRK-',
                    REJECT_BULL: 'RB+',
                    REJECT_BEAR: 'RB-',
                };
                const candidates = [];

                for (const block of blocks) {
                    const type = String(block?.type || '').toUpperCase();

                    if (!types.includes(type)) {
                        continue;
                    }

                    const side = type.endsWith('_BULL') ? 'bullish' : 'bearish';

                    if (direction !== 'any' && side !== direction) {
                        continue;
                    }

                    const start = Math.round(Number(block.timeStart ?? block.time_start ?? block.time));
                    const rawMitigation = Math.round(Number(block.mitigationTime ?? block.mitigation_time ?? latestTime));
                    const end = Number.isFinite(rawMitigation) && rawMitigation > start ? rawMitigation : latestTime;
                    const top = Number(block.top);
                    const bottom = Number(block.bottom);

                    if (![start, end, top, bottom].every(Number.isFinite) || top <= bottom) {
                        continue;
                    }

                    const meta = BLOCK_BY_TYPE[type] || {};
                    const typeCustomization = customTypes?.[type] && typeof customTypes[type] === 'object' ? customTypes[type] : {};
                    const mitigated = block.mitigated === true;
                    const isBreaker = type.startsWith('BREAKER_');
                    const isUsed = mitigated && !isBreaker;
                    const alreadyMarked = existingBoxes.some((box) => (
                        box.minTime <= end
                        && box.maxTime >= start
                        && box.minPrice <= top
                        && box.maxPrice >= bottom
                    ));

                    if (isUsed && !showUsed) {
                        continue;
                    }

                    if (forceUnused && (mitigated || alreadyMarked)) {
                        continue;
                    }

                    const compactSuffix = crossTimeframe ? ` ${sourceTimeframe}` : '';
                    const typeColor = /^#[0-9a-fA-F]{6}$/.test(typeCustomization.color || '') ? typeCustomization.color : (meta.accent || '#089981');
                    const typeLabel = typeof typeCustomization.label === 'string' && typeCustomization.label.trim() !== ''
                        ? typeCustomization.label.trim()
                        : (codes[type] || type);
                    const usedSuffix = isUsed && usedLabel !== '' ? ` · ${usedLabel}` : '';
                    const label = this.clipAiText(`${typeLabel}${compactSuffix} ${this.formatAiPrice(top)}-${this.formatAiPrice(bottom)}${usedSuffix}`, 80);
                    const color = isUsed && greyUsed ? usedColor : typeColor;
                    const drawing = {
                        tool: 'fvg_zone',
                        points: [
                            { time: start, price: top },
                            { time: end, price: bottom },
                        ],
                        settings: {
                            color,
                            width: 1,
                            fill: true,
                            fillOpacity,
                            midline: drawMidline,
                            direction: side,
                            extendRight: true,
                            label,
                        },
                    };

                    if (drawingTimeframe) {
                        drawing.timeframe = drawingTimeframe;
                    }

                    candidates.push({
                        type,
                        origin_type: block.originType || type,
                        type_label: meta.name || type,
                        tag: meta.tag || type,
                        direction: side,
                        top,
                        bottom,
                        mid: Number(((top + bottom) / 2).toFixed(Math.max(6, this.getAiDigits()))),
                        start_time: start,
                        end_time: end,
                        start_time_utc: this.formatAiUtcTime(start),
                        end_time_utc: this.formatAiUtcTime(end),
                        mitigated,
                        used: isUsed,
                        breaker: isBreaker,
                        already_marked: alreadyMarked,
                        label,
                        points: drawing.points,
                        drawing,
                    });
                }

                const selected = candidates.sort((a, b) => b.start_time - a.start_time || b.end_time - a.end_time).slice(0, count);
                const blocksOut = selected.map((item) => ({
                    type: item.type,
                    origin_type: item.origin_type,
                    type_label: item.type_label,
                    tag: item.tag,
                    direction: item.direction,
                    top: item.top,
                    bottom: item.bottom,
                    mid: item.mid,
                    height: Number((item.top - item.bottom).toFixed(Math.max(6, this.getAiDigits()))),
                    start_time: item.start_time,
                    end_time: item.end_time,
                    start_time_utc: item.start_time_utc,
                    end_time_utc: item.end_time_utc,
                    points: item.points,
                    label: item.label,
                    mitigated: item.mitigated,
                    used: item.used,
                    breaker: item.breaker,
                    already_marked: item.already_marked,
                }));
                const plotted = args.plot === true
                    ? await this.createDrawingsFromScanner(selected.map((item) => item.drawing), drawingTimeframe)
                    : { created_count: 0, drawings: [] };

                return {
                    algorithm: 'chart-blocks',
                    found: blocksOut.length,
                    available_matching: candidates.length,
                    direction,
                    types,
                    unused_only: unusedOnly,
                    source_timeframe: sourceTimeframe,
                    chart_timeframe: String(this.workspace?.timeframeToken || this.workspace?.timeframe || '') || null,
                    scanned_candles: candles.length,
                    blocks: blocksOut,
                    ...plotted,
                    ...(blocksOut.length === 0 ? { note: `No qualifying block found in ${candles.length} ${sourceTimeframe || 'loaded'} candles with these filters (chart Blocks algorithm).` } : {}),
                };
            }

            case 'scan_swings': {
                this.requireFeatureAccess('levels', 'Levels');
                const { candles, sourceTimeframe, crossTimeframe } = await this.collectCandlesForScan(args);

                if (candles.length < 5) {
                    throw new Error('Swing scan ke liye candles available nahi hain.');
                }

                const kind = ['high', 'low', 'both'].includes(args.kind) ? args.kind : 'both';
                const count = Math.min(50, Math.max(1, Math.floor(Number(args.count) || 3)));
                const includeBrokenRequested = args.include_broken !== false;
                const drawingTimeframe = typeof args.drawing_timeframe === 'string' ? args.drawing_timeframe.trim() : '';
                const customization = this.indicatorCustomizationForAi('levels');
                const customTypes = customization.types && typeof customization.types === 'object'
                    ? customization.types
                    : DEFAULT_SWING_LEVEL_SETTINGS.types;
                const typeConfigFor = (type) => {
                    const defaults = DEFAULT_SWING_LEVEL_SETTINGS.types[type] || { mark: true, line: true, color: '#94a3b8', label: type };
                    const raw = customTypes?.[type];

                    if (raw === true || raw === false) {
                        return { ...defaults, mark: raw, line: raw };
                    }

                    if (raw && typeof raw === 'object') {
                        return {
                            mark: raw.mark !== false,
                            line: raw.line !== false,
                            color: /^#[0-9a-fA-F]{6}$/.test(raw.color || '') ? raw.color : defaults.color,
                            label: typeof raw.label === 'string' ? raw.label : defaults.label,
                        };
                    }

                    return { ...defaults };
                };
                const validTypes = Object.keys(SWING_LEVEL_BY_TYPE);
                const rawTypes = Array.isArray(args.types)
                    ? args.types.map((type) => String(type || '').trim().toUpperCase()).filter((type) => validTypes.includes(type))
                    : [];
                const defaultTypes = kind === 'high' ? ['STH'] : kind === 'low' ? ['STL'] : ['STH', 'STL'];
                const requestedTypes = rawTypes.length > 0 ? Array.from(new Set(rawTypes)) : defaultTypes;
                const types = requestedTypes.filter((type) => {
                    const cfg = typeConfigFor(type);
                    return cfg.mark || cfg.line;
                });
                const configuredOutTypes = requestedTypes.filter((type) => !types.includes(type));
                const showUsed = customization.showUsed !== false;
                const greyUsed = customization.greyUsed !== false;
                const usedColor = /^#[0-9a-fA-F]{6}$/.test(customization.usedColor || '') ? customization.usedColor : DEFAULT_SWING_LEVEL_SETTINGS.usedColor;
                const usedLabel = typeof customization.usedLabel === 'string' ? customization.usedLabel.trim() : DEFAULT_SWING_LEVEL_SETTINGS.usedLabel;
                const includeBroken = includeBrokenRequested && showUsed;
                const allLevels = computeSwingLevels(candles, 5000);
                const matching = allLevels.filter((level) => types.includes(level.type) && (includeBroken || level.broken !== true));
                const latestTime = Math.round(Number(candles[candles.length - 1].time));
                const picks = [];

                for (const side of ['high', 'low']) {
                    const sideLevels = matching
                        .filter((level) => (SWING_LEVEL_BY_TYPE[level.type]?.side || (String(level.type).endsWith('H') ? 'high' : 'low')) === side)
                        .sort((a, b) => Number(a.time) - Number(b.time))
                        .slice(-count)
                        .reverse();
                    picks.push(...sideLevels);
                }

                picks.sort((a, b) => Number(b.time) - Number(a.time));

                const levelCounts = {};
                for (const level of allLevels) {
                    levelCounts[level.type] = (levelCounts[level.type] || 0) + 1;
                }

                const swings = [];
                const drawings = [];

                for (const level of picks) {
                    const meta = SWING_LEVEL_BY_TYPE[level.type] || { color: '#94a3b8', name: level.type };
                    const cfg = typeConfigFor(level.type);
                    const broken = level.broken === true;
                    const side = meta.side || (String(level.type).endsWith('H') ? 'high' : 'low');
                    const compactSuffix = crossTimeframe ? ` ${sourceTimeframe}` : '';
                    const baseLabel = cfg.label.trim() !== '' ? cfg.label.trim() : level.type;
                    const usedSuffix = broken && usedLabel !== '' ? ` · ${usedLabel}` : '';
                    const text = this.clipAiText(`${baseLabel} ${this.formatAiPrice(level.price)}${compactSuffix}${usedSuffix}`, 80);
                    const color = broken && greyUsed ? usedColor : cfg.color;
                    const mitigationTime = Math.round(Number(level.mitigationTime ?? level.mitigation_time ?? latestTime));
                    const drawingKinds = [];

                    if (cfg.line) {
                        const lineDrawing = {
                            tool: 'horizontal_line',
                            points: [{ time: latestTime, price: Number(level.price) }],
                            settings: {
                                color,
                                width: 2,
                                extendRight: true,
                                text,
                                textAlign: 'right',
                            },
                        };

                        if (drawingTimeframe) {
                            lineDrawing.timeframe = drawingTimeframe;
                        }

                        drawings.push(lineDrawing);
                        drawingKinds.push('line');
                    }

                    if (cfg.mark) {
                        const markDrawing = {
                            tool: 'candle_marker',
                            points: [{ time: Math.round(Number(level.time)), price: Number(level.price) }],
                            settings: {
                                color,
                                width: 1,
                                direction: side === 'high' ? 'bearish' : 'bullish',
                                pattern: level.type,
                                label: text,
                            },
                        };

                        if (drawingTimeframe) {
                            markDrawing.timeframe = drawingTimeframe;
                        }

                        drawings.push(markDrawing);
                        drawingKinds.push('mark');
                    }

                    swings.push({
                        type: level.type,
                        name: meta.name || level.type,
                        side,
                        price: Number(level.price),
                        swing_time: Math.round(Number(level.time)),
                        swing_time_utc: this.formatAiUtcTime(level.time),
                        broken,
                        mitigated: broken,
                        mitigation_time: mitigationTime,
                        mitigation_time_utc: this.formatAiUtcTime(mitigationTime),
                        label: text,
                        marked: cfg.mark,
                        lined: cfg.line,
                        drawing_kinds: drawingKinds,
                        color,
                    });
                }

                const plotted = args.plot === true
                    ? await this.createDrawingsFromScanner(drawings, drawingTimeframe)
                    : { created_count: 0, drawings: [] };

                return {
                    algorithm: 'chart-levels',
                    kind,
                    types,
                    configured_out_types: configuredOutTypes,
                    customization_applied: {
                        greyUsed,
                        showUsed,
                        usedColor,
                        usedLabel,
                    },
                    include_broken: includeBroken,
                    source_timeframe: sourceTimeframe,
                    chart_timeframe: String(this.workspace?.timeframeToken || this.workspace?.timeframe || '') || null,
                    scanned_candles: candles.length,
                    available_levels: allLevels.length,
                    level_counts: levelCounts,
                    found: swings.length,
                    swings,
                    ...plotted,
                    ...(swings.length === 0 ? { note: types.length === 0 ? `Requested types (${requestedTypes.join('/')}) are disabled in the saved Levels customization (mark and line both off).` : `No ${types.join('/')} levels found in ${candles.length} ${sourceTimeframe || 'loaded'} candles (chart Levels algorithm). Available types: ${Object.keys(levelCounts).join(', ') || 'none'}; try the matching types or include_broken:true.` } : {}),
                };
            }

            case 'scan_levels': {
                this.requireFeatureAccess('levels', 'Levels');
                const { candles, sourceTimeframe, crossTimeframe } = await this.collectCandlesForScan(args);

                if (candles.length < 5) {
                    throw new Error('Levels scan ke liye candles available nahi hain.');
                }

                const count = Math.min(20, Math.max(1, Math.floor(Number(args.count_per_side) || 2)));
                const drawingTimeframe = typeof args.drawing_timeframe === 'string' ? args.drawing_timeframe.trim() : '';
                const latest = candles[candles.length - 1];
                const current = Number(latest.close);
                const latestTime = Math.round(Number(latest.time));
                const swingLevels = computeSwingLevels(candles, 5000);
                const tolerance = Math.max(0.0001, Math.abs(current) * 0.00005);
                const dedupe = (items) => {
                    const unique = [];

                    for (const item of items) {
                        if (!unique.some((existing) => Math.abs(existing.price - item.price) < tolerance)) {
                            unique.push(item);
                        }
                    }

                    return unique;
                };
                const aboveCandidates = swingLevels
                    .filter((level) => (SWING_LEVEL_BY_TYPE[level.type]?.side || 'high') === 'high' && Number(level.price) > current)
                    .sort((a, b) => (
                        (Number(a.broken === true) - Number(b.broken === true))
                        || (Number(a.price) - Number(b.price))
                    ));
                const belowCandidates = swingLevels
                    .filter((level) => (SWING_LEVEL_BY_TYPE[level.type]?.side || 'low') === 'low' && Number(level.price) < current)
                    .sort((a, b) => (
                        (Number(a.broken === true) - Number(b.broken === true))
                        || (Number(b.price) - Number(a.price))
                    ));
                const above = dedupe(aboveCandidates).slice(0, count);
                const below = dedupe(belowCandidates).slice(0, count);

                if (above.length === 0) {
                    const top = [...candles].sort((a, b) => Number(b.high) - Number(a.high)).find((candle) => Number(candle.high) > current);

                    if (top) {
                        above.push({ time: Math.round(Number(top.time)), price: Number(top.high), type: '', broken: false, mitigationTime: latestTime });
                    }
                }

                if (below.length === 0) {
                    const bottom = [...candles].sort((a, b) => Number(a.low) - Number(b.low)).find((candle) => Number(candle.low) < current);

                    if (bottom) {
                        below.push({ time: Math.round(Number(bottom.time)), price: Number(bottom.low), type: '', broken: false, mitigationTime: latestTime });
                    }
                }

                const levels = [
                    ...above.map((level) => ({ type: 'resistance', label: 'Resistance', color: '#ef4444', level })),
                    ...below.map((level) => ({ type: 'support', label: 'Support', color: '#10b981', level })),
                ];
                const drawings = [];
                const resistance = [];
                const support = [];

                for (const item of levels) {
                    const level = item.level;
                    const compactSuffix = crossTimeframe ? ` ${sourceTimeframe}` : '';
                    const compactPrefix = item.type === 'resistance' ? 'R' : 'S';
                    const text = `${compactPrefix} ${this.formatAiPrice(level.price)}${compactSuffix}`;
                    const mitigationTime = Math.round(Number(level.mitigationTime ?? level.mitigation_time ?? latestTime));
                    const drawing = {
                        tool: 'horizontal_line',
                        points: [{ time: latestTime, price: Number(level.price) }],
                        settings: { color: item.color, width: 2, extendRight: true, text, textAlign: 'right' },
                    };

                    if (drawingTimeframe) {
                        drawing.timeframe = drawingTimeframe;
                    }

                    drawings.push(drawing);
                    const meta = {
                        price: Number(level.price),
                        swing_type: level.type || null,
                        broken: level.broken === true,
                        mitigated: level.broken === true,
                        mitigation_time: mitigationTime,
                        mitigation_time_utc: this.formatAiUtcTime(mitigationTime),
                        swing_time: Math.round(Number(level.time)),
                        swing_time_utc: this.formatAiUtcTime(level.time),
                        label: text,
                    };

                    if (item.type === 'resistance') {
                        resistance.push(meta);
                    } else {
                        support.push(meta);
                    }
                }

                const plotted = args.plot === true
                    ? await this.createDrawingsFromScanner(drawings, drawingTimeframe)
                    : { created_count: 0, drawings: [] };

                return {
                    algorithm: 'chart-levels-near-price',
                    current_price: current,
                    source_timeframe: sourceTimeframe,
                    chart_timeframe: String(this.workspace?.timeframeToken || this.workspace?.timeframe || '') || null,
                    scanned_candles: candles.length,
                    available_levels: swingLevels.length,
                    resistance,
                    support,
                    found: levels.length,
                    ...plotted,
                };
            }

            case 'scan_candle_patterns': {
                const { candles, sourceTimeframe, crossTimeframe } = await this.collectCandlesForScan(args);

                if (candles.length < 3) {
                    throw new Error('Pattern scan ke liye candles available nahi hain.');
                }

                const allowed = ['bullish_engulfing', 'bearish_engulfing', 'hammer', 'shooting_star', 'doji'];
                const pattern = allowed.includes(args.pattern) ? args.pattern : 'bullish_engulfing';
                const count = Math.min(20, Math.max(1, Math.floor(Number(args.count) || 1)));
                const drawingTimeframe = typeof args.drawing_timeframe === 'string' ? args.drawing_timeframe.trim() : '';
                const timeframeSuffix = crossTimeframe ? ` · ${sourceTimeframe}` : '';
                const matches = [];

                for (let i = 1; i < candles.length; i += 1) {
                    const previous = candles[i - 1];
                    const candle = candles[i];
                    const open = Number(candle.open);
                    const close = Number(candle.close);
                    const high = Number(candle.high);
                    const low = Number(candle.low);
                    const prevOpen = Number(previous.open);
                    const prevClose = Number(previous.close);
                    const range = high - low;
                    const body = Math.abs(close - open);
                    const upper = high - Math.max(open, close);
                    const lower = Math.min(open, close) - low;
                    let matched = false;

                    if (pattern === 'bullish_engulfing') {
                        matched = prevClose < prevOpen && close > open && open <= prevClose && close >= prevOpen && (close - open) > (prevOpen - prevClose);
                    } else if (pattern === 'bearish_engulfing') {
                        matched = prevClose > prevOpen && close < open && open >= prevClose && close <= prevOpen && (open - close) > (prevClose - prevOpen);
                    } else if (pattern === 'hammer') {
                        matched = range > 0 && lower >= 2 * body && upper <= body + range * 0.1 && body <= range * 0.35;
                    } else if (pattern === 'shooting_star') {
                        matched = range > 0 && upper >= 2 * body && lower <= body + range * 0.1 && body <= range * 0.35;
                    } else if (pattern === 'doji') {
                        matched = range > 0 && body <= range * 0.1;
                    }

                    if (matched) {
                        matches.push({ index: i, candle });
                    }
                }

                const labels = {
                    bullish_engulfing: ['Bullish Engulfing', 'bullish'],
                    bearish_engulfing: ['Bearish Engulfing', 'bearish'],
                    hammer: ['Hammer', 'bullish'],
                    shooting_star: ['Shooting Star', 'bearish'],
                    doji: ['Doji', 'neutral'],
                };
                const [patternLabel, patternDirection] = labels[pattern];
                const compactPatternLabels = {
                    bullish_engulfing: 'Bull Engulf',
                    bearish_engulfing: 'Bear Engulf',
                    hammer: 'Hammer',
                    shooting_star: 'Shoot Star',
                    doji: 'Doji',
                };
                const compactSuffix = crossTimeframe ? ` ${sourceTimeframe}` : '';
                const color = patternDirection === 'bullish' ? '#10b981' : patternDirection === 'bearish' ? '#ef4444' : '#f59e0b';
                const picks = matches.slice(-count).reverse();
                const results = [];
                const drawings = [];

                for (const pick of picks) {
                    const candle = pick.candle;
                    const price = patternDirection === 'bullish'
                        ? Number(candle.low)
                        : patternDirection === 'bearish'
                            ? Number(candle.high)
                            : Number(candle.close);
                    const text = `${compactPatternLabels[pattern] || patternLabel}${compactSuffix}`;
                    const drawing = {
                        tool: 'candle_marker',
                        points: [{ time: Math.round(Number(candle.time)), price }],
                        settings: { direction: patternDirection, pattern, label: text, color },
                    };

                    if (drawingTimeframe) {
                        drawing.timeframe = drawingTimeframe;
                    }

                    drawings.push(drawing);
                    results.push({
                        time: Math.round(Number(candle.time)),
                        time_utc: this.formatAiUtcTime(candle.time),
                        open: Number(candle.open),
                        high: Number(candle.high),
                        low: Number(candle.low),
                        close: Number(candle.close),
                        direction: patternDirection,
                        label: text,
                    });
                }

                const plotted = args.plot === true
                    ? await this.createDrawingsFromScanner(drawings, drawingTimeframe)
                    : { created_count: 0, drawings: [] };

                return {
                    pattern,
                    label: patternLabel,
                    source_timeframe: sourceTimeframe,
                    chart_timeframe: String(this.workspace?.timeframeToken || this.workspace?.timeframe || '') || null,
                    scanned_candles: candles.length,
                    found: results.length,
                    matches: results,
                    ...plotted,
                    ...(results.length === 0 ? { note: `No ${patternLabel} pattern found in ${sourceTimeframe || 'loaded'} candles.` } : {}),
                };
            }

            default:
                throw new Error(`Unknown chart tool: ${name}`);
        }
    }

    getAiDigits() {
        try {
            const context = this.workspace?.getChartContext ? this.workspace.getChartContext({ includeDrawings: false }) : null;

            return Math.max(0, Math.min(8, Number(context?.digits ?? 2)));
        } catch (error) {
            return 2;
        }
    }

    formatAiPrice(value) {
        const number = Number(value);

        if (!Number.isFinite(number)) {
            return 'n/a';
        }

        return number.toFixed(this.getAiDigits());
    }

    formatAiUtcTime(epoch) {
        const number = Number(epoch);

        if (!Number.isFinite(number)) {
            return '';
        }

        try {
            return new Date(number * 1000).toISOString().slice(11, 16);
        } catch (error) {
            return '';
        }
    }

    aiFvgBoxes() {
        const drawings = this.workspace?.listDrawingsForAi
            ? this.workspace.listDrawingsForAi({ latestFirst: true })
            : [];

        return drawings
            .filter((drawing) => drawing.tool === 'fvg_zone' && Array.isArray(drawing.points) && drawing.points.length >= 2)
            .map((drawing) => {
                const times = drawing.points.map((point) => Number(point.time)).filter(Number.isFinite);
                const prices = drawing.points.map((point) => Number(point.price)).filter(Number.isFinite);

                if (times.length === 0 || prices.length === 0) {
                    return null;
                }

                return {
                    minTime: Math.min(...times),
                    maxTime: Math.max(...times),
                    minPrice: Math.min(...prices),
                    maxPrice: Math.max(...prices),
                };
            })
            .filter(Boolean);
    }

    aiFindPivots(candles, strength) {
        const highs = [];
        const lows = [];

        for (let i = strength; i < candles.length - strength; i += 1) {
            const candle = candles[i];
            let isHigh = true;
            let isLow = true;

            for (let offset = 1; offset <= strength; offset += 1) {
                const before = candles[i - offset];
                const after = candles[i + offset];

                if (Number(before.high) >= Number(candle.high) || Number(after.high) >= Number(candle.high)) {
                    isHigh = false;
                }

                if (Number(before.low) <= Number(candle.low) || Number(after.low) <= Number(candle.low)) {
                    isLow = false;
                }

                if (!isHigh && !isLow) {
                    break;
                }
            }

            if (isHigh) {
                highs.push({ index: i, time: Math.round(Number(candle.time)), price: Number(candle.high) });
            }

            if (isLow) {
                lows.push({ index: i, time: Math.round(Number(candle.time)), price: Number(candle.low) });
            }
        }

        return { highs, lows };
    }

    async createDrawingsFromScanner(drawings, timeframe = '') {
        if (!Array.isArray(drawings) || drawings.length === 0) {
            return { created_count: 0, drawings: [] };
        }

        const options = {};

        if (typeof timeframe === 'string' && timeframe.trim() !== '') {
            options.timeframe = timeframe.trim();
        }

        const response = await this.workspace.runAiAction({ type: 'create_drawings', drawings, options });
        const created = Array.isArray(response?.created) ? response.created : [];

        return {
            created_count: created.length,
            drawings: created.map((drawing) => this.compactDrawingForTool(drawing)),
        };
    }

    handleStreamEvent(event, data) {
        switch (event) {
            case 'meta':
                if (data?.conversation_id) {
                    this.conversationId = data.conversation_id;
                }
                break;
            case 'reasoning':
                if (this.thinking) {
                    this.setStatus('Thinking deeply…');
                }
                break;
            case 'tool_calls':
                if (data?.conversation_id) {
                    this.conversationId = data.conversation_id;
                }
                this.pendingToolCalls = Array.isArray(data?.tool_calls) ? data.tool_calls : [];
                break;
            case 'delta':
                this.appendStreamText(String(data?.text || ''));
                break;
            case 'done':
                if (data?.conversation_id) {
                    this.conversationId = data.conversation_id;
                }
                this.finishReply(data || {});
                break;
            case 'error':
                this.failReply(data?.message || 'Mijan AI se reply nahi aa paya. Thodi der baad try karo.');
                break;
            default:
                break;
        }
    }

    appendStreamText(text) {
        if (!text || !this.typingEl) {
            return;
        }

        if (!this.streamingReply) {
            const bubble = this.typingEl.querySelector('.ai-msg__bubble');

            if (!bubble) {
                return;
            }

            bubble.innerHTML = '';
            const textEl = document.createElement('span');
            textEl.className = 'ai-msg__text ai-msg__text--markdown';
            bubble.append(textEl);
            this.streamingReply = { row: this.typingEl, bubble, textEl, rawText: '' };
            this.setStatus(this.userName ? `Writing for ${this.userName}…` : 'Writing…');
        }

        this.streamingReply.rawText += text;
        this.scheduleStreamRender();
    }

    scheduleStreamRender() {
        if (this.streamRenderFrame !== null) {
            return;
        }

        this.streamRenderFrame = window.requestAnimationFrame(() => {
            this.streamRenderFrame = null;
            const reply = this.streamingReply;

            if (!reply?.textEl) {
                return;
            }

            const stickToBottom = this.isNearMessagesBottom();
            reply.textEl.innerHTML = renderAiMarkdown(reply.rawText);

            if (stickToBottom) {
                this.scrollMessagesToBottom();
            }
        });
    }

    cancelStreamRender() {
        if (this.streamRenderFrame !== null) {
            window.cancelAnimationFrame(this.streamRenderFrame);
            this.streamRenderFrame = null;
        }
    }

    isNearMessagesBottom() {
        if (!this.messagesEl) {
            return true;
        }

        return this.messagesEl.scrollHeight - this.messagesEl.scrollTop - this.messagesEl.clientHeight < 90;
    }

    finishReply(data = {}) {
        this.cancelStreamRender();
        const reply = this.streamingReply;
        const raw = reply ? reply.rawText.trim() : '';

        if (reply) {
            if (reply.textEl) {
                reply.textEl.innerHTML = renderAiMarkdown(raw !== '' ? raw : 'Mujhe koi readable reply nahi mila. Dobara try karo.');
            }

            reply.row?.classList.remove('ai-msg--typing');
        } else {
            this.typingEl?.remove();
        }

        this.typingEl = null;
        this.streamingReply = null;
        this.thinking = false;
        this.setMascotState('success');
        this.setStatus('Ready');
        this.syncComposer();
        this.scrollMessagesToBottom();
        clearTimeout(this.stateResetTimer);
        this.stateResetTimer = window.setTimeout(() => {
            this.stateResetTimer = null;

            if (!this.thinking) {
                this.restoreBaseState();
            }
        }, 1800);
    }

    failReply(message) {
        this.cancelStreamRender();
        clearTimeout(this.typingTimer);
        this.typingTimer = null;
        this.typingEl?.remove();
        this.typingEl = null;
        this.streamingReply = null;
        this.thinking = false;
        this.appendMessage('assistant', message, [], { variant: 'error' });
        this.setMascotState('error');
        this.setStatus('Mijan AI unavailable');
        this.syncComposer();
        clearTimeout(this.stateResetTimer);
        this.stateResetTimer = window.setTimeout(() => {
            this.stateResetTimer = null;

            if (!this.thinking) {
                this.restoreBaseState();
            }
        }, 4200);
    }

    beginThinking() {
        clearTimeout(this.typingTimer);
        clearTimeout(this.stateResetTimer);
        this.stopThinking({ silent: true });
        this.thinking = true;
        this.streamingReply = null;
        this.setMascotState('thinking');
        this.setStatus(this.userName ? `Analysing for ${this.userName}…` : 'Thinking…');
        this.typingEl = document.createElement('div');
        this.typingEl.className = 'ai-msg ai-msg--assistant ai-msg--typing';
        this.typingEl.innerHTML = '<span class="ai-msg__avatar" aria-hidden="true">✦</span><span class="ai-msg__bubble"><span class="ai-typing-dots"><i></i><i></i><i></i></span></span>';
        this.messagesEl?.append(this.typingEl);
        this.scrollMessagesToBottom();
    }

    stopThinking({ silent = false } = {}) {
        clearTimeout(this.typingTimer);
        this.typingTimer = null;
        this.cancelStreamRender();

        if (this.abortController) {
            const controller = this.abortController;
            this.abortController = null;
            controller.abort();
        }

        const wasThinking = this.thinking;
        const reply = this.streamingReply;
        this.thinking = false;

        if (!silent && wasThinking) {
            if (reply) {
                const raw = reply.rawText.trim();

                if (raw !== '') {
                    if (reply.textEl) {
                        reply.textEl.innerHTML = renderAiMarkdown(raw);
                    }

                    reply.row?.classList.remove('ai-msg--typing');
                } else {
                    reply.row?.remove();
                    this.appendMessage('assistant', 'Stopped.');
                }
            } else {
                this.typingEl?.remove();
                this.appendMessage('assistant', 'Stopped.');
            }

            this.typingEl = null;
            this.streamingReply = null;
            this.setMascotState(this.isOpen ? 'listening' : 'idle');
            this.setStatus('Stopped');
            this.scrollMessagesToBottom();
        } else if (silent) {
            this.typingEl?.remove();
            this.typingEl = null;
            this.streamingReply = null;
        }

        this.syncComposer();
    }

    hideWelcome() {
        if (this.welcomeEl) {
            this.welcomeEl.hidden = true;
        }
    }

    appendMessage(role, text, attachments = [], options = {}) {
        if (!this.messagesEl) {
            return;
        }

        const variant = options.variant || '';
        const row = document.createElement('div');
        row.className = `ai-msg ai-msg--${role}${variant ? ` is-${variant}` : ''}`;

        if (role === 'assistant') {
            const avatar = document.createElement('span');
            avatar.className = 'ai-msg__avatar';
            avatar.setAttribute('aria-hidden', 'true');
            avatar.textContent = '✦';
            row.append(avatar);
        }

        const bubble = document.createElement('span');
        bubble.className = 'ai-msg__bubble';

        if (attachments.length > 0 && role === 'user') {
            bubble.classList.add('has-media');
            const grid = document.createElement('span');
            grid.className = 'ai-msg__images';

            attachments.forEach((att) => {
                const img = document.createElement('img');
                img.className = 'ai-msg__image';
                img.src = att.url;
                img.alt = att.name || 'Reference image';
                img.title = att.name || 'Reference image';
                img.loading = 'lazy';
                grid.append(img);
            });
            bubble.append(grid);
        }

        if (text) {
            const textEl = document.createElement('span');

            if (role === 'assistant' && variant !== 'error') {
                textEl.className = 'ai-msg__text ai-msg__text--markdown';
                textEl.innerHTML = renderAiMarkdown(text);
            } else {
                textEl.className = 'ai-msg__text';
                textEl.textContent = text;
            }

            bubble.append(textEl);
        }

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
        this.conversationId = null;
        this.messagesEl?.querySelectorAll('.ai-msg').forEach((el) => el.remove());
        this.clearAttachments({ revoke: true });
        this.revokeAllObjectUrls();
        this.hideAttachError();
        this.panel?.classList.remove('is-file-over');

        if (this.welcomeEl) {
            this.welcomeEl.hidden = false;
        }

        if (this.input) {
            this.input.value = '';
            this.resizeInput();
        }

        this.syncContext();
        this.syncComposer();
        this.setMascotState(this.isOpen ? 'listening' : 'idle');
        this.setStatus('Built-in tools');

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

    viewportSize() {
        return {
            width: Math.max(1, window.innerWidth || this.layer?.clientWidth || 1),
            height: Math.max(1, window.innerHeight || this.layer?.clientHeight || 1),
        };
    }

    defaultPromptSize() {
        const { width: viewportWidth, height: viewportHeight } = this.viewportSize();
        const margin = 10;
        const availableWidth = Math.max(1, viewportWidth - margin * 2);
        const availableHeight = Math.max(1, viewportHeight - margin * 2);
        const maxHeight = Math.min(BASE_PROMPT_HEIGHT, availableHeight);
        let width = Math.min(maxHeight * PROMPT_PORTRAIT_RATIO, availableWidth);
        let height = Math.min(availableHeight, width / PROMPT_PORTRAIT_RATIO);

        if (width > availableWidth) {
            width = availableWidth;
            height = Math.min(availableHeight, width / PROMPT_PORTRAIT_RATIO);
        }

        return {
            width: Math.max(1, Math.round(width)),
            height: Math.max(1, Math.round(height)),
        };
    }

    minPromptSize() {
        const fallback = this.defaultPromptSize();

        return {
            width: Math.max(1, Math.round(fallback.width * MIN_PROMPT_SIZE_RATIO)),
            height: Math.max(1, Math.round(fallback.height * MIN_PROMPT_SIZE_RATIO)),
        };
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

        const { width: viewportWidth, height: viewportHeight } = this.viewportSize();
        const maxLeft = Math.max(0, viewportWidth - this.panel.offsetWidth);
        const maxTop = Math.max(0, viewportHeight - this.panel.offsetHeight);
        const x = this.clamp(left, 0, maxLeft);
        const y = this.clamp(top, 0, maxTop);

        this.panel.style.left = `${x}px`;
        this.panel.style.top = `${y}px`;
        this.panel.style.right = 'auto';
        this.panel.style.bottom = 'auto';

        return { left: x, top: y };
    }

    setFontScale(scale) {
        if (!this.panel) {
            return;
        }

        const next = Math.round(this.clamp(scale, MIN_FONT_SCALE, MAX_FONT_SCALE) * 1000) / 1000;

        if (next === this.fontScale) {
            return;
        }

        this.fontScale = next;
        this.panel.style.setProperty('--ai-scale', String(next));
    }

    updateFontScale(width = this.panel?.offsetWidth) {
        if (!width) {
            return;
        }

        this.setFontScale(width / BASE_PROMPT_WIDTH);
        this.updateInputPlaceholder(width);
    }

    updateInputPlaceholder(width) {
        if (!this.input || !this.fullPlaceholder) {
            return;
        }

        const placeholder = width >= 260
            ? this.fullPlaceholder
            : (width >= 125 ? 'Ask Trader Bot…' : 'Ask AI…');

        if (this.input.getAttribute('placeholder') !== placeholder) {
            this.input.setAttribute('placeholder', placeholder);
        }
    }

    clearPanelSize() {
        if (!this.panel) {
            return;
        }

        this.panel.style.width = '';
        this.panel.style.height = '';
        this.panel.style.maxHeight = '';
        this.setFontScale(1);
    }

    setPanelSize(width, height) {
        if (!this.panel) {
            return null;
        }

        const { width: viewportWidth, height: viewportHeight } = this.viewportSize();
        const minSize = this.minPromptSize();
        const maxWidth = Math.max(1, viewportWidth);
        const maxHeight = Math.max(1, viewportHeight);
        const minWidth = Math.min(minSize.width, maxWidth);
        const minHeight = Math.min(minSize.height, maxHeight);
        const nextWidth = Math.round(this.clamp(width, minWidth, maxWidth));
        const nextHeight = Math.round(this.clamp(height, minHeight, maxHeight));

        this.panel.style.width = `${nextWidth}px`;
        this.panel.style.height = `${nextHeight}px`;
        this.panel.style.maxHeight = 'none';
        this.updateFontScale(nextWidth);

        return { width: nextWidth, height: nextHeight };
    }

    applyDefaultPromptPosition() {
        if (!this.panel) {
            return null;
        }

        const { width: viewportWidth, height: viewportHeight } = this.viewportSize();
        const width = this.panel.offsetWidth;
        const height = this.panel.offsetHeight;
        const margin = 10;
        const bottomGap = viewportHeight >= height + 92 + margin ? 92 : margin;
        const left = viewportWidth - width - margin;
        const top = viewportHeight - height - bottomGap;

        return this.positionPrompt(left, top);
    }

    applyPromptLayout() {
        if (!this.panel) {
            return;
        }

        const savedSize = this.readStore(PROMPT_SIZE_KEY);
        const savedPos = this.readStore(PROMPT_POSITION_KEY);
        const hasSavedSize = savedSize && Number.isFinite(savedSize.width) && Number.isFinite(savedSize.height);
        const hasSavedPos = savedPos && Number.isFinite(savedPos.left) && Number.isFinite(savedPos.top) && savedPos.v === GEOMETRY_STORAGE_VERSION;
        let appliedSize = null;

        if (hasSavedSize) {
            appliedSize = this.setPanelSize(savedSize.width, savedSize.height);

            if (appliedSize && (appliedSize.width !== savedSize.width || appliedSize.height !== savedSize.height || savedSize.v !== GEOMETRY_STORAGE_VERSION)) {
                this.writeStore(PROMPT_SIZE_KEY, { ...appliedSize, v: GEOMETRY_STORAGE_VERSION });
            }
        } else {
            appliedSize = this.applyDefaultPortraitSize();
        }

        if (hasSavedPos) {
            const pos = this.positionPrompt(savedPos.left, savedPos.top);

            if (pos && (pos.left !== savedPos.left || pos.top !== savedPos.top)) {
                this.writeStore(PROMPT_POSITION_KEY, { ...pos, v: GEOMETRY_STORAGE_VERSION });
            }
        } else {
            this.clearPanelInlinePosition();
            this.applyDefaultPromptPosition();
        }

        this.updateFontScale(appliedSize?.width || this.panel.offsetWidth);
    }

    applyDefaultPortraitSize() {
        if (!this.panel || !this.layer) {
            return null;
        }

        const size = this.defaultPromptSize();

        return this.setPanelSize(size.width, size.height);
    }

    positionMascot(left, top) {
        if (!this.mascot) {
            return null;
        }

        const { width: viewportWidth, height: viewportHeight } = this.viewportSize();
        const maxLeft = Math.max(0, viewportWidth - this.mascot.offsetWidth);
        const maxTop = Math.max(0, viewportHeight - this.mascot.offsetHeight);
        const x = this.clamp(left, 0, maxLeft);
        const y = this.clamp(top, 0, maxTop);

        this.mascot.style.left = `${x}px`;
        this.mascot.style.top = `${y}px`;
        this.mascot.style.right = 'auto';
        this.mascot.style.bottom = 'auto';

        return { left: x, top: y };
    }

    applyMascotPosition() {
        if (!this.mascot) {
            return;
        }

        const saved = this.readStore(MASCOT_POSITION_KEY);

        if (saved && Number.isFinite(saved.left) && Number.isFinite(saved.top) && saved.v === GEOMETRY_STORAGE_VERSION) {
            const pos = this.positionMascot(saved.left, saved.top);

            if (pos && (pos.left !== saved.left || pos.top !== saved.top)) {
                this.writeStore(MASCOT_POSITION_KEY, { ...pos, v: GEOMETRY_STORAGE_VERSION });
            }
        } else {
            this.mascot.style.left = '';
            this.mascot.style.top = '';
            this.mascot.style.right = '';
            this.mascot.style.bottom = '';
        }
    }

    clampInlinePositions() {
        if (!this.layer || this.panelResize || this.panelDrag) {
            return;
        }

        if (this.panel && this.isOpen && !this.isMaximized) {
            const width = Number.parseFloat(this.panel.style.width) || this.panel.offsetWidth;
            const height = Number.parseFloat(this.panel.style.height) || this.panel.offsetHeight;

            if (Number.isFinite(width) && Number.isFinite(height)) {
                const applied = this.setPanelSize(width, height);
                const savedSize = this.readStore(PROMPT_SIZE_KEY);

                if (savedSize && applied && (applied.width !== savedSize.width || applied.height !== savedSize.height)) {
                    this.writeStore(PROMPT_SIZE_KEY, { ...applied, v: GEOMETRY_STORAGE_VERSION });
                }
            }

            const left = Number.parseFloat(this.panel.style.left);
            const top = Number.parseFloat(this.panel.style.top);

            if (Number.isFinite(left) && Number.isFinite(top)) {
                const pos = this.positionPrompt(left, top);
                const saved = this.readStore(PROMPT_POSITION_KEY);

                if (saved && pos && (pos.left !== saved.left || pos.top !== saved.top)) {
                    this.writeStore(PROMPT_POSITION_KEY, { ...pos, v: GEOMETRY_STORAGE_VERSION });
                }
            }
        }

        if (this.mascot) {
            const left = Number.parseFloat(this.mascot.style.left);
            const top = Number.parseFloat(this.mascot.style.top);

            if (Number.isFinite(left) && Number.isFinite(top)) {
                const pos = this.positionMascot(left, top);
                const saved = this.readStore(MASCOT_POSITION_KEY);

                if (saved && pos && (pos.left !== saved.left || pos.top !== saved.top)) {
                    this.writeStore(MASCOT_POSITION_KEY, { ...pos, v: GEOMETRY_STORAGE_VERSION });
                }
            }
        }
    }

    handleResize() {
        if (!this.layer || this.panelResize || this.panelDrag) {
            return;
        }

        if (this.isMaximized) {
            this.updateFontScale();
        } else if (this.isOpen) {
            this.applyPromptLayout();
        }

        this.applyMascotPosition();
    }

    startPanelResize(event, direction = 'br') {
        if (this.isMaximized || !this.panel || (event.pointerType === 'mouse' && event.button !== 0)) {
            return;
        }

        event.preventDefault();
        event.stopPropagation();

        const panelRect = this.panel.getBoundingClientRect();
        const left = panelRect.left;
        const top = panelRect.top;
        const startWidth = panelRect.width;
        const startHeight = panelRect.height;

        this.panelResize = {
            direction: direction === 'tl' ? 'tl' : 'br',
            pointerId: event.pointerId,
            startX: event.clientX,
            startY: event.clientY,
            startWidth,
            startHeight,
            left,
            top,
            right: left + startWidth,
            bottom: top + startHeight,
            last: null,
        };

        this.panel.style.left = `${left}px`;
        this.panel.style.top = `${top}px`;
        this.panel.style.right = 'auto';
        this.panel.style.bottom = 'auto';
        this.panel.style.width = `${startWidth}px`;
        this.panel.style.height = `${startHeight}px`;
        this.panel.style.maxHeight = 'none';
        this.panel.classList.add('is-resizing');
        this.layer.classList.add('is-resizing');

        const onMove = (moveEvent) => {
            if (!this.panelResize || moveEvent.pointerId !== this.panelResize.pointerId) {
                return;
            }

            const dx = moveEvent.clientX - this.panelResize.startX;
            const dy = moveEvent.clientY - this.panelResize.startY;
            const { width: viewportWidth, height: viewportHeight } = this.viewportSize();
            const minSize = this.minPromptSize();
            let nextLeft = this.panelResize.left;
            let nextTop = this.panelResize.top;
            let width;
            let height;

            if (this.panelResize.direction === 'tl') {
                const maxWidth = Math.max(1, Math.min(viewportWidth, this.panelResize.right));
                const maxHeight = Math.max(1, Math.min(viewportHeight, this.panelResize.bottom));
                const minWidth = Math.min(minSize.width, maxWidth);
                const minHeight = Math.min(minSize.height, maxHeight);
                width = Math.round(this.clamp(this.panelResize.startWidth - dx, minWidth, maxWidth));
                height = Math.round(this.clamp(this.panelResize.startHeight - dy, minHeight, maxHeight));
                nextLeft = Math.max(0, this.panelResize.right - width);
                nextTop = Math.max(0, this.panelResize.bottom - height);
            } else {
                const maxWidth = Math.max(1, viewportWidth - this.panelResize.left);
                const maxHeight = Math.max(1, viewportHeight - this.panelResize.top);
                const minWidth = Math.min(minSize.width, maxWidth);
                const minHeight = Math.min(minSize.height, maxHeight);
                width = Math.round(this.clamp(this.panelResize.startWidth + dx, minWidth, maxWidth));
                height = Math.round(this.clamp(this.panelResize.startHeight + dy, minHeight, maxHeight));
                nextLeft = this.panelResize.left;
                nextTop = this.panelResize.top;
            }

            nextLeft = Math.round(nextLeft);
            nextTop = Math.round(nextTop);

            this.panel.style.left = `${nextLeft}px`;
            this.panel.style.top = `${nextTop}px`;
            this.panel.style.width = `${width}px`;
            this.panel.style.height = `${height}px`;
            this.panel.style.maxHeight = 'none';
            this.updateFontScale(width);
            this.panelResize.last = { width, height, left: nextLeft, top: nextTop };
            moveEvent.preventDefault();
        };

        const onEnd = (endEvent) => {
            if (this.panelResize && endEvent.pointerId !== this.panelResize.pointerId) {
                return;
            }

            window.removeEventListener('pointermove', onMove, true);
            window.removeEventListener('pointerup', onEnd, true);
            window.removeEventListener('pointercancel', onEnd, true);
            this.panel?.classList.remove('is-resizing');
            this.layer?.classList.remove('is-resizing');

            if (this.panelResize?.last) {
                const { left: endLeft, top: endTop, width, height } = this.panelResize.last;
                this.writeStore(PROMPT_SIZE_KEY, { width, height, v: GEOMETRY_STORAGE_VERSION });
                this.writeStore(PROMPT_POSITION_KEY, { left: endLeft, top: endTop, v: GEOMETRY_STORAGE_VERSION });
            }

            this.panelResize = null;
        };

        window.addEventListener('pointermove', onMove, true);
        window.addEventListener('pointerup', onEnd, true);
        window.addEventListener('pointercancel', onEnd, true);
    }

    startPanelDrag(event) {
        if (this.isMaximized || !this.panel || (event.pointerType === 'mouse' && event.button !== 0)) {
            return;
        }

        if (event.target.closest?.('button, select, input, textarea, a, label, [data-ai-resize]')) {
            return;
        }

        const panelRect = this.panel.getBoundingClientRect();

        this.panelDrag = {
            pointerId: event.pointerId,
            startX: event.clientX,
            startY: event.clientY,
            left: panelRect.left,
            top: panelRect.top,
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
                this.writeStore(PROMPT_POSITION_KEY, {
                    left: Math.round(this.panelDrag.last.left),
                    top: Math.round(this.panelDrag.last.top),
                    v: GEOMETRY_STORAGE_VERSION,
                });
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

        this.mascotDrag = {
            pointerId: event.pointerId,
            startX: event.clientX,
            startY: event.clientY,
            left: mascotRect.left,
            top: mascotRect.top,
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
                this.writeStore(MASCOT_POSITION_KEY, {
                    left: Math.round(this.mascotDrag.last.left),
                    top: Math.round(this.mascotDrag.last.top),
                    v: GEOMETRY_STORAGE_VERSION,
                });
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
        clearTimeout(this.attachErrorTimer);
        this.clearReactTimer();
        this.cancelStreamRender();

        if (this.abortController) {
            this.abortController.abort();
            this.abortController = null;
        }

        this.revokeAllObjectUrls();
        this.typingTimer = null;
        this.stateResetTimer = null;
        this.attachErrorTimer = null;
        this.typingEl = null;
        this.streamingReply = null;

        if (!this.layer) {
            return;
        }

        if (this.lookFrame !== null) {
            window.cancelAnimationFrame(this.lookFrame);
            this.lookFrame = null;
        }

        if (this.resizeFrame !== null) {
            window.cancelAnimationFrame(this.resizeFrame);
            this.resizeFrame = null;
        }

        this.mascot?.removeEventListener('click', this.onMascotClick);
        this.maximizeBtn?.removeEventListener('click', this.onMaximizeClick);
        this.resizeHandles.forEach((handle) => handle.removeEventListener('pointerdown', this.onPanelResizeStart));
        this.mascot?.removeEventListener('pointerenter', this.onMascotEnter);
        this.mascot?.removeEventListener('pointerleave', this.onMascotLeave);
        this.attachBtn?.removeEventListener('click', this.onAttachClick);
        this.fileInput?.removeEventListener('change', this.onFileInputChange);
        this.attachmentsEl?.removeEventListener('click', this.onAttachmentsClick);
        this.input?.removeEventListener('paste', this.onPaste);
        this.panel?.removeEventListener('dragenter', this.onPanelDragOver);
        this.panel?.removeEventListener('dragover', this.onPanelDragOver);
        this.panel?.removeEventListener('dragleave', this.onPanelDragLeave);
        this.panel?.removeEventListener('drop', this.onPanelDrop);
        document.removeEventListener('keydown', this.onKeydown, true);
        window.removeEventListener('keyup', this.onShortcutKeyUp);
        window.removeEventListener('blur', this.onShortcutBlur);
        window.removeEventListener('pointermove', this.onPointerMove, { passive: true });
        window.removeEventListener('resize', this.onResize);
        this.resizeObserver?.disconnect();
        this.resizeObserver = null;
    }
}
