<?php

namespace App\Rules;

use App\Services\Geo\CountryService;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class ValidMobile implements ValidationRule
{
    public function __construct(
        protected ?string $countryCode
    ) {}

    /**
     * Run the validation rule dynamically based on selected country.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // 1. Sanitize: only digits allowed
        $digits = preg_replace('/\D+/', '', (string) $value);

        if (empty($digits)) {
            $fail('Mobile number is required.');

            return;
        }

        // 2. Resolve country specification
        $country = CountryService::findByCode($this->countryCode);

        if (! $country) {
            $fail('Please select a valid country dial code.');

            return;
        }

        $expectedDigits = $country['digits'];
        $countryName = $country['name'];

        // 3. Strict Digit Count Verification
        if (strlen($digits) !== $expectedDigits) {
            $fail("Mobile number for {$countryName} must be exactly {$expectedDigits} digits.");
        }
    }
}
