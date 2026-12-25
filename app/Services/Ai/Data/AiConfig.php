<?php

namespace App\Services\Ai\Data;

final readonly class AiConfig
{
    public function __construct(
        public string $provider,
        public string $apiKey,
        public string $baseUrl,
        public string $model,
        public bool $thinking,
        public bool $enabled,
        public int $timeout = 180,
        public int $connectTimeout = 15,
        public int $maxTokens = 4096,
        public float $temperature = 0.7,
    ) {}

    public function configured(): bool
    {
        return $this->enabled
            && trim($this->apiKey) !== ''
            && trim($this->model) !== ''
            && trim($this->baseUrl) !== '';
    }

    public function withMaxTokens(int $maxTokens): self
    {
        return new self(
            provider: $this->provider,
            apiKey: $this->apiKey,
            baseUrl: $this->baseUrl,
            model: $this->model,
            thinking: $this->thinking,
            enabled: $this->enabled,
            timeout: $this->timeout,
            connectTimeout: $this->connectTimeout,
            maxTokens: $maxTokens,
            temperature: $this->temperature,
        );
    }

    /**
     * Safe representation for logs / diagnostics (never includes the API key).
     *
     * @return array<string, mixed>
     */
    public function toSafeArray(): array
    {
        return [
            'provider' => $this->provider,
            'base_url' => $this->baseUrl,
            'model' => $this->model,
            'thinking' => $this->thinking,
            'enabled' => $this->enabled,
        ];
    }
}
