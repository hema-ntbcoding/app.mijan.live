{{-- Fast Entry Deck — floating keypad-style paper trading panel (draggable + resizable, position saved per device) --}}
<div data-chart-fast-entry-deck id="chart-fast-entry-deck" class="chart-deck" hidden aria-label="Fast Entry Deck">
    <div class="chart-deck__grip" data-deck-drag title="Drag to move · double-click to reset position & size">
        <span class="chart-deck__grip-dots" aria-hidden="true">
            <svg viewBox="0 0 10 16" fill="currentColor"><circle cx="2.5" cy="2.5" r="1.2"/><circle cx="7.5" cy="2.5" r="1.2"/><circle cx="2.5" cy="8" r="1.2"/><circle cx="7.5" cy="8" r="1.2"/><circle cx="2.5" cy="13.5" r="1.2"/><circle cx="7.5" cy="13.5" r="1.2"/></svg>
        </span>
        <span class="chart-deck__title">Fast Entry</span>
        <span class="chart-deck__symbol-badge" data-deck-symbol-label>—</span>
        <span class="chart-deck__live-dot" data-deck-live-dot title="Paper engine live"></span>
    </div>

    <div class="chart-deck__body">
        {{-- Account row --}}
        <div class="chart-deck__account">
            <select data-deck-account class="chart-deck__account-select" aria-label="Paper account"></select>
            <a data-deck-accounts-link href="#" class="chart-deck__account-link" title="Manage paper accounts" aria-label="Manage paper accounts">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
            </a>
        </div>

        {{-- No active paper account --}}
        <div class="chart-deck__empty" data-deck-empty hidden>
            <p class="chart-deck__empty-title">Koi active paper account nahi hai</p>
            <p class="chart-deck__empty-text">Trade shuru karne ke liye pehle ek paper account banao — USD ya INR (Fyers), apne instruments ke saath.</p>
            <a data-deck-empty-link href="#" class="chart-deck__empty-btn">Create paper account</a>
        </div>

        {{-- Cockpit tabs: New Order | Positions --}}
        <div class="chart-deck__tabs" role="tablist" aria-label="Fast Entry panels">
            <button type="button" role="tab" class="chart-deck__tab is-active" data-deck-tab="order" id="chart-deck-tab-order" aria-selected="true" aria-controls="chart-deck-panel-order">New Order</button>
            <button type="button" role="tab" class="chart-deck__tab" data-deck-tab="positions" id="chart-deck-tab-positions" aria-selected="false" aria-controls="chart-deck-panel-positions">Positions <span class="chart-deck__tab-badge" data-deck-tab-positions-badge>0</span></button>
        </div>

        {{-- New Order panel --}}
        <div class="chart-deck__panel" data-deck-panel="order" id="chart-deck-panel-order" role="tabpanel" aria-labelledby="chart-deck-tab-order">
            {{-- Live account stats --}}
            <div class="chart-deck__stats">
                <div class="chart-deck__stat">
                    <span class="chart-deck__stat-label">Balance</span>
                    <span class="chart-deck__stat-value" data-deck-balance>—</span>
                </div>
                <div class="chart-deck__stat">
                    <span class="chart-deck__stat-label">Equity</span>
                    <span class="chart-deck__stat-value" data-deck-equity>—</span>
                </div>
                <div class="chart-deck__stat">
                    <span class="chart-deck__stat-label">Floating</span>
                    <span class="chart-deck__stat-value" data-deck-floating>—</span>
                </div>
                <div class="chart-deck__stat">
                    <span class="chart-deck__stat-label">Free margin</span>
                    <span class="chart-deck__stat-value" data-deck-free>—</span>
                </div>
            </div>

            {{-- Light account status / order activity summary --}}
            <div class="chart-deck__statusline" data-deck-statusline>
                <span class="chart-deck__status-pill" data-deck-orders-summary>Orders 0/0 filled</span>
                <span class="chart-deck__status-pill" data-deck-open-summary>0 open · 0 working</span>
                <span class="chart-deck__status-pill" data-deck-margin-summary>Margin 0%</span>
            </div>

            {{-- Order ticket (compact keypad layout) --}}
            <div class="chart-deck__ticket" data-deck-ticket>
                <div class="chart-deck__ticket-head">
                    <div class="chart-deck__instrument">
                        <span class="chart-deck__instrument-code" data-deck-instrument-code>—</span>
                        <span class="chart-deck__quote">
                            <span class="chart-deck__quote-bid" data-deck-bid>—</span>
                            <span class="chart-deck__quote-sep">/</span>
                            <span class="chart-deck__quote-ask" data-deck-ask>—</span>
                        </span>
                    </div>
                    <span class="chart-deck__allowed" data-deck-allowed hidden>Not in account</span>
                </div>

                <div class="chart-deck__types" role="group" aria-label="Order type">
                    <button type="button" class="chart-deck__type is-active" data-deck-type="market" aria-pressed="true" title="Market order — fills instantly at ask/bid">Market</button>
                    <button type="button" class="chart-deck__type" data-deck-type="limit" aria-pressed="false" title="Limit order — fills at your price or better">Limit</button>
                    <button type="button" class="chart-deck__type" data-deck-type="stop_limit" aria-pressed="false" title="Stop Limit — triggers at stop price, then works as a limit order">Stop Limit</button>
                </div>

                {{-- Pending entry prices (Limit / Stop Limit only) --}}
                <div class="chart-deck__pending-prices" data-deck-pending-prices hidden>
                    <div class="chart-deck__prot chart-deck__prot--stop" data-deck-pending-row="stop" data-deck-wheel-target="stop" hidden>
                        <span class="chart-deck__prot-pill chart-deck__prot-pill--stop">STOP</span>
                        <button type="button" class="chart-deck__price-step" data-deck-pending-step="stop:-1" aria-label="Decrease stop trigger price">−</button>
                        <input type="text" inputmode="decimal" class="chart-deck__price-input" data-deck-stop-input aria-label="Stop trigger price" autocomplete="off" spellcheck="false" />
                        <button type="button" class="chart-deck__price-step" data-deck-pending-step="stop:1" aria-label="Increase stop trigger price">+</button>
                    </div>
                    <div class="chart-deck__prot chart-deck__prot--entry" data-deck-pending-row="limit" data-deck-wheel-target="limit">
                        <span class="chart-deck__prot-pill chart-deck__prot-pill--limit">LIMIT</span>
                        <button type="button" class="chart-deck__price-step" data-deck-pending-step="limit:-1" aria-label="Decrease limit price">−</button>
                        <input type="text" inputmode="decimal" class="chart-deck__price-input" data-deck-limit-input aria-label="Limit price" autocomplete="off" spellcheck="false" />
                        <button type="button" class="chart-deck__price-step" data-deck-pending-step="limit:1" aria-label="Increase limit price">+</button>
                    </div>
                </div>

                {{-- SL / TP compact rows --}}
                <div class="chart-deck__protection">
                    <div class="chart-deck__prot chart-deck__prot--sl" data-deck-prot="sl" data-deck-wheel-target="sl">
                        <label class="chart-deck__prot-toggle" title="Attach Stop Loss (default distance automatic)">
                            <input type="checkbox" data-deck-sl-toggle checked aria-label="Attach Stop Loss" />
                            <span class="chart-deck__prot-pill">SL</span>
                        </label>
                        <button type="button" class="chart-deck__price-step" data-deck-price-step="sl:-1" aria-label="Decrease stop loss">−</button>
                        <input type="text" inputmode="decimal" class="chart-deck__price-input" data-deck-sl-input aria-label="Stop loss price" autocomplete="off" spellcheck="false" />
                        <button type="button" class="chart-deck__price-step" data-deck-price-step="sl:1" aria-label="Increase stop loss">+</button>
                    </div>
                    <div class="chart-deck__prot chart-deck__prot--tp" data-deck-prot="tp" data-deck-wheel-target="tp">
                        <label class="chart-deck__prot-toggle" title="Attach Take Profit (default 1:2 R:R)">
                            <input type="checkbox" data-deck-tp-toggle checked aria-label="Attach Take Profit" />
                            <span class="chart-deck__prot-pill">TP</span>
                        </label>
                        <button type="button" class="chart-deck__price-step" data-deck-price-step="tp:-1" aria-label="Decrease take profit">−</button>
                        <input type="text" inputmode="decimal" class="chart-deck__price-input" data-deck-tp-input aria-label="Take profit price" autocomplete="off" spellcheck="false" />
                        <button type="button" class="chart-deck__price-step" data-deck-price-step="tp:1" aria-label="Increase take profit">+</button>
                    </div>
                </div>

                {{-- Effective risk policy + remaining capacity (admin-authoritative, read-only for trader) --}}
                <div class="chart-deck__policy" data-deck-policy hidden></div>

                {{-- Vertical physics wheels: Qty + SL/TP (or STOP/LIMIT) all in one compact row --}}
                <div class="chart-deck__wheel-bank" data-deck-wheel-bank>
                    <div class="chart-deck__spin chart-deck__spin--qty" data-deck-spin="qty" role="group" aria-label="Quantity vertical wheel - drag, flick, scroll or type">
                        <span class="chart-deck__spin-label">QTY</span>
                        <div class="chart-deck__spin-window">
                            <span class="chart-deck__spin-rail" data-deck-spin-rail="qty" aria-hidden="true"></span>
                            <input type="text" inputmode="decimal" data-deck-qty class="chart-deck__spin-input" aria-label="Order quantity in lots" autocomplete="off" spellcheck="false" value="0.01" />
                        </div>
                    </div>
                    <div class="chart-deck__spin" data-deck-spin="0" data-deck-wheel="0" role="slider" tabindex="0" aria-label="Price wheel 1 - drag, flick, scroll or type" title="Drag / flick / scroll / type">
                        <button type="button" class="chart-deck__spin-label chart-deck__spin-label-btn" data-deck-wheel-cycle="0" title="Tap to switch field (SL / TP / LIMIT / STOP)">SL</button>
                        <div class="chart-deck__spin-window">
                            <span class="chart-deck__spin-rail" data-deck-spin-rail="0" aria-hidden="true"></span>
                            <input type="text" inputmode="decimal" class="chart-deck__spin-input" data-deck-wheel-input="0" aria-label="Wheel 1 price" autocomplete="off" spellcheck="false" />
                        </div>
                    </div>
                    <div class="chart-deck__spin" data-deck-spin="1" data-deck-wheel="1" role="slider" tabindex="0" aria-label="Price wheel 2 - drag, flick, scroll or type" title="Drag / flick / scroll / type">
                        <button type="button" class="chart-deck__spin-label chart-deck__spin-label-btn" data-deck-wheel-cycle="1" title="Tap to switch field (SL / TP / LIMIT / STOP)">TP</button>
                        <div class="chart-deck__spin-window">
                            <span class="chart-deck__spin-rail" data-deck-spin-rail="1" aria-hidden="true"></span>
                            <input type="text" inputmode="decimal" class="chart-deck__spin-input" data-deck-wheel-input="1" aria-label="Wheel 2 price" autocomplete="off" spellcheck="false" />
                        </div>
                    </div>
                </div>

                <div class="chart-deck__qty-row">
                    <button type="button" class="chart-deck__step" data-deck-qty-step="-1" aria-label="Decrease quantity">−</button>
                    <span class="chart-deck__qty-meta" data-deck-qty-meta>Step 0.01 · Min 0.01</span>
                    <button type="button" class="chart-deck__step" data-deck-qty-step="1" aria-label="Increase quantity">+</button>
                </div>

                <div class="chart-deck__rr" data-deck-rr>
                    <span class="chart-deck__rr-chip" data-deck-rr-chip>R:R —</span>
                    <span class="chart-deck__rr-risk" data-deck-risk-value></span>
                </div>

                <div class="chart-deck__notice" data-deck-notice hidden role="status" aria-live="polite"></div>
            </div>

            {{-- Fast bulk actions --}}
            <div class="chart-deck__actions">
                <button type="button" class="chart-deck__action chart-deck__action--muted" data-deck-cancel title="Cancel working Limit / Stop Limit orders">Cancel Orders <span class="chart-deck__action-count" data-deck-pending>0</span></button>
                <button type="button" class="chart-deck__action chart-deck__action--danger" data-deck-close-all title="Exit all open positions at market">Exit All <span class="chart-deck__action-count" data-deck-close-all-count>0</span></button>
            </div>

            {{-- Bottom execution buttons --}}
            <div class="chart-deck__keypad chart-deck__keypad--buttons">
                <button type="button" class="chart-deck__side chart-deck__side--sell" data-deck-side="sell" aria-label="Sell market">
                    <span class="chart-deck__side-label">SELL</span>
                    <span class="chart-deck__side-price" data-deck-sell-price>—</span>
                </button>

                <button type="button" class="chart-deck__side chart-deck__side--buy" data-deck-side="buy" aria-label="Buy market">
                    <span class="chart-deck__side-label">BUY</span>
                    <span class="chart-deck__side-price" data-deck-buy-price>—</span>
                </button>
            </div>
        </div>

        {{-- Positions panel: manage open positions + pending orders --}}
        <div class="chart-deck__panel" data-deck-panel="positions" id="chart-deck-panel-positions" role="tabpanel" aria-labelledby="chart-deck-tab-positions" hidden>
            <div class="chart-deck__manage-bar">
                <button type="button" class="chart-deck__action chart-deck__action--muted" data-deck-cancel title="Cancel working Limit / Stop Limit orders">Cancel Orders <span class="chart-deck__action-count" data-deck-pending>0</span></button>
                <button type="button" class="chart-deck__action chart-deck__action--danger" data-deck-close-all title="Exit all open positions at market">Exit All <span class="chart-deck__action-count" data-deck-close-all-count>0</span></button>
            </div>

            {{-- Account stats mirror inside Positions tab --}}
            <div class="chart-deck__panel-stats" data-deck-positions-stats>
                <span><em>Balance</em><b data-deck-pos-balance>—</b></span>
                <span><em>Equity</em><b data-deck-pos-equity>—</b></span>
                <span><em>Floating</em><b data-deck-pos-floating>—</b></span>
                <span><em>Free</em><b data-deck-pos-free>—</b></span>
                <span class="chart-deck__panel-stats-wide" data-deck-pos-orders>Orders 0/0 · 0 open · 0 working · Margin 0%</span>
            </div>

            {{-- Working orders (Limit / Stop Limit) --}}
            <div class="chart-deck__orders" data-deck-orders-wrap hidden>
                <div class="chart-deck__positions-head">
                    <span class="chart-deck__positions-title">Pending orders</span>
                    <span class="chart-deck__positions-count" data-deck-pending-count>0 working</span>
                </div>
                <div class="chart-deck__orders-list" data-deck-orders></div>
            </div>

            {{-- Open positions --}}
            <div class="chart-deck__positions">
                <div class="chart-deck__positions-head">
                    <span class="chart-deck__positions-title">Positions</span>
                    <span class="chart-deck__positions-count" data-deck-open-count>0 open</span>
                </div>
                <div class="chart-deck__positions-list" data-deck-positions></div>
                <p class="chart-deck__positions-empty" data-deck-positions-empty>Abhi koi open position nahi hai — BUY/SELL se ek click me entry lo.</p>
            </div>
        </div>
    </div>

    <button type="button" class="chart-deck__resize" data-deck-resize aria-label="Resize Fast Entry Deck" title="Drag to resize"></button>
</div>
