<?php

namespace App\Http\Controllers\Chart;

use App\Enums\SpecialFeature;
use App\Http\Controllers\Controller;
use App\Services\Chart\BlockZonesService;
use App\Services\Chart\ChartDataService;
use App\Services\Chart\FvgZonesService;
use App\Services\Chart\SwingLevelsService;
use App\Services\Geo\TimezoneService;
use App\Services\MarketData\Exceptions\UnsupportedTimeframeException;
use App\Services\MarketData\MarketOnDemandService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Throwable;

class ChartDataController extends Controller
{
    public function instruments(Request $request, ChartDataService $service): JsonResponse
    {
        return response()->json($service->instruments($request->user()));
    }

    public function search(Request $request, ChartDataService $service): JsonResponse
    {
        $data = $request->validate([
            'q' => ['sometimes', 'nullable', 'string', 'max:80'],
            'source' => ['sometimes', 'nullable', 'string', 'max:30'],
            'type' => ['sometimes', 'nullable', 'string', 'max:20'],
            'limit' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:100'],
            'offset' => ['sometimes', 'nullable', 'integer', 'min:0'],
        ]);

        return response()->json($service->searchInstruments(
            (string) ($data['q'] ?? ''),
            $data['source'] ?? null,
            (int) ($data['limit'] ?? 60),
            (int) ($data['offset'] ?? 0),
            $request->user(),
            $data['type'] ?? null,
        ));
    }

    public function candles(Request $request, ChartDataService $service): JsonResponse
    {
        $data = $request->validate([
            'instrument' => ['required', 'string', 'max:40'],
            'timeframe' => ['required', 'string', 'max:8'],
            'limit' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'before' => ['sometimes', 'nullable'],
            'after' => ['sometimes', 'nullable'],
            'candle_type' => ['sometimes', 'nullable', 'string', 'in:time,ticks,range'],
            'candle_size' => ['sometimes', 'nullable', 'numeric', 'gt:0'],
        ]);

        try {
            $before = $this->parseTimestamp($data['before'] ?? null);
            $after = $this->parseTimestamp($data['after'] ?? null);

            $payload = $service->candles(
                $data['instrument'],
                $data['timeframe'],
                (int) ($data['limit'] ?? config('market.candles.default_limit', 300)),
                $before,
                $request->user(),
                true,
                $after,
                (string) ($data['candle_type'] ?? 'time'),
                $data['candle_size'] ?? null,
            );
        } catch (UnsupportedTimeframeException|InvalidArgumentException $e) {
            throw ValidationException::withMessages(['timeframe' => $e->getMessage()]);
        }

        return response()->json($payload);
    }

    public function replay(Request $request, ChartDataService $service): JsonResponse
    {
        $this->ensureFeature($request, SpecialFeature::Replay);

        $data = $request->validate([
            'instrument' => ['required', 'string', 'max:40'],
            'timeframe' => ['required', 'string', 'max:8'],
            'as_of' => ['required'],
            'as_of_ms' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'before_ms' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'candle_type' => ['sometimes', 'nullable', 'string', 'in:time,ticks,range'],
            'candle_size' => ['sometimes', 'nullable', 'numeric', 'gt:0'],
            'limit' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'before' => ['sometimes', 'nullable'],
        ]);

        try {
            $asOf = $this->parseTimestamp($data['as_of'] ?? null);

            if (! $asOf) {
                throw new InvalidArgumentException('Replay cursor is required.');
            }

            $payload = $service->replayCandles(
                $data['instrument'],
                $data['timeframe'],
                $asOf,
                (int) ($data['limit'] ?? config('market.candles.default_limit', 300)),
                $this->parseTimestamp($data['before'] ?? null),
                $request->user(),
                (string) ($data['candle_type'] ?? 'time'),
                $data['candle_size'] ?? null,
                isset($data['as_of_ms']) ? (int) $data['as_of_ms'] : null,
                isset($data['before_ms']) ? (int) $data['before_ms'] : null,
            );
        } catch (UnsupportedTimeframeException|InvalidArgumentException $e) {
            throw ValidationException::withMessages(['timeframe' => $e->getMessage()]);
        }

        return response()->json($payload);
    }

    public function replayBounds(Request $request, ChartDataService $service): JsonResponse
    {
        $this->ensureFeature($request, SpecialFeature::Replay);

        $data = $request->validate([
            'instrument' => ['required', 'string', 'max:40'],
            'candle_type' => ['sometimes', 'nullable', 'string', 'in:time,ticks,range'],
            'candle_size' => ['sometimes', 'nullable', 'numeric', 'gt:0'],
            'timeframe' => ['sometimes', 'nullable', 'string', 'max:8'],
        ]);

        try {
            $payload = $service->replayBounds(
                $data['instrument'],
                $request->user(),
                (string) ($data['candle_type'] ?? 'time'),
                $data['candle_size'] ?? null,
                $data['timeframe'] ?? null,
            );
        } catch (UnsupportedTimeframeException $e) {
            throw ValidationException::withMessages(['timeframe' => $e->getMessage()]);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['instrument' => $e->getMessage()]);
        }

        return response()->json($payload);
    }

    public function replayAvailability(Request $request, ChartDataService $service): JsonResponse
    {
        $this->ensureFeature($request, SpecialFeature::Replay);

        $data = $request->validate([
            'instrument' => ['required', 'string', 'max:40'],
            'at' => ['required'],
            'at_ms' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'candle_type' => ['sometimes', 'nullable', 'string', 'in:time,ticks,range'],
            'candle_size' => ['sometimes', 'nullable', 'numeric', 'gt:0'],
            'timeframe' => ['sometimes', 'nullable', 'string', 'max:8'],
        ]);

        try {
            $at = $this->parseTimestamp($data['at'] ?? null);

            if (! $at) {
                throw new InvalidArgumentException('Replay timestamp is required.');
            }

            $payload = $service->replayAvailability(
                $data['instrument'],
                $at,
                $request->user(),
                (string) ($data['candle_type'] ?? 'time'),
                $data['candle_size'] ?? null,
                isset($data['at_ms']) ? (int) $data['at_ms'] : null,
                $data['timeframe'] ?? null,
            );
        } catch (UnsupportedTimeframeException $e) {
            throw ValidationException::withMessages(['timeframe' => $e->getMessage()]);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['at' => $e->getMessage()]);
        }

        return response()->json($payload);
    }

    public function levels(Request $request, ChartDataService $service, SwingLevelsService $swingLevels): JsonResponse
    {
        $this->ensureFeature($request, SpecialFeature::Levels);

        $data = $request->validate([
            'instrument' => ['required', 'string', 'max:40'],
            'timeframe' => ['required', 'string', 'max:8'],
            'limit' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'before' => ['sometimes', 'nullable'],
            'after' => ['sometimes', 'nullable'],
        ]);

        try {
            $payload = $service->candles(
                $data['instrument'],
                $data['timeframe'],
                (int) ($data['limit'] ?? config('market.candles.default_limit', 300)),
                $this->parseTimestamp($data['before'] ?? null),
                $request->user(),
                true,
                $this->parseTimestamp($data['after'] ?? null),
            );
        } catch (UnsupportedTimeframeException|InvalidArgumentException $e) {
            throw ValidationException::withMessages(['timeframe' => $e->getMessage()]);
        }

        $levels = $swingLevels->payload($payload['candles'] ?? []);

        return response()->json([
            'instrument' => $payload['instrument'] ?? null,
            'timeframe' => $payload['timeframe'] ?? $data['timeframe'],
            ...$levels,
        ]);
    }

    public function fvg(Request $request, ChartDataService $service, FvgZonesService $fvgZones): JsonResponse
    {
        $this->ensureFeature($request, SpecialFeature::Fvg);

        $data = $request->validate([
            'instrument' => ['required', 'string', 'max:40'],
            'timeframe' => ['required', 'string', 'max:8'],
            'limit' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'before' => ['sometimes', 'nullable'],
            'after' => ['sometimes', 'nullable'],
        ]);

        try {
            $payload = $service->candles(
                $data['instrument'],
                $data['timeframe'],
                (int) ($data['limit'] ?? config('market.candles.default_limit', 300)),
                $this->parseTimestamp($data['before'] ?? null),
                $request->user(),
                true,
                $this->parseTimestamp($data['after'] ?? null),
            );
        } catch (UnsupportedTimeframeException|InvalidArgumentException $e) {
            throw ValidationException::withMessages(['timeframe' => $e->getMessage()]);
        }

        $zones = $fvgZones->payload($payload['candles'] ?? []);

        return response()->json([
            'instrument' => $payload['instrument'] ?? null,
            'timeframe' => $payload['timeframe'] ?? $data['timeframe'],
            ...$zones,
        ]);
    }

    public function blocks(Request $request, ChartDataService $service, BlockZonesService $blockZones): JsonResponse
    {
        $this->ensureFeature($request, SpecialFeature::Blocks);

        $data = $request->validate([
            'instrument' => ['required', 'string', 'max:40'],
            'timeframe' => ['required', 'string', 'max:8'],
            'limit' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'before' => ['sometimes', 'nullable'],
            'after' => ['sometimes', 'nullable'],
        ]);

        try {
            $payload = $service->candles(
                $data['instrument'],
                $data['timeframe'],
                (int) ($data['limit'] ?? config('market.candles.default_limit', 300)),
                $this->parseTimestamp($data['before'] ?? null),
                $request->user(),
                true,
                $this->parseTimestamp($data['after'] ?? null),
            );
        } catch (UnsupportedTimeframeException|InvalidArgumentException $e) {
            throw ValidationException::withMessages(['timeframe' => $e->getMessage()]);
        }

        $blocks = $blockZones->payload($payload['candles'] ?? []);

        return response()->json([
            'instrument' => $payload['instrument'] ?? null,
            'timeframe' => $payload['timeframe'] ?? $data['timeframe'],
            ...$blocks,
        ]);
    }

    public function live(Request $request, ChartDataService $service, MarketOnDemandService $onDemand): JsonResponse
    {
        $data = $request->validate([
            'instrument' => ['required', 'string', 'max:40'],
            'timeframe' => ['required', 'string', 'max:8'],
            'limit' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:50'],
            'candle_type' => ['sometimes', 'nullable', 'string', 'in:time,ticks,range'],
            'candle_size' => ['sometimes', 'nullable', 'numeric', 'gt:0'],
        ]);

        try {
            if (! $service->canAccessInstrument($data['instrument'], $request->user())) {
                throw new InvalidArgumentException("Unknown or inaccessible instrument [{$data['instrument']}].");
            }

            $candleType = (string) ($data['candle_type'] ?? 'time');

            if ($candleType === 'time') {
                $onDemand->refreshLiveForInstrument($data['instrument'], $data['timeframe']);
            }

            $payload = $service->candles(
                $data['instrument'],
                $data['timeframe'],
                (int) ($data['limit'] ?? 2),
                null,
                $request->user(),
                false,
                null,
                $candleType,
                $data['candle_size'] ?? null,
            );
        } catch (UnsupportedTimeframeException|InvalidArgumentException $e) {
            throw ValidationException::withMessages(['timeframe' => $e->getMessage()]);
        }

        return response()->json($payload);
    }

    /**
     * Persists the chart timezone selector to the user's profile preference ("auto" = device zone,
     * "UTC" or any IANA identifier). Keeps chart + server-rendered timestamps in sync.
     */
    public function saveTimezone(Request $request): JsonResponse
    {
        $data = $request->validate([
            'timezone' => ['required', 'string', Rule::in(TimezoneService::allowed())],
        ]);

        $user = $request->user();
        $user->forceFill(['timezone' => $data['timezone']])->save();

        return response()->json([
            'ok' => true,
            'timezone' => $user->timezone,
        ]);
    }

    protected function ensureFeature(Request $request, SpecialFeature $feature): void
    {
        $user = $request->user();

        if ($user && ! $user->canAccessFeature($feature->value)) {
            abort(403, "{$feature->label()} feature is not enabled for this account.");
        }
    }

    protected function parseTimestamp(mixed $value): ?CarbonImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            if (is_numeric($value)) {
                return CarbonImmutable::createFromTimestampUTC((int) $value);
            }

            return CarbonImmutable::parse((string) $value, 'UTC')->utc();
        } catch (Throwable) {
            throw new InvalidArgumentException('Invalid history timestamp.');
        }
    }
}
