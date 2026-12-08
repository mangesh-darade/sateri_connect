<?php

declare(strict_types=1);

namespace App\Libraries;

class BigDaddyUbersuggestConnector extends BigDaddyBaseConnector
{
    public function key(): string
    {
        return 'ubersuggest';
    }

    public function definition(): array
    {
        return [
            'label'  => 'Ubersuggest',
            'help'   => 'Ubersuggest has no official public API yet, so live numbers are not available. Use Search Console or another keyword source. The fields are kept for when an API is published.',
            'needed' => [],
            'fields' => [
                ['name' => 'api_key', 'label' => 'API key', 'secret' => true, 'max' => 200, 'pattern' => '/^[A-Za-z0-9_\-]+$/', 'help' => 'Optional. Not used yet.'],
                ['name' => 'base_url', 'label' => 'Base URL', 'secret' => false, 'max' => 200, 'pattern' => '#^https://[A-Za-z0-9.\-]+(:\d+)?(/\S*)?$#', 'help' => 'Optional. Must start with https://. Not used yet.'],
            ],
        ];
    }

    public function summary(int $days): array
    {
        return $this->fail(501, 'Ubersuggest has no official API yet. Use Search Console or another keyword source.');
    }
}
