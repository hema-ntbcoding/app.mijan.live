@php
    $aiUser = auth()->user();
    $aiFirstName = trim((string) ($aiUser?->first_name ?? ''));
    $aiLastName = trim((string) ($aiUser?->last_name ?? ''));
    $aiUserName = $aiFirstName !== '' ? $aiFirstName : trim((string) ($aiUser?->username ?? ''));
    $aiUserInitials = '';

    if ($aiFirstName !== '' || $aiLastName !== '') {
        $aiUserInitials = strtoupper(mb_substr($aiFirstName, 0, 1).mb_substr($aiLastName, 0, 1));
    } elseif ($aiUserName !== '') {
        $aiUserInitials = strtoupper(mb_substr($aiUserName, 0, 2));
    }

    if ($aiUserInitials === '') {
        $aiUserInitials = '✦';
    }
@endphp

{{-- Mijan AI — floating mascot + Magic Prompt Box (streaming chat via server-side gateway) --}}
<div data-ai-layer class="ai-layer" data-ai-user-name="{{ $aiUserName }}">

    {{-- Floating brand mascot: eyes follow the cursor, click opens the prompt box --}}
    <button type="button" data-ai-mascot class="ai-mascot" aria-label="Ask Mijan AI" aria-expanded="false" aria-controls="mijan-ai-prompt" title="Ask Mijan AI · Space + M" data-state="idle">
        <span class="ai-mascot__halo" aria-hidden="true"></span>
        <span class="ai-mascot__face" aria-hidden="true">
            <svg viewBox="0 0 48 48" fill="none" class="ai-mascot__svg">
                <circle class="ai-mascot__antenna-dot" cx="24" cy="4.6" r="2.35" />
                <path class="ai-mascot__antenna" d="M24 7.1v3.4" />
                <rect class="ai-mascot__ear ai-mascot__ear--left" x="3.6" y="20.2" width="3.7" height="9" rx="1.85" />
                <rect class="ai-mascot__ear ai-mascot__ear--right" x="40.7" y="20.2" width="3.7" height="9" rx="1.85" />
                <rect class="ai-mascot__visor" x="7" y="11.4" width="34" height="27.6" rx="10" />
                <path class="ai-mascot__brow ai-mascot__brow--left" d="M13.6 17.2c1.7-.8 3.3-.8 4.8-.1" />
                <path class="ai-mascot__brow ai-mascot__brow--right" d="M29.6 17.1c1.5-.7 3.1-.7 4.8.1" />
                <g class="ai-mascot__eyes">
                    <g class="ai-mascot__eye">
                        <ellipse class="ai-mascot__eye-white" cx="17.2" cy="23.3" rx="3.7" ry="4.4" />
                        <circle class="ai-mascot__pupil" cx="17.2" cy="23.3" r="1.95" />
                    </g>
                    <g class="ai-mascot__eye">
                        <ellipse class="ai-mascot__eye-white" cx="30.8" cy="23.3" rx="3.7" ry="4.4" />
                        <circle class="ai-mascot__pupil" cx="30.8" cy="23.3" r="1.95" />
                    </g>
                </g>
                <ellipse class="ai-mascot__cheek ai-mascot__cheek--left" cx="12.7" cy="28.8" rx="2.6" ry="1.7" />
                <ellipse class="ai-mascot__cheek ai-mascot__cheek--right" cx="35.3" cy="28.8" rx="2.6" ry="1.7" />
                <path class="ai-mascot__mouth ai-mascot__mouth--idle" d="M18.8 31.7c1.7 2 3.4 2.9 5.2 2.9s3.5-.9 5.2-2.9" />
                <circle class="ai-mascot__mouth ai-mascot__mouth--listening" cx="24" cy="33" r="1.85" />
                <circle class="ai-mascot__mouth ai-mascot__mouth--curious" cx="24" cy="32.7" r="1.6" />
                <path class="ai-mascot__mouth ai-mascot__mouth--focused" d="M21 32.7h6" />
                <path class="ai-mascot__mouth ai-mascot__mouth--happy" d="M18.2 30.9c1.8 2.4 3.7 3.6 5.8 3.6s4-1.2 5.8-3.6" />
                <path class="ai-mascot__mouth ai-mascot__mouth--excited" d="M17.8 30.5h12.4c-.5 3.4-2.8 5.3-6.2 5.3s-5.7-1.9-6.2-5.3z" />
                <path class="ai-mascot__mouth ai-mascot__mouth--thinking" d="M20 33h8" />
                <path class="ai-mascot__mouth ai-mascot__mouth--success" d="M17.8 30.8c1.8 2.7 3.9 4 6.2 4s4.4-1.3 6.2-4" />
                <path class="ai-mascot__mouth ai-mascot__mouth--error" d="M19.5 34c1.5-1.8 3-2.6 4.5-2.6s3 .8 4.5 2.6" />
            </svg>
        </span>
        <span class="ai-mascot__spark" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l1.7 5.3L19 10l-5.3 1.7L12 17l-1.7-5.3L5 10l5.3-1.7L12 3z" /></svg>
        </span>
        <span class="ai-mascot__pill" aria-hidden="true">
            <span class="ai-mascot__pill-spark">✦</span>
            <span>Ask Mijan AI</span>
            <kbd>Space M</kbd>
        </span>
    </button>

    <section id="mijan-ai-prompt" data-ai-prompt class="ai-prompt" role="dialog" aria-modal="false" aria-labelledby="mijan-ai-title" hidden>
        <header class="ai-prompt__header" data-ai-drag>
            <span class="ai-avatar" data-ai-avatar data-state="idle" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none">
                    <circle cx="12" cy="2.8" r="1.5" fill="currentColor" />
                    <path d="M12 4.5v1.2" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" />
                    <rect x="2.4" y="10.2" width="1.9" height="4.6" rx="0.95" fill="currentColor" fill-opacity=".85" />
                    <rect x="19.7" y="10.2" width="1.9" height="4.6" rx="0.95" fill="currentColor" fill-opacity=".85" />
                    <rect x="4.3" y="5.5" width="15.4" height="13.9" rx="4.7" fill="currentColor" fill-opacity=".2" stroke="currentColor" stroke-width="1.7" />
                    <circle cx="9.1" cy="11.9" r="1.45" fill="currentColor" />
                    <circle cx="14.9" cy="11.9" r="1.45" fill="currentColor" />
                    <path d="M9.5 16h5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" />
                </svg>
            </span>
            <div class="ai-prompt__heading">
                <h3 id="mijan-ai-title" class="ai-prompt__title">Mijan AI <span class="ai-prompt__badge">Trader Bot</span></h3>
                <p class="ai-prompt__subtitle" data-ai-status>Ready to help</p>
            </div>
            <div class="ai-prompt__actions">
                <button type="button" data-ai-maximize class="ai-icon-btn" aria-label="Expand Mijan AI panel to chart area" aria-pressed="false" title="Expand to chart area">
                    <svg data-ai-maximize-expand viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8.5 4.5H4.5v4" /><path d="M15.5 4.5h4v4" /><path d="M8.5 19.5H4.5v-4" /><path d="M15.5 19.5h4v-4" /></svg>
                    <svg data-ai-maximize-restore class="hidden" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 4.5V9H4.5" /><path d="M15 4.5V9h4.5" /><path d="M9 19.5V15H4.5" /><path d="M15 19.5V15h4.5" /></svg>
                </button>
                <button type="button" data-ai-reset class="ai-icon-btn" aria-label="Start new chat" title="New chat">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 12a8 8 0 1 0 2.3-5.6L4 8.6" /><path d="M4 4v4.6h4.6" /></svg>
                </button>
                <button type="button" data-ai-close class="ai-icon-btn" aria-label="Minimize AI prompt" title="Minimize (Esc)">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 12h12" /></svg>
                </button>
            </div>
        </header>

        <div class="ai-prompt__context">
            <span class="ai-context-label">Context</span>
            <span class="ai-context-chip" data-ai-context-symbol title="Current chart instrument">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h10" /></svg>
                <span data-ai-context-symbol-label>—</span>
            </span>
            <span class="ai-context-chip ai-context-chip--tf" data-ai-context-timeframe title="Current timeframe">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="8.2" /><path d="M12 7.6V12l3 1.8" /></svg>
                <span data-ai-context-timeframe-label>—</span>
            </span>
            <span class="ai-context-chip ai-context-chip--tools" title="AI uses built-in chart tools first">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l1.7 5.3L19 10l-5.3 1.7L12 17l-1.7-5.3L5 10l5.3-1.7L12 3z" /></svg>
                Built-in tools
            </span>
        </div>

        <div class="ai-prompt__messages" data-ai-messages role="log" aria-live="polite">
            <div class="ai-welcome" data-ai-welcome>
                <div class="ai-welcome__intro">
                    <span class="ai-welcome__avatar" aria-hidden="true">
                        <span class="ai-welcome__avatar-ring"></span>
                        <span class="ai-welcome__avatar-core">{{ $aiUserInitials }}</span>
                    </span>
                    <div class="ai-welcome__intro-copy">
                        <p class="ai-welcome__title">
                            <span data-ai-welcome-title>{{ $aiUserName !== '' ? 'Hello, '.$aiUserName : 'Hello' }}</span>
                            <span class="ai-welcome__title-spark" aria-hidden="true">✦</span>
                        </p>
                        <p class="ai-welcome__sub">Trader Bot · ready to help</p>
                    </div>
                </div>
                <div class="ai-prompt-list">
                    <div class="ai-prompt-list__head">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l1.7 5.3L19 10l-5.3 1.7L12 17l-1.7-5.3L5 10l5.3-1.7L12 3z" /></svg>
                        Quick prompts
                    </div>
                    <button type="button" class="ai-prompt-item" data-ai-suggestion="Latest 3 STH mark karo" data-ai-suggestion-template="Latest 3 STH mark karo {chart} pe">
                        <span class="ai-prompt-item__icon ai-prompt-item__icon--emerald" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M4 18l5-5 3.5 3.5L20 8" /><path d="M15 8h5v5" /></svg></span>
                        <span class="ai-prompt-item__text">Latest 3 STH mark karo</span>
                        <svg class="ai-prompt-item__arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 6l6 6-6 6" /></svg>
                    </button>
                    <button type="button" class="ai-prompt-item" data-ai-suggestion="Latest unused FVG mark karo — top ya bottom jo valid ho" data-ai-suggestion-template="Latest unused FVG mark karo {chart} pe — top ya bottom jo valid ho">
                        <span class="ai-prompt-item__icon ai-prompt-item__icon--violet" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="6" width="16" height="5" rx="1.6" /><rect x="4" y="13" width="16" height="5" rx="1.6" /></svg></span>
                        <span class="ai-prompt-item__text">Latest unused FVG mark karo</span>
                        <svg class="ai-prompt-item__arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 6l6 6-6 6" /></svg>
                    </button>
                    <button type="button" class="ai-prompt-item" data-ai-suggestion="Latest bullish engulfing candle mark karo" data-ai-suggestion-template="Latest bullish engulfing candle mark karo {chart} pe">
                        <span class="ai-prompt-item__icon ai-prompt-item__icon--amber" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M7 8v10M7 6v2M4.6 10h4.8v6H4.6zM17 4v12M17 18v-2M14.6 8h4.8v8h-4.8z" /></svg></span>
                        <span class="ai-prompt-item__text">Bullish engulfing candle mark karo</span>
                        <svg class="ai-prompt-item__arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 6l6 6-6 6" /></svg>
                    </button>
                    <button type="button" class="ai-prompt-item" data-ai-suggestion="Key support & resistance mark karo" data-ai-suggestion-template="Key support aur resistance levels mark karo {chart} pe">
                        <span class="ai-prompt-item__icon ai-prompt-item__icon--sky" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M4 8h16M4 16h16" /><path d="M8 8v8M16 16V8" /></svg></span>
                        <span class="ai-prompt-item__text">Key support &amp; resistance mark karo</span>
                        <svg class="ai-prompt-item__arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 6l6 6-6 6" /></svg>
                    </button>
                    <button type="button" class="ai-prompt-item" data-ai-suggestion="Trend aur structure samjhao" data-ai-suggestion-template="{chart} ka current trend aur price structure simple Hinglish me samjhao">
                        <span class="ai-prompt-item__icon ai-prompt-item__icon--emerald" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7h16M4 12h10M4 17h6" /></svg></span>
                        <span class="ai-prompt-item__text">Trend aur structure samjhao</span>
                        <svg class="ai-prompt-item__arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 6l6 6-6 6" /></svg>
                    </button>
                    <button type="button" class="ai-prompt-item" data-ai-suggestion="Risk-reward entry aur SL batao" data-ai-suggestion-template="{chart} par current setup ke liye risk-reward ke hisaab se entry aur stop loss batao">
                        <span class="ai-prompt-item__icon ai-prompt-item__icon--amber" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="7" /><path d="M12 5v4M12 15v4M5 12h4M15 12h4" /></svg></span>
                        <span class="ai-prompt-item__text">Risk-reward entry aur SL batao</span>
                        <svg class="ai-prompt-item__arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 6l6 6-6 6" /></svg>
                    </button>
                </div>
            </div>        </div>

        <form class="ai-composer" data-ai-form autocomplete="off">
            <div class="ai-composer__attachments" data-ai-attachments hidden></div>
            <p class="ai-composer__error" data-ai-attach-error role="alert" hidden></p>
            <div class="ai-composer__box">
                <button type="button" data-ai-attach class="ai-composer__attach" aria-label="Attach reference image" title="Attach reference image (PNG, JPG, WEBP · max 4 × 5 MB)">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3.5" y="4.5" width="17" height="15" rx="3" /><circle cx="9" cy="10" r="1.5" /><path d="M5.5 17l4.5-4.4 3.4 3.2 2.2-2.1 3 2.8" /></svg>
                </button>
                <input type="file" data-ai-file-input class="hidden" accept="image/png,image/jpeg,image/webp,image/gif,image/avif" multiple />
                <textarea data-ai-input rows="1" maxlength="600" placeholder="{{ $aiUserName !== '' ? 'Ask Trader Bot, '.$aiUserName.'…' : 'Ask Trader Bot…' }}" aria-label="Ask Mijan AI"></textarea>
                <button type="button" data-ai-stop class="ai-composer__stop" aria-label="Stop generating" title="Stop" hidden>
                    <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><rect x="7" y="7" width="10" height="10" rx="2.2" /></svg>
                </button>
                <button type="submit" data-ai-send class="ai-composer__send" aria-label="Send prompt" title="Send" disabled>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 19V5" /><path d="M6 11l6-6 6 6" /></svg>
                </button>
            </div>
            <div class="ai-composer__meta">
                <span>Enter to send · Shift+Enter for a new line</span>
                <span class="ai-composer__disclaimer">AI can make mistakes</span>
            </div>
        </form>

        <button type="button" data-ai-resize="tl" class="ai-prompt__resize ai-prompt__resize--tl" aria-label="Resize Mijan AI panel from top-left" title="Drag to resize">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" aria-hidden="true"><path d="M5 15L15 5" /><path d="M5 9L9 5" /></svg>
        </button>
        <button type="button" data-ai-resize="br" class="ai-prompt__resize ai-prompt__resize--br" aria-label="Resize Mijan AI panel from bottom-right" title="Drag to resize">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" aria-hidden="true"><path d="M8 20L20 8" /><path d="M14 20L20 14" /></svg>
        </button>
    </section>
</div>
