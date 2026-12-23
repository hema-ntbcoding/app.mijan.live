@props([
    'value',
    'from' => 'UTC',
    'to' => null,
    'format' => 'DD MMM YYYY hh:mm A',
    'tag' => 'span',
    'locale' => null,
    'relative' => false,
    'live' => false,
])

@php
    $locale = $locale ?: app()->getLocale();
    $isValidTz = fn (?string $tz) => is_string($tz) && $tz !== '' && in_array($tz, timezone_identifiers_list(), true);
    $appTz = config('app.timezone', 'UTC');

    // 1. ISO 8601 string (client JS re-renders from this)
    $dateString = '';
    if ($value) {
        try {
            $sourceTz = $isValidTz($from) ? $from : $appTz;
            $dateString = $value instanceof \Carbon\CarbonInterface
                ? $value->copy()->timezone($sourceTz)->toIso8601String()
                : \Carbon\Carbon::parse($value, $sourceTz)->toIso8601String();
        } catch (\Throwable) {
            $dateString = '';
        }
    }

    // 2. Target timezone: explicit > user profile setting > browser (auto) > app default
    $fallbackTz = auth()->check() && auth()->user()->timezone
        ? auth()->user()->timezone
        : 'auto';

    $browserTz = request()->cookie('browser_tz');
    $explicitTo = $to ?: null;

    if ($isValidTz($explicitTo)) {
        $phpTz = $explicitTo;
    } elseif ($fallbackTz !== 'auto' && $isValidTz($fallbackTz)) {
        $phpTz = $fallbackTz;
    } elseif ($isValidTz($browserTz)) {
        $phpTz = $browserTz;
    } else {
        $phpTz = $appTz;
    }

    // 3. Server-side fallback render (no flicker before JS hydrates)
    $formatMap = [
        'YYYY' => 'Y', 'YY' => 'y', 'MMMM' => 'F', 'MMM' => 'M', 'MM' => 'm', 'M' => 'n',
        'DD' => 'd', 'D' => 'j', 'HH' => 'H', 'H' => 'G', 'hh' => 'h', 'h' => 'g',
        'mm' => 'i', 'm' => 'i', 'ss' => 's', 's' => 's', 'A' => 'A', 'a' => 'a',
    ];
    $phpFormat = strtr($format, $formatMap);

    try {
        $carbonDate = \Carbon\Carbon::parse($dateString ?: 'now')->setTimezone($phpTz);
        $fallbackDisplay = $value
            ? ($relative ? $carbonDate->diffForHumans() : $carbonDate->format($phpFormat))
            : 'N/A';
    } catch (\Throwable) {
        $fallbackDisplay = 'N/A';
    }
@endphp

<{{ $tag }} {{ $attributes->merge(['class' => 'transition-all']) }}
    x-data="{
        val: {{ \Illuminate\Support\Js::from($dateString) }},
        to: {{ \Illuminate\Support\Js::from($explicitTo) }},
        fallback: {{ \Illuminate\Support\Js::from($fallbackTz) }},
        format: {{ \Illuminate\Support\Js::from($format) }},
        locale: {{ \Illuminate\Support\Js::from($locale) }},
        isRelative: {{ $relative ? 'true' : 'false' }},
        isLive: {{ $live ? 'true' : 'false' }},
        output: {{ \Illuminate\Support\Js::from($fallbackDisplay) }},
        timer: null,

        init() {
            // Remember browser timezone so server-rendered fallbacks can match on next load
            try {
                const currentTz = Intl.DateTimeFormat().resolvedOptions().timeZone;
                if (currentTz && !document.cookie.includes('browser_tz=' + currentTz)) {
                    document.cookie = 'browser_tz=' + encodeURIComponent(currentTz) + '; path=/; max-age=31536000; SameSite=Lax';
                }
            } catch (e) {}

            if (!this.val && !this.isLive) return;

            this.$watch('val', () => this.updateTime());
            this.updateTime();

            if (this.isLive) {
                this.timer = setInterval(() => this.updateTime(), 1000);
            } else if (this.isRelative) {
                this.timer = setInterval(() => this.updateTime(), 60000);
            }
        },

        destroy() {
            if (this.timer) clearInterval(this.timer);
        },

        isValidTz(tz) {
            if (!tz) return false;
            try { new Intl.DateTimeFormat('en-US', { timeZone: tz }); return true; } catch (e) { return false; }
        },

        resolveTargetTz() {
            if (this.isValidTz(this.to)) return this.to;
            if (this.fallback && this.fallback !== 'auto' && this.isValidTz(this.fallback)) return this.fallback;
            try { return Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC'; } catch (e) { return 'UTC'; }
        },

        updateTime() {
            if (typeof window.dayjs === 'undefined') return;

            const source = () => this.isLive ? window.dayjs() : window.dayjs(this.val);

            try {
                const d = source().tz(this.resolveTargetTz());
                const computed = this.isRelative ? d.fromNow() : d.format(this.format);
                if (this.output !== computed) this.output = computed;
            } catch (error) {
                try {
                    const d = source().utc();
                    const computed = this.isRelative ? d.fromNow() : d.format(this.format);
                    if (this.output !== computed) this.output = computed;
                } catch (e) {}
            }
        }
    }"
    x-text="output"
>{{ $fallbackDisplay }}</{{ $tag }}>
