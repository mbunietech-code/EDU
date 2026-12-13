<?php

namespace App\Services;

use App\Finance\Models\Currency;
use App\Finance\Support\FinanceSettings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class CurrencyRateService
{
    protected string $endpoint = 'https://api.exchangerate-api.com/v4/latest/';

    protected array $targets = ['USD', 'CNY'];

    /**
     * 1 TZS in USD / CNY. Once the rates have been typed in Finance they are the
     * only source: nothing is fetched from outside any more.
     */
    public function rates(): array
    {
        if ($manual = $this->manualRates()) {
            return $manual;
        }

        $cached = Cache::get('currency_rates');

        if (is_array($cached)) {
            return $cached;
        }

        try {
            $response = Http::timeout(8)->get($this->endpoint.config('currency.base'));

            if ($response->ok()) {
                $source = $response->json('rates');

                $rates = [];
                foreach ($this->targets as $target) {
                    if (isset($source[$target]) && $source[$target] > 0) {
                        $rates[$target] = (float) $source[$target];
                    }
                }

                if (count($rates) === count($this->targets)) {
                    Cache::put('currency_rates', $rates, now()->addHours(config('currency.cache_ttl_hours', 12)));

                    return $rates;
                }
            }
        } catch (\Throwable) {
            // fall through to fallback rates
        }

        return [
            'USD' => (float) config('currency.tzs_to_usd'),
            'CNY' => (float) config('currency.tzs_to_cny'),
        ];
    }

    /** Rates set by hand (Finance stores TZS per 1 unit); null until they have been set. */
    public function manualRates(): ?array
    {
        try {
            if (FinanceSettings::get('manual_exchange_rates') !== '1') {
                return null;
            }

            $perUnit = Currency::query()->whereIn('code', $this->targets)->pluck('rate_to_base', 'code');
            $rates = [];
            foreach ($this->targets as $target) {
                $tzs = (float) ($perUnit[$target] ?? 0);
                if ($tzs <= 0) {
                    return null;
                }
                $rates[$target] = 1 / $tzs;
            }

            return $rates;
        } catch (\Throwable) {
            return null;
        }
    }

    public function convert(float|int $amount, string $target): ?float
    {
        $rates = $this->rates();

        return isset($rates[$target]) ? round($amount * $rates[$target], 2) : null;
    }
}