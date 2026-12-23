<?php

namespace App\Services\Geo;

class CountryService
{
    /**
     * Master Data: Dial Code, Name, Strict Digits, Placeholder & Vector SVGs
     */
    public static function all(): array
    {
        return [
            [
                'code' => '+973',
                'name' => 'Bahrain',
                'iso' => 'bh',
                'digits' => 8,
                'placeholder' => '39000000',
                'svg' => '<svg viewBox="0 0 28 20" class="w-full h-full"><path fill="#ce1126" d="M0 0h28v20H0z"/><path fill="#fff" d="M0 0h7l4 2-4 2 4 2-4 2 4 2-4 2 4 2-4 2 4 2-4 2H0z"/></svg>',
            ],
            [
                'code' => '+966',
                'name' => 'Saudi Arabia',
                'iso' => 'sa',
                'digits' => 9,
                'placeholder' => '501234567',
                'svg' => '<svg viewBox="0 0 28 20" class="w-full h-full"><path fill="#0b6b3a" d="M0 0h28v20H0z"/><path fill="#fff" d="M7 11h14v1.5H7zm3-3.5h8v1H10z"/></svg>',
            ],
            [
                'code' => '+971',
                'name' => 'UAE',
                'iso' => 'ae',
                'digits' => 9,
                'placeholder' => '501234567',
                'svg' => '<svg viewBox="0 0 28 20" class="w-full h-full"><path fill="#00732f" d="M0 0h28v6.7H0z"/><path fill="#fff" d="M0 6.7h28v6.6H0z"/><path fill="#000" d="M0 13.3h28v6.7H0z"/><path fill="#f00" d="M0 0h7v20H0z"/></svg>',
            ],
            [
                'code' => '+965',
                'name' => 'Kuwait',
                'iso' => 'kw',
                'digits' => 8,
                'placeholder' => '90000000',
                'svg' => '<svg viewBox="0 0 28 20" class="w-full h-full"><path fill="#007a3d" d="M0 0h28v6.7H0z"/><path fill="#fff" d="M0 6.7h28v6.6H0z"/><path fill="#ce1126" d="M0 13.3h28v6.7H0z"/><path fill="#000" d="M0 0l7 6.7v6.6L0 20z"/></svg>',
            ],
            [
                'code' => '+968',
                'name' => 'Oman',
                'iso' => 'om',
                'digits' => 8,
                'placeholder' => '91234567',
                'svg' => '<svg viewBox="0 0 28 20" class="w-full h-full"><path fill="#fff" d="M0 0h28v6.7H0z"/><path fill="#ce1126" d="M0 6.7h28v6.6H0z"/><path fill="#007a3d" d="M0 13.3h28v6.7H0z"/><path fill="#ce1126" d="M0 0h8v20H0z"/></svg>',
            ],
            [
                'code' => '+974',
                'name' => 'Qatar',
                'iso' => 'qa',
                'digits' => 8,
                'placeholder' => '33123456',
                'svg' => '<svg viewBox="0 0 28 20" class="w-full h-full"><path fill="#8d1b3d" d="M0 0h28v20H0z"/><path fill="#fff" d="M0 0h8l3 1.1-3 1.1 3 1.1-3 1.1 3 1.1-3 1.1 3 1.1-3 1.1 3 1.1-3 1.1 3 1.1-3 1.1 3 1.1-3 1.1H0z"/></svg>',
            ],
            [
                'code' => '+91',
                'name' => 'India',
                'iso' => 'in',
                'digits' => 10,
                'placeholder' => '9876543210',
                'svg' => '<svg viewBox="0 0 28 20" class="w-full h-full"><path fill="#f93" d="M0 0h28v6.7H0z"/><path fill="#fff" d="M0 6.7h28v6.6H0z"/><path fill="#128807" d="M0 13.3h28v6.7H0z"/><circle cx="14" cy="10" r="2.2" fill="#008"/></svg>',
            ],
            [
                'code' => '+92',
                'name' => 'Pakistan',
                'iso' => 'pk',
                'digits' => 10,
                'placeholder' => '3012345678',
                'svg' => '<svg viewBox="0 0 28 20" class="w-full h-full"><path fill="#01411c" d="M0 0h28v20H0z"/><path fill="#fff" d="M0 0h7v20H0z"/><circle cx="17.5" cy="10" r="4" fill="#fff"/><circle cx="18.5" cy="9.5" r="3.5" fill="#01411c"/><polygon fill="#fff" points="17.5,7 18.2,8.8 20,8.8 18.5,9.8 19.1,11.5 17.5,10.4 15.9,11.5 16.5,9.8 15,8.8 16.8,8.8"/></svg>',
            ],
            [
                'code' => '+880',
                'name' => 'Bangladesh',
                'iso' => 'bd',
                'digits' => 10,
                'placeholder' => '1712345678',
                'svg' => '<svg viewBox="0 0 28 20" class="w-full h-full"><path fill="#006a4e" d="M0 0h28v20H0z"/><circle cx="12" cy="10" r="5" fill="#f42a41"/></svg>',
            ],
            [
                'code' => '+63',
                'name' => 'Philippines',
                'iso' => 'ph',
                'digits' => 10,
                'placeholder' => '9171234567',
                'svg' => '<svg viewBox="0 0 28 20" class="w-full h-full"><path fill="#0038a8" d="M0 0h28v10H0z"/><path fill="#ce1126" d="M0 10h28v10H0z"/><polygon fill="#fff" points="0,0 12,10 0,20"/><circle cx="4" cy="10" r="1.5" fill="#fcd116"/></svg>',
            ],
            [
                'code' => '+977',
                'name' => 'Nepal',
                'iso' => 'np',
                'digits' => 10,
                'placeholder' => '9801234567',
                'svg' => '<svg viewBox="0 0 28 20" class="w-full h-full"><path fill="#dc143c" d="M0 0h14l-7 10h7L0 20z"/><path stroke="#003893" stroke-width="1.5" fill="none" d="M0 0h14l-7 10h7L0 20z"/></svg>',
            ],
            [
                'code' => '+20',
                'name' => 'Egypt',
                'iso' => 'eg',
                'digits' => 10,
                'placeholder' => '1012345678',
                'svg' => '<svg viewBox="0 0 28 20" class="w-full h-full"><path fill="#ce1126" d="M0 0h28v6.7H0z"/><path fill="#fff" d="M0 6.7h28v6.6H0z"/><path fill="#000" d="M0 13.3h28v6.7H0z"/><rect x="12.5" y="8" width="3" height="4" fill="#c09300"/></svg>',
            ],
            [
                'code' => '+44',
                'name' => 'United Kingdom',
                'iso' => 'gb',
                'digits' => 10,
                'placeholder' => '7911123456',
                'svg' => '<svg viewBox="0 0 28 20" class="w-full h-full"><path fill="#012169" d="M0 0h28v20H0z"/><path stroke="#fff" stroke-width="2.5" d="M0 0l28 20M28 0L0 20"/><path stroke="#c8102e" stroke-width="1.5" d="M0 0l28 20M28 0L0 20"/><path stroke="#fff" stroke-width="4.5" d="M14 0v20M0 10h28"/><path stroke="#c8102e" stroke-width="2.5" d="M14 0v20M0 10h28"/></svg>',
            ],
        ];
    }

    /**
     * Allowed dial codes for validation rules: ['+973', '+966', ...]
     */
    public static function allowedDialCodes(): array
    {
        return array_column(self::all(), 'code');
    }

    /**
     * Find single country metadata by dial code
     */
    public static function findByCode(?string $code): ?array
    {
        if (empty($code)) {
            return null;
        }

        foreach (self::all() as $country) {
            if ($country['code'] === $code) {
                return $country;
            }
        }

        return null;
    }

    /**
     * Default Fallback Country (Bahrain)
     */
    public static function default(): array
    {
        return self::all()[0];
    }
}
